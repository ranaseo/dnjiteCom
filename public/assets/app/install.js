/* ফোনে অ্যাপের মতো ইনস্টল: Chrome তৈরি হলে বার্তা দেখাই, "ইনস্টল" চাপলে ফোনের নিজের জানালা খোলে। */
(() => {
  const bar = document.getElementById('instBar');
  const links = document.querySelectorAll('[data-install]');
  const phone = matchMedia('(max-width: 1023px)').matches;
  const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
  const installed = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
  const KEY = 'instLater', DAYS = 14;
  const later = () => { try { return Date.now() - Number(localStorage.getItem(KEY) || 0) < DAYS * 864e5; } catch { return false; } };
  const snooze = () => { try { localStorage.setItem(KEY, String(Date.now())); } catch { /* ব্যক্তিগত ব্রাউজিং */ } };

  if ('serviceWorker' in navigator && window.isSecureContext) navigator.serviceWorker.register('/sw.js').catch(() => {});
  if (!bar || installed) return;

  let ask = null;
  const show = () => { bar.hidden = false; };
  const hide = () => { bar.hidden = true; };
  const how = () => { show(); bar.querySelector(`[data-how="${ios ? 'ios' : 'android'}"]`).hidden = false; document.getElementById('instGo').hidden = true; };
  const go = async () => {
    if (!ask) return how();
    const p = ask;
    ask = null; // এক বার্তা একবারই খোলা যায়, পরে Chrome আবার দেয়
    hide();
    p.prompt();
    const { outcome } = await p.userChoice;
    if (outcome !== 'accepted') snooze();
  };

  if (phone) links.forEach((a) => { a.hidden = false; });
  window.addEventListener('beforeinstallprompt', (e) => {
    if (phone) e.preventDefault(); // Chrome-এর নিজেরটা আর আমাদেরটা যেন একসাথে না আসে
    ask = e;
    links.forEach((a) => { a.hidden = false; });
    if (phone && !later()) show();
  });
  window.addEventListener('appinstalled', () => { hide(); links.forEach((a) => { a.hidden = true; }); });
  // iPhone-এ কোনো সংকেত আসে না, তাই একটু পরে নিজে থেকে
  if (ios && phone && !later()) setTimeout(show, 4000);

  document.getElementById('instGo').addEventListener('click', go);
  document.getElementById('instX').addEventListener('click', () => { hide(); snooze(); });
  links.forEach((a) => a.addEventListener('click', go));
})();
