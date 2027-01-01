<?php /** ফোনে "ইনস্টল" বার্তা (public/assets/app/install.js দেখায়)। হোমপেজের CSS আলাদা, তাই স্টাইল এখানেই। */ ?>
<style>
.inst{position:fixed;top:calc(8px + env(safe-area-inset-top));left:8px;right:8px;z-index:60;max-width:30rem;margin:0 auto;background:#fff;color:#0f172a;border:1px solid #cbd5e1;border-radius:16px;box-shadow:0 12px 32px rgb(2 44 34/.28);padding:12px;font-size:15px;line-height:1.45}
.inst[hidden],.inst [hidden]{display:none}
.inst-row{display:flex;align-items:center;gap:12px}
.inst img{width:48px;height:48px;border-radius:12px;flex:none}
.inst-txt{flex:1;min-width:0}
.inst-txt b{display:block;font-weight:600}
.inst-txt span{color:#475569;font-size:13px}
.inst button{font:inherit;cursor:pointer;border:0;min-height:44px}
.inst-go{background:#047857;color:#fff;font-weight:600;border-radius:10px;padding:0 18px}
.inst-x{background:none;color:#475569;width:36px;margin-right:-6px;border-radius:10px;display:grid;place-items:center}
.inst button:focus-visible{outline:3px solid #10b981;outline-offset:2px}
.inst-how{margin:10px 2px 2px;color:#334155;font-size:14px}
@media (display-mode:standalone){.inst{display:none}}
@media print{.inst{display:none}}
</style>
<div class="inst" id="instBar" role="region" aria-label="অ্যাপ ইনস্টল" hidden>
  <div class="inst-row">
    <img src="<?= e(asset('app/cart-192.png')) ?>" width="48" height="48" alt="">
    <div class="inst-txt"><b>DNJ IT eCom অ্যাপ</b><span><?= e((string) parse_url(url('/'), PHP_URL_HOST)) ?></span></div>
    <button type="button" class="inst-go" id="instGo">ইনস্টল</button>
    <button type="button" class="inst-x" id="instX" aria-label="বন্ধ করুন"><svg width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 5l14 14M19 5L5 19"/></svg></button>
  </div>
  <p class="inst-how" data-how="ios" hidden>নিচের Share বোতাম চাপুন, তারপর "Add to Home Screen" বেছে নিন।</p>
  <p class="inst-how" data-how="android" hidden>ব্রাউজারের ⋮ মেনু চাপুন, তারপর "Install app" বা "Add to Home screen" বেছে নিন। না পেলে Chrome দিয়ে খুলুন।</p>
</div>
<script src="<?= e(asset('app/install.js')) ?>" defer></script>
