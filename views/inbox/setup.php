<div class="flex flex-wrap items-center gap-3"><a href="<?= e(url('inbox')) ?>" class="btn btn-sm">← ইনবক্স</a><h1 class="text-xl font-semibold text-slate-900">WhatsApp নম্বর</h1>
  <span class="badge <?= $connected ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $connected ? 'যুক্ত' : 'যুক্ত হয়নি' ?></span><?php if ($connected): ?><span class="num"><?= htmlspecialchars($number, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div>
<div class="card card-b bg-amber-50 border-amber-200 text-amber-950 space-y-1">
  <p class="font-semibold">আলাদা একটা নম্বর নিন</p>
  <p class="text-sm">যে নম্বর এখানে যুক্ত করবেন, সেটা আর ফোনের WhatsApp অ্যাপে চলবে না। তাই চলতি নম্বর নয়, এমন একটা সিম নিন যেটায় এখন WhatsApp খোলা নেই। কল আর SMS আগের মতোই চলবে।</p>
</div>
<div class="grid lg:grid-cols-2 gap-4 items-start">
  <form method="post" action="<?= e(url('inbox/setup')) ?>" class="card card-b space-y-4"><?= csrf_field() ?>
    <h2 class="font-semibold">নম্বর যুক্ত করুন</h2>
    <div><label class="label" for="wa-waba">WhatsApp Business Account ID</label><input id="wa-waba" name="wa_waba_id" class="input font-mono" inputmode="numeric" value="<?= e($waba) ?>" required></div>
    <div><label class="label" for="wa-token">Access token</label><input id="wa-token" name="wa_token" class="input font-mono" value="<?= e($token) ?>" placeholder="EA…" autocomplete="off" spellcheck="false"></div>
    <div><label class="label" for="wa-secret">App Secret</label><input id="wa-secret" name="wa_app_secret" class="input font-mono" value="<?= e($secret) ?>" autocomplete="off" spellcheck="false"><?php if ($sharedSecret && $secret === ''): ?><p class="hint">Messenger-এর একই Meta অ্যাপ হলে ফাঁকা রাখুন</p><?php endif; ?></div>
    <?php if (count($numbers) > 1): ?><div><label class="label" for="wa-num">কোন নম্বর</label><select id="wa-num" name="wa_phone_id" class="input"><option value="">বাছাই করুন</option><?php foreach ($numbers as $n): ?><option value="<?= htmlspecialchars($n['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $n['id'] === $phoneId ? 'selected' : '' ?>><?= htmlspecialchars($n['number'] . ' ' . $n['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div><label class="label" for="wa-pin">৬ সংখ্যার PIN (নতুন নম্বর হলে)</label><input id="wa-pin" name="pin" type="password" inputmode="numeric" maxlength="6" class="input font-mono max-w-40" autocomplete="off"><p class="hint">নিজে একটা ঠিক করে লিখে রাখুন, পরে লাগতে পারে। আমরা এটা জমা রাখি না।</p></div>
    <div class="flex flex-wrap gap-2"><button class="btn btn-primary">সেভ ও যুক্ত করুন</button><?php if ($connected): ?><button name="forget" value="1" formnovalidate class="btn btn-danger" data-confirm="WhatsApp নম্বর সরাবেন? নতুন মেসেজ আর এখানে আসবে না।">নম্বর সরান</button><?php endif; ?></div>
  </form>
  <div class="card card-b space-y-4">
    <h2 class="font-semibold">Meta থেকে যা আনতে হবে</h2>
    <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-2">
      <li><a class="text-emerald-700 underline" href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">Meta অ্যাপে</a> WhatsApp যোগ করুন, তারপর API Setup থেকে নতুন নম্বরটা যোগ করে SMS কোড দিয়ে যাচাই করুন।</li>
      <li>ওই পাতা থেকেই <b>WhatsApp Business Account ID</b> কপি করুন।</li>
      <li>Configuration পাতায় নিচের ঠিকানা আর Verify token বসান, তারপর <b>messages</b> চালু করুন।</li>
      <li>Business Settings → System users থেকে টোকেন বানান। অনুমতি দেবেন <b>whatsapp_business_messaging</b> আর <b>whatsapp_business_management</b>, মেয়াদ Never।</li>
    </ol>
    <div><label class="label" for="waHook">Callback URL</label><div class="flex gap-2"><input id="waHook" readonly class="input font-mono !text-xs" value="<?= e($hook) ?>"><button type="button" class="btn btn-sm" data-copy="#waHook">কপি</button></div></div>
    <div><label class="label" for="waVerify">Verify token</label><div class="flex gap-2"><input id="waVerify" readonly class="input font-mono !text-xs" value="<?= e($verify) ?>"><button type="button" class="btn btn-sm" data-copy="#waVerify">কপি</button></div></div>
    <p class="hint">খরচ Meta-কে সরাসরি দেবেন। গ্রাহকের মেসেজ আসা ফ্রি। উত্তর প্রতি মাসে প্রথম ১,০০০টা ফ্রি, তার পরে প্রতি মেসেজে টাকা লাগে।</p>
  </div>
</div>
