<?php /** ফোনের নোটিফিকেশন চালু করার বার্তাগুলো (public/assets/app/push.js) */ ?>
<div id="pushMsg" class="no-print fixed top-3 inset-x-3 z-50 mx-auto max-w-md rounded-xl border border-slate-300 bg-white px-4 py-3 text-sm text-slate-900 shadow-xl" role="status" hidden
  data-key="<?= e(url('notice/key')) ?>" data-sub="<?= e(url('notice/subscribe')) ?>" data-unsub="<?= e(url('notice/unsubscribe')) ?>">
  <p data-say="wait" hidden>Turning on…</p>
  <p data-say="on" hidden>It is on. A test notification should arrive now. If it does not, check that notifications for Chrome are on in your phone settings.</p>
  <p data-say="off" hidden>Notifications are off on this phone.</p>
  <p data-say="blocked" hidden>Notifications are blocked. Tap the icon beside the address bar, turn on Notifications under Permissions, then try again.</p>
  <p data-say="ios" hidden>On iPhone, first choose "Add to Home Screen" from Share, then open it from that icon and try again.</p>
  <p data-say="no" hidden>This browser does not support notifications. Open the panel in Chrome.</p>
  <p data-say="fail" hidden>Could not turn it on. Check your internet and try again shortly.</p>
</div>
<script src="<?= e(asset('app/push.js')) ?>" defer></script>
