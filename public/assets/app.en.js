/* DNJ IT eCom — প্যানেলের ছোট জাভাস্ক্রিপ্ট (কোনো লাইব্রেরি ছাড়া) */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => Array.from(r.querySelectorAll(s));
  const bn = (v) => String(v);
  const money = (n) => '৳' + bn(Math.round(n).toLocaleString('en-US'));
  const csrf = () => $('meta[name="csrf-token"]')?.content || '';
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

  // মোবাইলে সাইডবার
  const sidebar = $('#sidebar'), backdrop = $('#backdrop');
  const toggle = (open) => { sidebar?.classList.toggle('-translate-x-full', !open); backdrop?.classList.toggle('hidden', !open); };
  document.querySelector('[data-menu]')?.addEventListener('click', () => toggle(true));
  $('#menuBtn')?.addEventListener('click', () => toggle(sidebar.classList.contains('-translate-x-full')));
  backdrop?.addEventListener('click', () => toggle(false));

  // কপি বোতাম: data-copy="#ইনপুটের-id"
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-copy]');
    if (!btn) return;
    e.preventDefault();
    // "#id" হলে সেই ঘরের লেখা, নইলে data-copy-র মানটাই
    const isSel = btn.dataset.copy.startsWith('#');
    const src = isSel ? $(btn.dataset.copy) : null;
    if (isSel && !src) return;
    const text = isSel ? (src.value ?? src.textContent) : btn.dataset.copy;
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      src?.select?.();
      document.execCommand('copy');
    }
    const old = btn.textContent;
    btn.textContent = 'Copied ✓';
    setTimeout(() => { btn.textContent = old; }, 2000);
  });

  // অসম্পূর্ণ অর্ডার: কল/WhatsApp চাপলে মনে রাখি, লিংক নিজের মতো খোলে
  document.addEventListener('click', (e) => {
    const a = e.target.closest('[data-contact]');
    if (!a) return;
    const fd = new FormData();
    fd.append('_token', csrf());
    fd.append('how', a.dataset.how);
    fetch(a.dataset.contact, { method: 'POST', body: fd, keepalive: true, headers: { Accept: 'application/json' } }).then((r) => r.json()).then((j) => {
      const m = a.closest('[data-row]')?.querySelector('[data-contacted]');
      if (j.ok && m) { m.textContent = a.dataset.how === 'call' ? 'You called just now' : 'You opened WhatsApp just now'; m.classList.remove('hidden'); }
    }).catch(() => {});
  });

  // নিশ্চিত করার প্রশ্ন
  document.addEventListener('click', (e) => {
    const el = e.target.closest('[data-confirm]');
    if (el && !window.confirm(el.dataset.confirm)) { e.preventDefault(); e.stopPropagation(); }
  }, true);

  // বুকিংয়ের বোতাম দুবার চাপলে যেন দুটো পার্সেল না হয়
  document.addEventListener('submit', (e) => {
    if (e.defaultPrevented || !String(e.submitter?.formAction || e.target.action).includes('/courier/book')) return;
    setTimeout(() => $$('button', e.target).forEach((b) => { b.disabled = true; }), 0);
  });
  window.addEventListener('pageshow', (e) => { if (e.persisted) location.reload(); });

  // টেবিলে চেকবক্স বাছাই
  const checkAll = $('#checkAll');
  const rows = () => $$('.rowCheck:not(:disabled)');
  const refreshSelection = () => {
    const sel = rows().filter((c) => c.checked);
    if ($('#selCount')) $('#selCount').textContent = bn(sel.length);
    if ($('#selCod')) $('#selCod').textContent = money(sel.reduce((s, c) => s + parseFloat(c.dataset.cod || 0), 0));
    $$('[data-needs-selection]').forEach((b) => { b.disabled = sel.length === 0; });
    if (checkAll) checkAll.checked = sel.length > 0 && sel.length === rows().length;
  };
  checkAll?.addEventListener('change', () => { rows().forEach((c) => { c.checked = checkAll.checked; }); refreshSelection(); });
  document.addEventListener('change', (e) => { if (e.target.classList?.contains('rowCheck')) refreshSelection(); });
  refreshSelection();

  $('#printSel')?.addEventListener('click', () => {
    const ids = rows().filter((c) => c.checked).map((c) => c.value);
    if (ids.length) window.open(window.LABEL_URL + '?orders=' + ids.join(','), '_blank');
  });

  // ---------- অর্ডার ফর্ম ----------
  const form = $('#orderForm');
  if (form && window.ORDER_FORM) {
    const cfg = window.ORDER_FORM;
    const itemsBox = $('#items');
    const options = $$('#productList option').map((o) => ({ name: o.value, id: o.dataset.id, price: o.dataset.price, sku: o.dataset.sku }));

    const renumber = () => $$('.item', itemsBox).forEach((row, i) => {
      $$('input', row).forEach((inp) => { inp.name = inp.name.replace(/items\[\d+\]/, `items[${i}]`); });
    });
    const recalc = () => {
      let sub = 0;
      $$('.item', itemsBox).forEach((row) => {
        const q = parseFloat($('.qty', row).value) || 0, p = parseFloat($('.price', row).value) || 0;
        $('.line', row).textContent = money(q * p);
        sub += q * p;
      });
      const d = parseFloat($('#delivery_charge').value) || 0, disc = parseFloat($('#discount').value) || 0, adv = parseFloat($('#advance_paid').value) || 0;
      const total = Math.max(0, sub + d - disc);
      $('#tSub').textContent = money(sub);
      $('#tTotal').textContent = money(total);
      $('#tCod').textContent = money(Math.max(0, total - adv));
    };
    const matchProduct = (row) => {
      const name = $('.pname', row).value.trim().toLowerCase();
      const p = options.find((o) => o.name.toLowerCase() === name || (o.sku && o.sku.toLowerCase() === name));
      if (p) {
        $('.pid', row).value = p.id;
        $('.pname', row).value = p.name;
        if (!$('.price', row).value) $('.price', row).value = p.price;
      } else {
        $('.pid', row).value = '';
      }
      recalc();
    };
    itemsBox.addEventListener('input', (e) => {
      if (e.target.classList.contains('pname')) matchProduct(e.target.closest('.item'));
      else recalc();
    });
    itemsBox.addEventListener('click', (e) => {
      if (!e.target.classList.contains('rm')) return;
      if ($$('.item', itemsBox).length > 1) { e.target.closest('.item').remove(); renumber(); recalc(); }
    });
    $('#addItem').addEventListener('click', () => {
      const first = $('.item', itemsBox);
      const clone = first.cloneNode(true);
      $$('input', clone).forEach((i) => { i.value = i.classList.contains('qty') ? '1' : ''; });
      itemsBox.appendChild(clone);
      renumber(); recalc();
      $('.pname', clone).focus();
    });
    $$('.calc').forEach((i) => i.addEventListener('input', recalc));
    recalc();

    // ফ্রড চেক — ফোন নম্বর লিখলেই
    const fraudBox = $('#fraudBox');
    let lastPhone = '';
    const levelClass = { safe: 'bg-green-100 text-green-800', caution: 'bg-amber-100 text-amber-800', risky: 'bg-rose-100 text-rose-800', new: 'bg-sky-100 text-sky-800' };
    const checkFraud = async () => {
      const phone = $('#recipient_phone').value.replace(/[০-৯]/g, (d) => '০১২৩৪৫৬৭৮৯'.indexOf(d)).replace(/\D/g, '').replace(/^88/, '');
      if (!cfg.fraudUrl || phone.length !== 11 || phone === lastPhone) return;
      lastPhone = phone;
      fraudBox.innerHTML = '<span class="text-slate-500">Checking for fraud…</span>';
      try {
        const r = await fetch(cfg.fraudUrl + '?phone=' + encodeURIComponent(phone), { headers: { Accept: 'application/json' } });
        const d = await r.json();
        if (!d.ok) { fraudBox.innerHTML = `<span class="text-rose-600">${esc(d.error)}</span>`; return; }
        const rate = d.rate === null ? 'No history' : bn(d.rate) + '% successful';
        const blocked = d.blocked_by ? ' · <b class="text-rose-700">' + bn(d.blocked_by) + ' shop(s) blocked</b>' : '';
        fraudBox.innerHTML = `<span class="badge ${levelClass[d.level]}">${esc(d.level_label)}</span> <span class="num">${rate}</span> · Delivered ${bn(d.delivered)}, returned ${bn(d.returned)}${blocked} <a target="_blank" href="${cfg.fraudPage}?phone=${phone}">Details</a><div class="text-slate-500 mt-0.5">${esc(d.advice)}</div>`;
      } catch (err) {
        fraudBox.innerHTML = '<span class="text-slate-500">Fraud check failed</span>';
      }
    };
    $('#recipient_phone').addEventListener('blur', checkFraud);
    $('#recipient_phone').addEventListener('input', () => { if ($('#recipient_phone').value.replace(/\D/g, '').length >= 11) checkFraud(); });
    if ($('#recipient_phone').value) checkFraud();

    // মেসেজ পেস্ট করে পূরণ
    const showDupes = (list) => {
      const box = $('#dupeBox');
      const others = (list || []).filter((d) => d.id !== cfg.currentId);
      if (!others.length) { box.classList.add('hidden'); return; }
      box.classList.remove('hidden');
      box.innerHTML = '⚠ This number has other open orders: ' + others.map((d) => `<a target="_blank" href="${cfg.orderUrl}/${d.id}" class="font-medium">${esc(d.invoice)}</a>`).join(', ');
    };
    $('#parseBtn')?.addEventListener('click', async () => {
      const text = $('#pasteBox').value.trim();
      if (!text) return;
      $('#parseMsg').textContent = 'Reading…';
      const body = new URLSearchParams({ text, _token: csrf() });
      const r = await fetch(cfg.parseUrl, { method: 'POST', body, headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } });
      const d = await r.json();
      if (!d.ok) { $('#parseMsg').textContent = d.error || 'Could not read it'; return; }
      const p = d.parsed;
      if (p.phone) $('#recipient_phone').value = p.phone;
      if (p.name) $('#recipient_name').value = p.name; else if (d.customer?.name) $('#recipient_name').value = d.customer.name;
      if (p.address) $('#recipient_address').value = p.address; else if (d.customer?.address) $('#recipient_address').value = d.customer.address;
      if (p.note) $('#note').value = p.note;
      const firstRow = $('.item', itemsBox);
      if (p.product && !$('.pname', firstRow).value) { $('.pname', firstRow).value = p.product; matchProduct(firstRow); }
      if (p.qty) $('.qty', firstRow).value = p.qty;
      if (p.amount && !$('.price', firstRow).value) {
        const qty = parseFloat($('.qty', firstRow).value) || 1;
        const delivery = parseFloat($('#delivery_charge').value) || 0;
        // মেসেজের "মোট" সাধারণত ডেলিভারি সহ — একক দাম আন্দাজ করি
        $('.price', firstRow).value = Math.max(0, Math.round((p.amount - delivery) / qty));
      }
      recalc();
      const found = ['phone', 'name', 'address'].filter((k) => p[k]).length;
      $('#parseMsg').textContent = found === 3 ? '✓ Name, phone and address filled in. Please check them' : 'Some details were not found; enter them by hand';
      if (d.customer?.is_blocked == 1) $('#parseMsg').innerHTML += ' · <b class="text-rose-700">This customer is blocked</b>';
      lastPhone = ''; checkFraud(); showDupes(d.duplicates);
    });
  }

  // Pathao শহর → জোন → এরিয়া
  const loc = $('#pathaoLoc');
  if (loc) {
    const [city, zone, area] = $$('select', loc);
    const load = async (sel, type, parent, selected) => {
      sel.innerHTML = '<option value="">Loading…</option>';
      try {
        const r = await fetch(`${loc.dataset.url}?type=${type}&parent=${parent || 0}`, { headers: { Accept: 'application/json' } });
        const d = await r.json();
        sel.innerHTML = '<option value="">—</option>' + (d.items || []).map((i) => `<option value="${i.id}" ${String(i.id) === String(selected) ? 'selected' : ''}>${esc(i.name)}</option>`).join('');
      } catch (e) { sel.innerHTML = '<option value="">Could not load</option>'; }
    };
    city.addEventListener('focus', () => { if (city.options.length <= 1) load(city, 'cities', 0, loc.dataset.city); }, { once: true });
    city.addEventListener('change', () => { area.innerHTML = '<option value="">—</option>'; if (city.value) load(zone, 'zones', city.value); });
    zone.addEventListener('change', () => { if (zone.value) load(area, 'areas', zone.value); });
    if (loc.dataset.city) {
      load(city, 'cities', 0, loc.dataset.city).then(() => loc.dataset.zone && load(zone, 'zones', loc.dataset.city, loc.dataset.zone))
        .then(() => loc.dataset.area && load(area, 'areas', loc.dataset.zone, loc.dataset.area));
    }
  }

  // ছবি আপলোড (স্টোর): data-upload="ফোল্ডার" ফাইল বাছাই করলে URL ঘরে বসে
  async function uploadImage(file, folder) {
    const fd = new FormData();
    fd.append('file', file); fd.append('folder', folder); fd.append('_token', csrf());
    const r = await fetch((document.body.dataset.base || '') + '/store/upload', { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf() } });
    const j = await r.json().catch(() => ({ ok: false, error: 'Upload failed (' + r.status + ')' }));
    if (!j.ok) throw new Error(j.error || 'Upload failed');
    return j.url;
  }
  document.addEventListener('change', async (e) => {
    const inp = e.target.closest('input[type=file][data-upload]');
    if (!inp || !inp.files.length) return;
    const wrap = inp.closest('[data-image-field],[data-images-field]');
    const label = inp.closest('label'), old = label?.firstChild?.textContent;
    if (label?.firstChild) label.firstChild.textContent = 'Uploading…';
    try {
      for (const f of Array.from(inp.files)) {
        const url = await uploadImage(f, inp.dataset.upload);
        if (wrap?.matches('[data-images-field]')) {
          const ta = wrap.querySelector('textarea');
          ta.value = (ta.value.trim() ? ta.value.trim() + '\n' : '') + url;
          ta.dispatchEvent(new Event('input', { bubbles: true }));
        } else if (wrap) {
          wrap.querySelector('[data-image-input]').value = url;
          const pv = wrap.querySelector('[data-image-preview]');
          if (pv) { pv.src = url; pv.classList.remove('invisible'); }
        }
      }
    } catch (err) {
      alert(err.message);
    } finally {
      if (label?.firstChild) label.firstChild.textContent = old;
      inp.value = '';
    }
  });
  // একাধিক ছবির ঘরের প্রিভিউ
  const renderThumbs = (wrap) => {
    const box = wrap.querySelector('[data-thumbs]');
    if (!box) return;
    const urls = wrap.querySelector('textarea').value.split(/\s+/).filter((u) => /^https?:\/\/|^\//.test(u));
    box.innerHTML = urls.map((u) => '<img src="' + esc(u) + '" alt="" class="w-16 h-16 rounded-lg object-cover border border-slate-200 bg-slate-100">').join('');
  };
  $$('[data-images-field]').forEach((w) => { renderThumbs(w); w.addEventListener('input', () => renderThumbs(w)); });
  document.addEventListener('input', (e) => {
    const inp = e.target.closest('[data-image-input]');
    if (!inp) return;
    const pv = inp.closest('[data-image-field]')?.querySelector('[data-image-preview]');
    if (pv) { pv.src = inp.value || 'data:,'; pv.classList.toggle('invisible', !inp.value); }
  });

  // পেজে পেজে চলা কাজ (WooCommerce ইমপোর্ট, শিটে আগের অর্ডার) — শেষ না হওয়া পর্যন্ত পরের পেজ চায়
  const postJson = async (url, data) => {
    const body = new URLSearchParams({ ...data, _token: csrf() });
    const r = await fetch(url, { method: 'POST', body, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf() } });
    const j = await r.json().catch(() => ({ ok: false, message: 'No answer from the server (' + r.status + ')' }));
    if (!r.ok || !j.ok) throw new Error(j.message || j.error || 'Failed');
    return j;
  };
  $$('[data-woo-import]').forEach((box) => {
    const status = box.querySelector('[data-woo-status]');
    box.querySelectorAll('[data-woo-run]').forEach((btn) => btn.addEventListener('click', async () => {
      const what = btn.dataset.wooRun, since = box.querySelector('[data-woo-since]')?.value || '0';
      const label = what === 'products' ? 'Products' : 'Orders';
      box.querySelectorAll('button').forEach((b) => { b.disabled = true; });
      let page = 1, created = 0, updated = 0, skipped = 0;
      try {
        while (page) {
          status.textContent = label + ' importing… page ' + bn(page) + ' (new ' + bn(created) + ', already there ' + bn(updated) + ')';
          const j = await postJson(box.dataset.wooImport, { what, page, since });
          created += j.created; updated += j.updated; skipped += j.skipped;
          page = j.next;
        }
        status.textContent = '✓ ' + label + ' imported: new ' + bn(created) + ', already there/updated ' + bn(updated) + (skipped ? ', skipped ' + bn(skipped) : '');
      } catch (err) {
        status.textContent = '✗ ' + err.message + ' (what has arrived is kept; run it again to get the rest)';
      } finally {
        box.querySelectorAll('button').forEach((b) => { b.disabled = false; });
      }
    }));
  });
  $$('[data-gs-backfill]').forEach((btn) => btn.addEventListener('click', async () => {
    const status = $('[data-gs-status]');
    if (!window.confirm('Send all earlier orders to the sheet? (Rows with the same invoice are updated, not duplicated)')) return;
    btn.disabled = true;
    let after = 0, sent = 0;
    try {
      while (after !== null) {
        status.textContent = 'Sending… ' + bn(sent) + '';
        const j = await postJson(btn.dataset.gsBackfill, { after });
        sent += j.sent; after = j.next;
      }
      status.textContent = '✓ ' + bn(sent) + ' orders sent to the sheet';
    } catch (err) {
      status.textContent = '✗ ' + err.message;
    } finally { btn.disabled = false; }
  }));

  // অটো কলের কণ্ঠ: ফোন বা কম্পিউটারের মাইক থেকে রেকর্ড, তারপর ফাইলের ঘরে বসে
  $$('[data-voice]').forEach((form) => {
    const btn = form.querySelector('[data-rec]'), note = form.querySelector('[data-rec-note]'), play = form.querySelector('[data-rec-play]'), file = form.querySelector('input[type=file]');
    const start = btn.textContent;
    let rec = null, timer = null;
    const show = (f) => { play.src = URL.createObjectURL(f); play.classList.remove('hidden'); note.textContent = 'Listen, then press Save if it sounds right'; };
    file.addEventListener('change', () => file.files[0] && show(file.files[0]));
    if (!navigator.mediaDevices || !window.MediaRecorder) { btn.classList.add('hidden'); return; }
    btn.addEventListener('click', async () => {
      if (rec) { rec.stop(); return; }
      let stream;
      try { stream = await navigator.mediaDevices.getUserMedia({ audio: true }); } catch (e) { note.textContent = 'Allow microphone access'; return; }
      const chunks = [];
      rec = new MediaRecorder(stream);
      rec.ondataavailable = (e) => e.data.size && chunks.push(e.data);
      rec.onstop = () => {
        clearInterval(timer);
        stream.getTracks().forEach((t) => t.stop());
        const type = (rec.mimeType || 'audio/webm').split(';')[0], ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm';
        const dt = new DataTransfer();
        dt.items.add(new File(chunks, 'record.' + ext, { type }));
        file.files = dt.files;
        rec = null; btn.textContent = start;
        show(file.files[0]);
      };
      let sec = 0;
      const tick = () => { note.textContent = 'Recording… ' + bn(sec) + ' seconds'; if (sec++ >= 40 && rec) rec.stop(); };
      rec.start(); tick(); timer = setInterval(tick, 1000);
      btn.textContent = btn.dataset.recStop;
    });
  });

  // এক ক্লিকে WhatsApp বা SMS (OrderMessage)
  const msgBox = $('#msgBox');
  if (msgBox) {
    const tpls = JSON.parse($('#msgTpls').textContent), text = $('#msgText'), status = msgBox.querySelector('[data-msg-status]');
    const go = (k) => msgBox.querySelector('[data-msg-go="' + k + '"]'), smsBtn = msgBox.querySelector('[data-msg-sms]');
    let row = null, cur = null;
    // OrderMessage::fill-এর মতোই
    const fill = (t, v) => t.replace(/^[^\n:{}]*:[ ]*(\{[a-z]+\})[ ]*(?:\n|(?![\s\S]))/gmu, (m, k) => (v[k] === '' ? '' : m)).replace(/\{[a-z]+\}/g, (k) => v[k] ?? k).replace(/ +([,।])/g, '$1').replace(/ {2,}/g, ' ').replace(/\n{3,}/g, '\n\n').trimStart();
    const sync = () => {
      const t = text.value, uni = /[^\x00-\x7F]/.test(t), n = [...t].length, one = uni ? 70 : 160, many = uni ? 67 : 153;
      go('whatsapp').href = 'https://wa.me/88' + cur.phone + '?text=' + encodeURIComponent(t);
      go('phone').href = 'sms:+88' + cur.phone + '?&body=' + encodeURIComponent(t);
      msgBox.querySelector('[data-msg-count]').textContent = bn(n) + ' characters, as SMS: ' + bn(n <= one ? 1 : Math.ceil(n / many)) + '';
    };
    const pick = (k) => {
      text.value = fill(tpls[k].text, cur.vars);
      msgBox.querySelectorAll('[data-tpl]').forEach((b) => { const on = b.dataset.tpl === k; b.setAttribute('aria-pressed', on); b.classList.toggle('btn-primary', on); });
      sync();
    };
    const mark = (r, how) => { const l = r.querySelector('[data-msg-last]'); if (l) l.textContent = { call: 'Phone call', whatsapp: 'WhatsApp', phone: 'Phone SMS', sms: 'SMS' }[how] + ': just now'; };
    const log = (r, how, t) => { postJson(r.dataset.msgUrl, { how, text: t }).then(() => mark(r, how)).catch(() => {}); };
    Object.keys(tpls).forEach((k) => {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'btn btn-sm'; b.dataset.tpl = k; b.textContent = tpls[k].label;
      b.addEventListener('click', () => pick(k));
      msgBox.querySelector('[data-msg-tpls]').append(b);
    });
    if (window.matchMedia('(pointer: coarse)').matches) go('phone').classList.remove('hidden');
    text.addEventListener('input', sync);
    document.addEventListener('click', (e) => {
      const r = e.target.closest('[data-msg]');
      if (!r) return;
      const d = JSON.parse(r.dataset.msg);
      if (e.target.closest('[data-msg-call]')) { log(r, 'call', ''); return; }
      if (e.target.closest('[data-msg-direct]')) { log(r, 'whatsapp', fill(tpls[d.tpl].text, d.vars)); return; }
      if (!e.target.closest('[data-msg-open]')) return;
      row = r; cur = d; status.textContent = ''; if (smsBtn) smsBtn.disabled = false;
      msgBox.querySelector('[data-msg-to]').textContent = (d.vars['{name}'] ? d.vars['{name}'] + ', ' : '') + d.phone + ' (' + d.vars['{invoice}'] + ')';
      pick(d.tpl); msgBox.showModal();
    });
    ['whatsapp', 'phone'].forEach((k) => go(k).addEventListener('click', () => { log(row, k, text.value); msgBox.close(); }));
    msgBox.querySelector('[data-msg-close]').addEventListener('click', () => msgBox.close());
    msgBox.addEventListener('click', (e) => { if (e.target === msgBox) msgBox.close(); });
    smsBtn?.addEventListener('click', async () => {
      smsBtn.disabled = true; status.textContent = 'Sending…';
      try { await postJson(row.dataset.msgUrl, { how: 'sms', text: text.value }); status.textContent = '✓ SMS sent'; mark(row, 'sms'); }
      catch (err) { status.textContent = '✗ ' + err.message; smsBtn.disabled = false; }
    });
  }

  // WhatsApp ইনবক্স
  const inbox = $('[data-inbox]');
  if (inbox) {
    const list = inbox.querySelector('[data-inbox-list]'), msgs = inbox.querySelector('[data-inbox-msgs]'), form = inbox.querySelector('[data-inbox-send]'), chat = Number(inbox.dataset.chat);
    const bottom = () => { if (msgs) msgs.scrollTop = msgs.scrollHeight; };
    const near = () => msgs && msgs.scrollHeight - msgs.scrollTop - msgs.clientHeight < 120;
    const apply = (j) => {
      if (!msgs) return;
      const stick = near();
      const tmp = document.createElement('div');
      tmp.innerHTML = j.html || '';
      [...tmp.children].forEach((el) => { if (!msgs.querySelector('[data-mid="' + el.dataset.mid + '"]')) msgs.append(el); });
      Object.entries(j.ticks || {}).forEach(([id, h]) => { const t = msgs.querySelector('[data-mid="' + id + '"] [data-tick]'); if (t && t.innerHTML !== h) t.innerHTML = h; });
      msgs.dataset.last = Math.max(Number(msgs.dataset.last), j.last || 0);
      form.classList.toggle('hidden', !j.canReply);
      inbox.querySelector('[data-inbox-closed]').classList.toggle('hidden', j.canReply);
      if (stick) bottom();
    };
    bottom();
    msgs?.querySelectorAll('img').forEach((i) => i.addEventListener('load', () => near() && bottom()));
    let busy = false;
    const poll = async () => {
      if (busy || document.hidden) return;
      busy = true;
      try {
        const u = new URL(inbox.dataset.poll, location.href);
        if (chat) { u.searchParams.set('chat', chat); u.searchParams.set('after', msgs.dataset.last); }
        const r = await fetch(u, { headers: { Accept: 'application/json' } });
        const j = r.ok ? await r.json() : null;
        if (j?.ok) { list.innerHTML = j.list; if (chat) apply(j); }
      } catch (e) { /* পরের বার আবার */ } finally { busy = false; }
    };
    setInterval(poll, 12000);
    document.addEventListener('visibilitychange', poll);
    if (form) {
      const ta = form.elements.text, file = form.elements.image, status = form.querySelector('[data-inbox-status]'), btn = form.querySelector('button:not([type=button])');
      const grow = () => { ta.style.height = 'auto'; ta.style.height = Math.min(ta.scrollHeight + 2, 160) + 'px'; };
      ta.addEventListener('input', grow);
      form.querySelectorAll('[data-ready]').forEach((b) => b.addEventListener('click', () => { ta.value = b.dataset.ready; grow(); ta.focus(); }));
      file.addEventListener('change', () => { status.textContent = file.files[0] ? 'Photo: ' + file.files[0].name : ''; });
      ta.addEventListener('keydown', (e) => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !window.matchMedia('(pointer: coarse)').matches) { e.preventDefault(); form.requestSubmit(); } });
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (btn.disabled || (!ta.value.trim() && !file.files[0])) return;
        btn.disabled = true; status.textContent = 'Sending…';
        try {
          const fd = new FormData(form);
          fd.append('after', msgs.dataset.last);
          const r = await fetch(form.action, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': csrf() } });
          const j = await r.json().catch(() => ({}));
          if (!r.ok || !j.ok) throw new Error(j.error || j.message || 'Message not sent, try again');
          apply(j); bottom(); ta.value = ''; file.value = ''; status.textContent = ''; grow();
        } catch (err) { status.textContent = '✗ ' + err.message; } finally { btn.disabled = false; ta.focus(); }
      });
    }
  }
})();
