/* নতুন অর্ডারের নোটিফিকেশন: চালু, বন্ধ, আর প্রতিবার লগইনে ফোনটাকে ঠিক মানুষের সাথে মেলানো। */
(() => {
  const box = document.getElementById('pushMsg');
  if (!box) return;
  const all = (s) => document.querySelectorAll(s);
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const app = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const works = 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
  const store = (s, k, v) => { try { if (v === undefined) return s().getItem(k); s().setItem(k, v); } catch { /* ব্যক্তিগত ব্রাউজিং */ } return null; };
  let timer;
  const say = (k) => {
    box.querySelectorAll('[data-say]').forEach((p) => { p.hidden = p.dataset.say !== k; });
    box.hidden = false;
    clearTimeout(timer);
    if (k !== 'wait') timer = setTimeout(() => { box.hidden = true; }, 9000);
  };
  const paint = (on) => {
    all('[data-push-off]').forEach((e) => { e.hidden = on; });
    all('[data-push-on]').forEach((e) => { e.hidden = !on; });
    all('[data-push-row] [data-push]').forEach((e) => e.setAttribute('aria-pressed', String(on)));
    const later = Date.now() - Number(store(() => localStorage, 'pushLater') || 0) < 30 * 864e5;
    all('[data-push-card]').forEach((e) => { e.hidden = on || later; });
  };
  const post = (url, data) => {
    const fd = new FormData();
    Object.entries(data).forEach(([k, v]) => fd.append(k, v));
    return fetch(url, { method: 'POST', body: fd, headers: { Accept: 'application/json', 'X-CSRF-Token': document.querySelector('meta[name="csrf-token"]').content } }).then((r) => { if (!r.ok) throw new Error(r.status); return r.json(); });
  };
  const send = (sub, hello) => { const k = sub.toJSON().keys; return post(box.dataset.sub, { endpoint: sub.endpoint, p256dh: k.p256dh, auth: k.auth, hello }); };
  const bytes = (s) => Uint8Array.from(atob(s.replace(/-/g, '+').replace(/_/g, '/')), (c) => c.charCodeAt(0));
  const current = () => navigator.serviceWorker.ready.then((r) => r.pushManager.getSubscription());

  const on = async () => {
    if (ios && !app) return say('ios');
    if (!works) return say('no');
    if (await Notification.requestPermission() !== 'granted') return say('blocked');
    say('wait');
    try {
      const { key } = await fetch(box.dataset.key, { headers: { Accept: 'application/json' } }).then((r) => r.json());
      const reg = await navigator.serviceWorker.ready;
      const old = await reg.pushManager.getSubscription();
      if (old) await old.unsubscribe();
      const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: bytes(key) });
      const r = await send(sub, '1');
      if (!r.ok) throw new Error(r.error);
      store(() => sessionStorage, 'pushSync', '1');
      paint(true);
      say('on');
    } catch { say('fail'); }
  };
  const off = async () => {
    try {
      const sub = await current();
      if (sub) { await post(box.dataset.unsub, { endpoint: sub.endpoint }); await sub.unsubscribe(); }
      paint(false);
      say('off');
    } catch { say('fail'); }
  };

  all('[data-push]').forEach((b) => b.addEventListener('click', async () => {
    b.disabled = true;
    await (b.getAttribute('aria-pressed') === 'true' ? off() : on());
    b.disabled = false;
  }));
  all('[data-push-later]').forEach((b) => b.addEventListener('click', () => { store(() => localStorage, 'pushLater', String(Date.now())); paint(false); }));
  box.addEventListener('click', () => { box.hidden = true; });

  if (!works && !ios) return; // এখানে চলবেই না, তাই বোতামও নয়
  all('[data-push-row]').forEach((e) => { e.hidden = false; });
  if (!works || Notification.permission !== 'granted') return paint(false);
  current().then((sub) => {
    paint(!!sub);
    if (sub && !store(() => sessionStorage, 'pushSync')) send(sub, '0').then(() => store(() => sessionStorage, 'pushSync', '1')).catch(() => {});
  });
})();
