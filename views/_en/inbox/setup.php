<div class="flex flex-wrap items-center gap-3"><a href="<?= e(url('inbox')) ?>" class="btn btn-sm">← Inbox</a><h1 class="text-xl font-semibold text-slate-900">WhatsApp number</h1>
  <span class="badge <?= $connected ? 'bg-green-100 text-green-800' : 'bg-slate-100 text-slate-600' ?>"><?= $connected ? 'Connected' : 'Not connected' ?></span><?php if ($connected): ?><span class="num"><?= htmlspecialchars($number, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></div>
<div class="card card-b bg-amber-50 border-amber-200 text-amber-950 space-y-1">
  <p class="font-semibold">Use a separate number</p>
  <p class="text-sm">The number you connect here will stop working in the WhatsApp app on your phone. So do not use your current number: take a SIM that has no WhatsApp account on it. Calls and SMS keep working.</p>
</div>
<div class="grid lg:grid-cols-2 gap-4 items-start">
  <form method="post" action="<?= e(url('inbox/setup')) ?>" class="card card-b space-y-4"><?= csrf_field() ?>
    <h2 class="font-semibold">Connect a number</h2>
    <div><label class="label" for="wa-waba">WhatsApp Business Account ID</label><input id="wa-waba" name="wa_waba_id" class="input font-mono" inputmode="numeric" value="<?= e($waba) ?>" required></div>
    <div><label class="label" for="wa-token">Access token</label><input id="wa-token" name="wa_token" class="input font-mono" value="<?= e($token) ?>" placeholder="EA…" autocomplete="off" spellcheck="false"></div>
    <div><label class="label" for="wa-secret">App Secret</label><input id="wa-secret" name="wa_app_secret" class="input font-mono" value="<?= e($secret) ?>" autocomplete="off" spellcheck="false"><?php if ($sharedSecret && $secret === ''): ?><p class="hint">Leave empty if it is the same Meta app as Messenger</p><?php endif; ?></div>
    <?php if (count($numbers) > 1): ?><div><label class="label" for="wa-num">Which number</label><select id="wa-num" name="wa_phone_id" class="input"><option value="">Choose</option><?php foreach ($numbers as $n): ?><option value="<?= htmlspecialchars($n['id'], ENT_QUOTES, 'UTF-8') ?>" <?= $n['id'] === $phoneId ? 'selected' : '' ?>><?= htmlspecialchars($n['number'] . ' ' . $n['name'], ENT_QUOTES, 'UTF-8') ?></option><?php endforeach; ?></select></div><?php endif; ?>
    <div><label class="label" for="wa-pin">6-digit PIN (for a new number)</label><input id="wa-pin" name="pin" type="password" inputmode="numeric" maxlength="6" class="input font-mono max-w-40" autocomplete="off"><p class="hint">Choose one yourself and write it down, you may need it later. We do not store it.</p></div>
    <div class="flex flex-wrap gap-2"><button class="btn btn-primary">Save and connect</button><?php if ($connected): ?><button name="forget" value="1" formnovalidate class="btn btn-danger" data-confirm="Remove the WhatsApp number? New messages will stop arriving here.">Remove number</button><?php endif; ?></div>
  </form>
  <div class="card card-b space-y-4">
    <h2 class="font-semibold">What to get from Meta</h2>
    <ol class="text-sm text-slate-700 list-decimal pl-5 space-y-2">
      <li><a class="text-emerald-700 underline" href="https://developers.facebook.com/apps/" target="_blank" rel="noopener">In your Meta app</a> add WhatsApp, then add the new number under API Setup and verify it with the SMS code.</li>
      <li>On the same page, copy the <b>WhatsApp Business Account ID</b> .</li>
      <li>On the Configuration page, enter the address and verify token below, then switch on <b>messages</b> .</li>
      <li>Create a token under Business Settings → System users with the permissions <b>whatsapp_business_messaging</b> and <b>whatsapp_business_management</b>, expiry Never.</li>
    </ol>
    <div><label class="label" for="waHook">Callback URL</label><div class="flex gap-2"><input id="waHook" readonly class="input font-mono !text-xs" value="<?= e($hook) ?>"><button type="button" class="btn btn-sm" data-copy="#waHook">Copy</button></div></div>
    <div><label class="label" for="waVerify">Verify token</label><div class="flex gap-2"><input id="waVerify" readonly class="input font-mono !text-xs" value="<?= e($verify) ?>"><button type="button" class="btn btn-sm" data-copy="#waVerify">Copy</button></div></div>
    <p class="hint">You pay Meta directly. Incoming messages are free. The first 1,000 replies each month are free, then each one is charged.</p>
  </div>
</div>
