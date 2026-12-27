<?php /** মেসেজ পাঠানোর জানালা: app.js [data-msg] দেখুন */ ?>
<dialog id="msgBox" class="w-[min(94vw,30rem)] rounded-xl p-0 m-auto backdrop:bg-slate-900/50" aria-labelledby="msgTitle">
  <div class="p-5 space-y-4">
    <div class="flex items-start justify-between gap-3">
      <div><h2 id="msgTitle" class="font-semibold text-lg">Send a message</h2><p class="text-sm text-slate-600"><span data-msg-to></span></p></div>
      <button type="button" class="btn btn-sm" data-msg-close>Suspend</button>
    </div>
    <div class="flex flex-wrap gap-2" data-msg-tpls role="group" aria-label="Ready messages"></div>
    <div><label class="label" for="msgText">Text</label><textarea id="msgText" rows="9" maxlength="1500" class="input"></textarea><p class="hint" data-msg-count></p></div>
    <div class="grid gap-2">
      <a class="btn w-full !py-3 !bg-green-700 !text-white !border-green-700" target="_blank" rel="noopener" data-msg-go="whatsapp" href="#">Send on WhatsApp</a>
      <a class="btn w-full !py-3 hidden" data-msg-go="phone" href="#">Send with phone SMS</a>
      <?php if ($smsReady): ?><button type="button" class="btn w-full !py-3" data-msg-sms>Send SMS</button><?php endif; ?>
    </div>
    <p class="text-sm" role="status" data-msg-status></p>
  </div>
</dialog>
<script type="application/json" id="msgTpls"><?= json_encode($msgTpls, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
