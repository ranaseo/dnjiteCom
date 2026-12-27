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
      if (window.__gtm) {
        window.dataLayer.push({ ecommerce: null });
        window.dataLayer.push({ event: name, ecommerce: { currency: 'BDT', value: data.value, transaction_id: data.tx, items: (data.items || []).map(function (i) { return { item_id: i.id, item_name: i.name, price: i.price, quantity: i.qty }; }) } });
      }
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

  // ---- ডিভাইস চেনার আইডি (একই ফোন/ব্রাউজার থেকে বারবার অর্ডার ধরতে)
  function deviceId() {
    var k = 'dnjit_dev', v;
    try { v = localStorage.getItem(k); if (!v) { v = Date.now().toString(36) + Math.random().toString(36).slice(2, 12); localStorage.setItem(k, v); } } catch (e) { v = ''; }
    return v;
  }
  // থ্যাংক ইউ পেজের "আরেকটি অর্ডার" — টোকেন মনে রাখি
  (function () {
    var m = location.search.match(/[?&]again=([A-Za-z0-9_-]{16,40})/);
    if (m) { try { sessionStorage.setItem('dnjit_again', m[1]); } catch (e) { /* */ } }
  })();

  // ---- চেকআউট
  var form = document.querySelector('[data-checkout]');
  if (form) {
    var cfgEl = form.querySelector('[data-checkout-config]');
    var cfg = cfgEl ? JSON.parse(cfgEl.textContent) : { mode: 'radio', inside: 0, outside: 0, flat: 0, freeOver: 0 };
    var geoEl = form.querySelector('[data-geo]'), geo = geoEl ? JSON.parse(geoEl.textContent) : null;
    var lines = [], subtotal = 0, coupon = null;
    var itemsBox = form.querySelector('[data-co-items]');
    var submit = form.querySelector('[data-co-submit]');
    var dev = form.querySelector('[data-device]'); if (dev) dev.value = deviceId();
    var againEl = form.querySelector('[data-again]');
    var againTok = ''; try { againTok = sessionStorage.getItem('dnjit_again') || ''; } catch (e) { /* */ }
    if (againEl && !againEl.value && againTok) {
      againEl.value = againTok;
      fetch(BASE + '/api/again?token=' + encodeURIComponent(againTok)).then(function (r) { return r.json(); }).then(function (j) {
        if (!j.ok) return;
        var n = form.querySelector('[name=name]'), p = form.querySelector('[name=phone]');
        if (n && !n.value) n.value = j.name; if (p && !p.value) p.value = j.phone;
      }).catch(function () { /* */ });
    }
    var dSel = form.querySelector('[data-district]'), tSel = form.querySelector('[data-thana]');
    function fillThanas() {
      if (!dSel || !tSel || !geo) return;
      var list = geo[dSel.value] || [], want = tSel.getAttribute('data-selected') || tSel.value;
      tSel.innerHTML = '<option value="">' + (dSel.value ? 'থানা বাছাই করুন' : 'আগে জেলা বাছাই করুন') + '</option>' + list.map(function (t) { return '<option' + (t === want ? ' selected' : '') + '>' + esc(t) + '</option>'; }).join('');
      tSel.removeAttribute('data-selected');
    }
    fillThanas();
    function area() {
      if (cfg.mode === 'flat') return 'flat';
      if (cfg.mode === 'district') {
        if (!dSel || !dSel.value || !tSel.value) return null;
        return dSel.value === cfg.insideDistrict && cfg.insideThanas.indexOf(tSel.value) >= 0 ? 'inside' : 'outside';
      }
      var r = form.querySelector('input[name="area"]:checked');
      return r ? r.value : null;
    }
    function off() { return coupon ? Math.min(coupon.discount || 0, subtotal) : 0; }
    function delivery(a) {
      if (!a) return null;
      if (coupon && coupon.free_delivery) return 0;
      if (cfg.freeOver > 0 && subtotal >= cfg.freeOver) return 0;
      return a === 'inside' ? cfg.inside : (a === 'outside' ? cfg.outside : cfg.flat);
    }
    function advance(a, d) {
      if (!cfg.adv || !a || d === null) return 0;
      if (cfg.adv.scope === 'outside' && a === 'inside') return 0;
      var t = subtotal - off() + d;
      return cfg.adv.mode === 'delivery' ? d : (cfg.adv.mode === 'full' ? t : Math.min(cfg.adv.fixed, t));
    }
    function totals() {
      var a = area(), d = delivery(a), adv = advance(a, d);
      form.querySelector('[data-co-subtotal]').textContent = money(subtotal);
      form.querySelector('[data-co-delivery]').textContent = d === null ? (cfg.mode === 'district' ? 'জেলা/থানা বাছাই করুন' : 'এলাকা বাছাই করুন') : (d === 0 ? 'ফ্রি' : money(d));
      form.querySelectorAll('[data-co-total]').forEach(function (el) { el.textContent = money(subtotal - off() + (d || 0)); });
      var dr = form.querySelector('[data-co-discount-row]');
      if (dr) { dr.classList.toggle('hidden', !(off() > 0)); dr.querySelector('[data-co-discount]').textContent = '−' + money(off()); }
      var box = form.querySelector('[data-adv-box]'), row = form.querySelector('[data-co-adv-row]');
      if (box) {
        box.classList.toggle('hidden', !(adv > 0));
        box.querySelector('[data-adv-amount]').textContent = money(adv);
        box.querySelectorAll('input[name=adv_method],input[name=adv_trx]').forEach(function (i) { i.required = adv > 0; });
      }
      if (row) { row.classList.toggle('hidden', !(adv > 0)); form.querySelector('[data-co-adv]').textContent = money(adv); }
    }
    // কুপন: হিসাব সার্ভারে, এখানে শুধু দেখাই
    var cIn = form.querySelector('[data-coupon]'), cMsg = form.querySelector('[data-coupon-msg]');
    function say(ok, text) { cMsg.textContent = text; cMsg.className = 'text-xs mt-1 ' + (ok ? 'text-green-700' : 'text-rose-700'); }
    function applyCoupon() {
      var code = cIn.value.trim();
      if (!code) { coupon = null; cMsg.className = 'hidden'; totals(); return; }
      fetch(BASE + '/api/coupon?subtotal=' + subtotal + '&code=' + encodeURIComponent(code), { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (j) {
        coupon = j.ok ? j : null;
        say(j.ok, j.ok ? (j.free_delivery ? 'ডেলিভারি ফ্রি হয়েছে' : money(j.discount) + ' ছাড় পেয়েছেন') : j.error);
        totals();
      }).catch(function () { say(false, 'কুপন দেখা যায়নি, আবার চেষ্টা করুন'); });
    }
    if (cIn) {
      form.querySelector('[data-coupon-apply]').addEventListener('click', applyCoupon);
      cIn.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); applyCoupon(); } });
      cIn.addEventListener('input', function () { if (coupon) { coupon = null; cMsg.className = 'hidden'; totals(); } });
    }

    // ল্যান্ডিং পেজ: কার্ট নেই, বাছাই করা প্যাকই অর্ডার
    if (cfg.landing) {
      var pick = function () {
        var r = form.querySelector('input[name="pack"]:checked'), pk = cfg.landing.packs[r ? +r.value : 0];
        subtotal = pk.price;
        lines = [{ id: cfg.landing.id, name: cfg.landing.name, price: pk.price / pk.qty, qty: pk.qty }];
        if (itemsBox) itemsBox.textContent = cfg.landing.name + ' · ' + pk.label;
        totals();
      };
      pick();
      form.addEventListener('change', function (e) { if (e.target.name === 'pack') pick(); });
      var began = false;
      form.addEventListener('focusin', function () { if (began) return; began = true; track('begin_checkout', { ids: [cfg.landing.id], value: subtotal, items: lines }); });
    } else fetchCart(function (products, c) {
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
      if (cIn && cIn.value.trim()) applyCoupon();
      track('begin_checkout', { ids: lines.map(function (l) { return l.id; }), value: subtotal, items: lines });
    });
    form.addEventListener('change', function (e) {
      if (e.target === dSel) fillThanas();
      if (e.target.name === 'area' || e.target === dSel || e.target === tSel) totals();
    });
    form.addEventListener('submit', function () { submit.disabled = true; submit.textContent = 'পাঠানো হচ্ছে…'; });

    // অসম্পূর্ণ অর্ডার: ফোন নম্বর পূর্ণ হলে প্যানেলে যায়
    var endpoint = form.getAttribute('data-collect'), sk = 'dnjit_ic', sid, last = '', t;
    try { sid = sessionStorage.getItem(sk); if (!sid) { sid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10); sessionStorage.setItem(sk, sid); } } catch (e) { sid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10); }
    function val(n) { var el = form.querySelector('[name="' + n + '"]'); return el ? el.value.trim() : ''; }
    function send() {
      var ph = val('phone').replace(/\D/g, '');
      if (!endpoint || ph.length < 11) return;
      var addr = [val('address'), val('thana'), val('district')].filter(Boolean).join(', ');
      // সাইজ, রঙ, নোট: চেকআউটের বাড়তি ঘরগুলো
      var details = [];
      form.querySelectorAll('[name="note"],[name^="f"]').forEach(function (el) {
        if (!/^(note|f\d)$/.test(el.name) || !el.value.trim()) return;
        var lb = form.querySelector('label[for="' + el.id + '"]');
        details.push({ label: lb ? lb.textContent.replace(/\s*(\*|\(ঐচ্ছিক\))\s*$/, '').trim() : '', value: el.value.trim() });
      });
      // price = পুরো লাইনের দাম (WooCommerce-এর মতোই)
      var d = { session: sid, phone: ph, name: val('name'), address: addr, details: details, items: lines.map(function (l) { return { pid: l.id, name: l.name, qty: l.qty, price: Math.round(l.price * l.qty * 100) / 100 }; }), total: subtotal - off() + (delivery(area()) || 0), url: location.href };
      var j = JSON.stringify(d);
      if (j === last) return; last = j;
      if (navigator.sendBeacon) navigator.sendBeacon(endpoint, new Blob([j], { type: 'text/plain' }));
      else fetch(endpoint, { method: 'POST', body: j, keepalive: true, mode: 'no-cors' });
    }
    form.addEventListener('input', function () { clearTimeout(t); t = setTimeout(send, 1500); });
    form.addEventListener('change', function () { clearTimeout(t); t = setTimeout(send, 1500); });
    window.addEventListener('pagehide', function () { if (!submit.disabled) send(); });
  }

  // ---- অর্ডার সম্পন্ন
  if (window.__purchase) {
    var pu = window.__purchase;
    if (!pu.landing) save({});
    try { sessionStorage.removeItem('dnjit_ic'); sessionStorage.removeItem('dnjit_again'); } catch (e) { /* */ }
    var done = 'purchased_' + pu.id, seen = false;
    try { seen = !!localStorage.getItem(done); localStorage.setItem(done, '1'); } catch (e) { /* */ }
    if (!seen) {
      track('purchase', { ids: pu.items.map(function (i) { return i.name; }), value: pu.value, tx: pu.id, items: pu.items.map(function (i) { return { id: i.name, name: i.name, price: i.price, qty: i.qty }; }) }, pu.event_id);
    }
  }

  // ---- চ্যাটবট
  var chat = document.querySelector('[data-chat]');
  if (chat) {
    var panel = chat.querySelector('[data-chat-panel]'), tog = chat.querySelector('[data-chat-toggle]'), log = chat.querySelector('[data-chat-log]');
    var faqEl = chat.querySelector('[data-chat-faq]'), faq = faqEl ? JSON.parse(faqEl.textContent) : [];
    function openChat(v) { panel.classList.toggle('hidden', !v); tog.setAttribute('aria-expanded', v ? 'true' : 'false'); }
    tog.addEventListener('click', function () { openChat(panel.classList.contains('hidden')); });
    chat.querySelector('[data-chat-close]').addEventListener('click', function () { openChat(false); });
    chat.addEventListener('click', function (e) {
      var b = e.target.closest('[data-chat-q]');
      if (!b) return;
      var f = faq[+b.getAttribute('data-chat-q')];
      if (!f) return;
      log.insertAdjacentHTML('beforeend', '<div class="bg-brand text-white rounded-xl rounded-tr-sm px-3 py-2 w-fit max-w-[85%] ml-auto">' + esc(f.q) + '</div><div class="bg-slate-100 rounded-xl rounded-tl-sm px-3 py-2 w-fit max-w-[85%] whitespace-pre-line">' + esc(f.a) + '</div>');
      log.scrollTop = log.scrollHeight;
    });
  }

  count();
})();
