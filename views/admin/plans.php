<?php use App\Services\Plans; ?>
<?php include __DIR__ . '/_nav.php'; ?>
<form method="post" action="<?= e(url('admin/plans')) ?>" class="space-y-4">
  <?= csrf_field() ?>
  <div class="card card-b space-y-3">
    <label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="billing_on" value="1" <?= $on ? 'checked' : '' ?>><span><b>বিলিং চালু</b><span class="block text-sm text-slate-500">চালু করলে হোমপেজে দাম দেখাবে, নতুন সেলারের ট্রায়াল আর মেয়াদ গোনা শুরু হবে। আপনার নিজের দোকানগুলোর ওপর কোনো সীমা নেই।</span></span></label>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
      <div><label class="label">টাকা নেওয়ার bKash নম্বর</label><input name="bkash" class="input" inputmode="tel" value="<?= e($bkash) ?>"></div>
      <div><label class="label">টাকা নেওয়ার Nagad নম্বর</label><input name="nagad" class="input" inputmode="tel" value="<?= e($nagad) ?>"></div>
      <div><label class="label">ফ্রি ট্রায়াল (দিন)</label><input name="trial_days" type="number" min="0" max="90" class="input num" value="<?= (int) $trial ?>"></div>
      <div><label class="label">মেয়াদ শেষে ছাড় (দিন)</label><input name="grace_days" type="number" min="0" max="30" class="input num" value="<?= (int) $grace ?>"><p class="hint">এর পরে স্টোর বন্ধ, প্যানেল শুধু দেখা যাবে</p></div>
    </div>
    <div><label class="label">টাকা পাঠানোর নির্দেশনা (ঐচ্ছিক)</label><input name="pay_note" class="input" maxlength="250" value="<?= e($note) ?>" placeholder="যেমন: Send Money করুন, রেফারেন্সে দোকানের নাম লিখুন"></div>
  </div>
  <div class="grid lg:grid-cols-3 gap-4">
    <?php foreach ($plans as $k => $p): $n = "plan[$k]"; ?>
    <div class="card card-b space-y-3">
      <div><label class="label">প্ল্যানের নাম</label><input name="<?= $n ?>[name]" class="input font-semibold" value="<?= e($p['name']) ?>" required maxlength="40"></div>
      <div><label class="label">কার জন্য</label><input name="<?= $n ?>[tagline]" class="input" value="<?= e($p['tagline']) ?>" maxlength="120"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label">মাসে (৳)</label><input name="<?= $n ?>[month]" type="number" min="0" class="input num" value="<?= $p['month'] > 0 ? e((string) $p['month']) : '' ?>"></div>
        <div><label class="label">বছরে (৳)</label><input name="<?= $n ?>[year]" type="number" min="0" class="input num" value="<?= $p['year'] > 0 ? e((string) $p['year']) : '' ?>"></div>
      </div>
      <p class="hint">মাসিক দাম ফাঁকা রাখলে প্ল্যানটা বিক্রি হবে না। বছরের দাম ফাঁকা হলে শুধু মাসিক।</p>
      <div class="grid grid-cols-3 gap-2">
        <?php foreach (Plans::LIMITS as $l => $label): ?><div><label class="label"><?= e($label) ?></label><input name="<?= $n ?>[<?= $l ?>]" type="number" min="0" class="input num" value="<?= $p[$l] === null ? '' : (int) $p[$l] ?>"></div><?php endforeach; ?>
      </div>
      <p class="hint">ফাঁকা = সীমা নেই, ০ = একটাও না</p>
      <div class="space-y-1.5 border-t border-slate-100 pt-3">
        <?php foreach (Plans::FEATURES as $f => $label): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="<?= $n ?>[features][]" value="<?= $f ?>" <?= in_array($f, $p['features'], true) ? 'checked' : '' ?>> <?= e($label) ?></label><?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary">সেভ</button>
</form>
