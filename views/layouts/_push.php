<?php /** ফোনের নোটিফিকেশন চালু করার বার্তাগুলো (public/assets/app/push.js) */ ?>
<div id="pushMsg" class="no-print fixed top-3 inset-x-3 z-50 mx-auto max-w-md rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 shadow-xl" role="status" hidden
  data-key="<?= e(url('notice/key')) ?>" data-sub="<?= e(url('notice/subscribe')) ?>" data-unsub="<?= e(url('notice/unsubscribe')) ?>">
  <p data-say="wait" hidden>চালু করা হচ্ছে…</p>
  <p data-say="on" hidden>চালু হয়েছে। এখনই একটা পরীক্ষার নোটিফিকেশন আসার কথা। না এলে ফোনের সেটিংসে Chrome-এর নোটিফিকেশন চালু আছে কি না দেখুন।</p>
  <p data-say="off" hidden>এই ফোনে নোটিফিকেশন বন্ধ করা হয়েছে।</p>
  <p data-say="blocked" hidden>নোটিফিকেশনের অনুমতি বন্ধ আছে। ঠিকানার ঘরের পাশের চিহ্ন চেপে Permissions থেকে Notifications চালু করুন, তারপর আবার চাপুন।</p>
  <p data-say="ios" hidden>iPhone-এ আগে Share থেকে "Add to Home Screen" দিন, তারপর ওই আইকন থেকে খুলে আবার চাপুন।</p>
  <p data-say="no" hidden>এই ব্রাউজারে নোটিফিকেশন চলে না। Chrome দিয়ে খুলুন।</p>
  <p data-say="fail" hidden>চালু করা গেল না। নেট দেখে একটু পরে আবার চেষ্টা করুন।</p>
</div>
<script src="<?= e(asset('app/push.js')) ?>" defer></script>
