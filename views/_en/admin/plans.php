<?php use App\Services\Plans; ?>
<?php include __DIR__ . '/_nav.php'; ?>
<form method="post" action="<?= e(url('admin/plans')) ?>" class="space-y-4">
  <?= csrf_field() ?>
  <div class="card card-b space-y-3">
    <label class="flex items-start gap-2"><input type="checkbox" class="mt-1" name="billing_on" value="1" <?= $on ? 'checked' : '' ?>><span><b>Billing on</b><span class="block text-sm text-slate-500">When on, prices show on the homepage and trials and plan periods start counting for sellers. Your own shops have no limits.</span></span></label>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3">
      <div><label class="label">bKash number to receive money</label><input name="bkash" class="input" inputmode="tel" value="<?= e($bkash) ?>"></div>
      <div><label class="label">Nagad number to receive money</label><input name="nagad" class="input" inputmode="tel" value="<?= e($nagad) ?>"></div>
      <div><label class="label">Free trial (days)</label><input name="trial_days" type="number" min="0" max="90" class="input num" value="<?= (int) $trial ?>"></div>
      <div><label class="label">Grace period after expiry (days)</label><input name="grace_days" type="number" min="0" max="30" class="input num" value="<?= (int) $grace ?>"><p class="hint">After this the store closes and the panel is view-only</p></div>
    </div>
    <div><label class="label">Payment instructions (optional)</label><input name="pay_note" class="input" maxlength="250" value="<?= e($note) ?>" placeholder="e.g. Use Send Money and put your shop name as the reference"></div>
  </div>
  <div class="grid lg:grid-cols-3 gap-4">
    <?php foreach ($plans as $k => $p): $n = "plan[$k]"; ?>
    <div class="card card-b space-y-3">
      <div><label class="label">Plan name</label><input name="<?= $n ?>[name]" class="input font-semibold" value="<?= e($p['name']) ?>" required maxlength="40"></div>
      <div><label class="label">Who it is for</label><input name="<?= $n ?>[tagline]" class="input" value="<?= e($p['tagline']) ?>" maxlength="120"></div>
      <div class="grid grid-cols-2 gap-3">
        <div><label class="label">Per month (৳)</label><input name="<?= $n ?>[month]" type="number" min="0" class="input num" value="<?= $p['month'] > 0 ? e((string) $p['month']) : '' ?>"></div>
        <div><label class="label">Per year (৳)</label><input name="<?= $n ?>[year]" type="number" min="0" class="input num" value="<?= $p['year'] > 0 ? e((string) $p['year']) : '' ?>"></div>
      </div>
      <p class="hint">Leave the monthly price empty to keep this plan off sale. No yearly price means monthly only.</p>
      <div class="grid grid-cols-3 gap-2">
        <?php foreach (Plans::LIMITS as $l => $label): ?><div><label class="label"><?= te($label) ?></label><input name="<?= $n ?>[<?= $l ?>]" type="number" min="0" class="input num" value="<?= $p[$l] === null ? '' : (int) $p[$l] ?>"></div><?php endforeach; ?>
      </div>
      <p class="hint">Empty = no limit, 0 = none</p>
      <div class="space-y-1.5 border-t border-slate-100 pt-3">
        <?php foreach (Plans::FEATURES as $f => $label): ?><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="<?= $n ?>[features][]" value="<?= $f ?>" <?= in_array($f, $p['features'], true) ? 'checked' : '' ?>> <?= te($label) ?></label><?php endforeach; ?>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <button class="btn btn-primary">Save</button>
</form>
