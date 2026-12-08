/* DNJ IT eCom — অনলাইন স্টোরের কার্ট, চেকআউট আর পিক্সেল ইভেন্ট */
(function () {
  'use strict';
  var body = document.body;
  var KEY = body.getAttribute('data-cart-key') || 'cart';
  var BASE = body.getAttribute('data-base') || '';
  var BN = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'];

  function bn(s) { return String(s).replace(/[0-9]/g, function (d) { return BN[d]; }); }
  function money(n) {
    n = Math.round(Number(n) * 100) / 100;
    var s = n.toLocaleString('en-US', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 });
    return '৳' + bn(s);
  }
  function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }

  // ---- কার্ট: {id: qty} — localStorage না চললে মেমরিতে
  var mem = {};
  function load() {
    try { var v = JSON.parse(localStorage.getItem(KEY) || '{}'); return v && typeof v === 'object' ? v : {}; } catch (e) { return mem; }
  }
  function save(c) {
    mem = c;
    try { localStorage.setItem(KEY, JSON.stringify(c)); } catch (e) { /* প্রাইভেট মোড */ }
    count();
  }
  function count() {
    var c = load(), n = 0;
    Object.keys(c).forEach(function (k) { n += c[k]; });
    document.querySelectorAll('[data-cart-count]').forEach(function (el) { el.textContent = bn(n); });
  }
  function add(id, qty) {
    var c = load();
    c[id] = Math.min(50, (c[id] || 0) + qty);
    save(c);
  }

  // ---- পিক্সেল (সার্ভার-সাইড ইভেন্ট আলাদা যায়; এগুলো ব্রাউজার থেকে)
  function track(name, data, eventId) {
    try {
      if (window.fbq) {
        var map = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'Purchase' };
        window.fbq('track', map[name], { content_ids: data.ids, content_type: 'product', value: data.value, currency: 'BDT' }, eventId ? { eventID: eventId } : undefined);
      }
      if (window.gtag) {
        window.gtag('event', name, { currency: 'BDT', value: data.value, transaction_id: data.tx, items: (data.items || []).map(function (i) { return { item_id: i.id, item_name: i.name, price: i.price, quantity: i.qty }; }) });
      }
      if (window.ttq) {
        var tmap = { view_item: 'ViewContent', add_to_cart: 'AddToCart', begin_checkout: 'InitiateCheckout', purchase: 'PlaceAnOrder' };
        window.ttq.track(tmap[name], { contents: (data.items || []).map(function (i) { return { content_id: i.id, content_name: i.name, quantity: i.qty, price: i.price }; }), value: data.value, currency: 'BDT' }, eventId ? { event_id: eventId } : undefined);
      }
    } catch (e) { /* ট্র্যাকিং ব্যর্থ হলেও কেনাকাটা থামবে না */ }
  }

  function toast(msg) {
    var t = document.createElement('div');
    t.className = 'fixed left-1/2 -translate-x-1/2 bottom-6 z-50 bg-slate-900 text-white text-sm rounded-full px-5 py-2.5 shadow-lg';
    t.textContent = msg;
    document.body.appendChild(t);
    setTimeout(function () { t.remove(); }, 2200);
  }

  function qtyInput() { var q = document.querySelector('[data-qty]'); return q ? Math.max(1, Math.min(50, parseInt(q.value, 10) || 1)) : 1; }

  document.addEventListener('click', function (e) {
    var a = e.target.closest('[data-add],[data-buy-now],[data-qty-minus],[data-qty-plus],[data-dot]');
    if (!a) return;
    if (a.hasAttribute('data-qty-minus') || a.hasAttribute('data-qty-plus')) {
      var q = document.querySelector('[data-qty]');
      q.value = Math.max(1, Math.min(50, (parseInt(q.value, 10) || 1) + (a.hasAttribute('data-qty-plus') ? 1 : -1)));
      return;
    }
    if (a.hasAttribute('data-dot')) { e.preventDefault(); show(parseInt(a.getAttribute('data-dot'), 10)); return; }
    e.preventDefault();
    var id = a.getAttribute('data-add') || a.getAttribute('data-buy-now');
    var n = a.hasAttribute('data-with-qty') || a.hasAttribute('data-buy-now') ? qtyInput() : 1;
    var price = parseFloat(a.getAttribute('data-price')) || 0;
    add(id, n);
    track('add_to_cart', { ids: [id], value: price * n, items: [{ id: id, name: a.getAttribute('data-name'), price: price, qty: n }] });
    if (a.hasAttribute('data-buy-now')) { location.href = BASE + '/checkout'; return; }
    toast('কার্টে যোগ হয়েছে ✓');
  });

  // ---- ব্যানার স্লাইডার
  var slides = document.querySelectorAll('[data-slider] [data-slide]'), cur = 0, timer;
  function show(i) {
    if (!slides.length) return;
    slides[cur].classList.add('hidden'); slides[cur].classList.remove('block');
    cur = (i + slides.length) % slides.length;
    slides[cur].classList.remove('hidden'); slides[cur].classList.add('block');
    clearInterval(timer); timer = setInterval(function () { show(cur + 1); }, 5000);
  }
  if (slides.length > 1) timer = setInterval(function () { show(cur + 1); }, 5000);

  // ---- পণ্যের পেজ
  if (window.__viewItem) {
    var v = window.__viewItem;
    track('view_item', { ids: [v.id], value: v.price, items: [{ id: v.id, name: v.name, price: v.price, qty: 1 }] });
  }

  // ---- সার্ভার থেকে কার্টের পণ্যের দাম (ক্লায়েন্টের দাম বিশ্বাস করি না)
  function fetchCart(cb) {
    var c = load(), ids = Object.keys(c);
    if (!ids.length) { cb([], c); return; }
    fetch(BASE + '/api/products?ids=' + ids.join(','), { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (j) {
        var found = {};
        (j.products || []).forEach(function (p) { found[p.id] = true; });
        // মুছে ফেলা/অপ্রকাশিত পণ্য কার্ট থেকে বাদ
        var changed = false;
        ids.forEach(function (id) { if (!found[id]) { delete c[id]; changed = true; } });
        if (changed) save(c);
        cb(j.products || [], c);
      })
      .catch(function () { cb(null, c); });
  }

  // ---- কার্ট পেজ
  var cartPage = document.querySelector('[data-cart-page]');
  function renderCart() {
    fetchCart(function (products, c) {
      var list = cartPage.querySelector('[data-cart-list]'), empty = cartPage.querySelector('[data-cart-empty]'), sum = cartPage.querySelector('[data-cart-summary]');
      if (!products || !products.length) {
        empty.classList.remove('hidden'); list.classList.add('hidden'); sum.classList.add('hidden');
        if (products === null) empty.textContent = 'লোড করা যায়নি — পেজটা রিফ্রেশ করুন।';
        return;
      }
      var total = 0;
      list.innerHTML = products.map(function (p) {
        var q = c[p.id]; total += q * p.price;
        return '<div class="flex gap-3 p-3 items-center">' +
          (p.image ? '<img src="' + esc(p.image) + '" alt="" class="w-16 h-16 rounded-lg object-cover bg-slate-100">' : '<div class="w-16 h-16 rounded-lg bg-slate-100"></div>') +
          '<div class="flex-1 min-w-0"><a href="' + esc(p.url) + '" class="text-sm line-clamp-2">' + esc(p.name) + '</a><div class="text-sm text-brand font-semibold">' + money(p.price) + '</div>' +
          (p.available ? '' : '<div class="text-xs text-rose-600">স্টক শেষ</div>') + '</div>' +
          '<div class="flex items-center border border-slate-300 rounded-lg"><button class="px-2.5 py-1" data-set="' + p.id + '" data-d="-1">−</button><span class="px-2 text-sm">' + bn(q) + '</span><button class="px-2.5 py-1" data-set="' + p.id + '" data-d="1">+</button></div>' +
          '<button class="text-slate-400 hover:text-rose-600 px-2" data-remove="' + p.id + '" aria-label="মুছুন">✕</button></div>';
      }).join('');
      cartPage.querySelector('[data-cart-subtotal]').textContent = money(total);
      empty.classList.add('hidden'); list.classList.remove('hidden'); sum.classList.remove('hidden');
    });
  }
  if (cartPage) {
    cartPage.addEventListener('click', function (e) {
      var b = e.target.closest('[data-set],[data-remove]');
      if (!b) return;
      var c = load();
      if (b.hasAttribute('data-remove')) { delete c[b.getAttribute('data-remove')]; }
      else {
        var id = b.getAttribute('data-set');
        c[id] = Math.max(0, Math.min(50, (c[id] || 0) + parseInt(b.getAttribute('data-d'), 10)));
        if (!c[id]) delete c[id];
      }
      save(c); renderCart();
    });
    renderCart();
  }

  // ---- চেকআউট
  var form = document.querySelector('[data-checkout]');
  if (form) {
    var lines = [], subtotal = 0;
    var itemsBox = form.querySelector('[data-co-items]');
    var submit = form.querySelector('[data-co-submit]');
    function delivery() {
      var area = form.querySelector('input[name="area"]:checked');
      var free = parseFloat(form.getAttribute('data-free-over')) || 0;
      if (!area) return null;
      if (free > 0 && subtotal >= free) return 0;
      return parseFloat(form.getAttribute(area.value === 'inside' ? 'data-inside' : 'data-outside')) || 0;
    }
    function totals() {
      var d = delivery();
      form.querySelector('[data-co-subtotal]').textContent = money(subtotal);
      form.querySelector('[data-co-delivery]').textContent = d === null ? 'এলাকা বাছাই করুন' : (d === 0 ? 'ফ্রি' : money(d));
      form.querySelector('[data-co-total]').textContent = money(subtotal + (d || 0));
    }
    fetchCart(function (products, c) {
      if (!products || !products.length) {
        itemsBox.innerHTML = products === null ? '<div class="text-rose-600">লোড করা যায়নি — রিফ্রেশ করুন।</div>' : '<div class="text-slate-500">কার্ট খালি। <a class="text-brand" href="' + esc(BASE) + '/">পণ্য দেখুন →</a></div>';
        submit.disabled = true; totals(); return;
      }
      subtotal = 0; lines = [];
      itemsBox.innerHTML = products.map(function (p) {
        var q = c[p.id]; subtotal += q * p.price;
        lines.push({ id: String(p.id), name: p.name, price: p.price, qty: q });
        return '<div class="flex gap-2 items-center">' + (p.image ? '<img src="' + esc(p.image) + '" alt="" class="w-10 h-10 rounded object-cover">' : '') +
          '<span class="flex-1">' + esc(p.name) + ' × ' + bn(q) + '</span><span>' + money(q * p.price) + '</span>' +
          '<input type="hidden" name="items[' + p.id + ']" value="' + q + '"></div>';
      }).join('');
      totals();
      track('begin_checkout', { ids: lines.map(function (l) { return l.id; }), value: subtotal, items: lines });
    });
    form.addEventListener('change', function (e) { if (e.target.name === 'area') totals(); });
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = 'পাঠানো হচ্ছে…'; });

    // অসম্পূর্ণ অর্ডার: ফোন নম্বর পূর্ণ হলে প্যানেলে যায়
    var endpoint = form.getAttribute('data-collect'), sk = 'dnjit_ic', sid, last = '', t;
    try { sid = sessionStorage.getItem(sk); if (!sid) { sid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10); sessionStorage.setItem(sk, sid); } } catch (e) { sid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10); }
    function val(n) { var el = form.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; }
    function send() {
      var ph = val('phone').replace(/\D/g, '');
      if (!endpoint || ph.length < 11) return;
      var d = { session: sid, phone: ph, name: val('name'), address: val('address'), items: lines.map(function (l) { return { name: l.name, qty: l.qty, price: l.price }; }), total: subtotal + (delivery() || 0), url: location.href };
      var j = JSON.stringify(d);
      if (j === last) return; last = j;
      if (navigator.sendBeacon) navigator.sendBeacon(endpoint, new Blob([j], { type: 'text/plain' }));
      else fetch(endpoint, { method: 'POST', body: j, keepalive: true, mode: 'no-cors' });
    }
    form.addEventListener('input', function () { clearTimeout(t); t = setTimeout(send, 1500); });
    window.addEventListener('pagehide', function () { if (!submit.disabled) send(); });
  }

  // ---- অর্ডার সম্পন্ন
  if (window.__purchase) {
    var pu = window.__purchase;
    save({});
    try { sessionStorage.removeItem('dnjit_ic'); } catch (e) { /* */ }
    var done = 'purchased_' + pu.id, seen = false;
    try { seen = !!localStorage.getItem(done); localStorage.setItem(done, '1'); } catch (e) { /* */ }
    if (!seen) {
      track('purchase', { ids: pu.items.map(function (i) { return i.name; }), value: pu.value, tx: pu.id, items: pu.items.map(function (i) { return { id: i.name, name: i.name, price: i.price, qty: i.qty }; }) }, pu.event_id);
    }
  }

  count();
})();
