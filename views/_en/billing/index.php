<?php
use App\Services\Plans;
$badge = ['trial' => ['On trial', 'bg-sky-100 text-sky-800'], 'active' => ['On', 'bg-green-100 text-green-800'], 'grace' => ['Expired, please renew', 'bg-amber-100 text-amber-900'], 'expired' => ['Expired', 'bg-rose-100 text-rose-800'], 'free' => ['On', 'bg-green-100 text-green-800']];
[$bl, $bc] = $badge[$st['status']];
$pst = ['pending' => ['Being checked', 'bg-amber-100 text-amber-800'], 'approved' => ['Received', 'bg-green-100 text-green-800'], 'rejected' => ['No match', 'bg-rose-100 text-rose-800']];
?>
<h1 class="text-xl font-semibold text-slate-900">Plan & billing</h1>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card card-b space-y-2">
    <div class="flex items-center justify-between gap-2"><div class="text-lg font-semibold text-slate-900"><?= $st['plan'] ? te($st['name']) : te($st['name']) ?></div><span class="badge <?= $bc ?>"><?= te($bl) ?></span></div>
    <?php if ($st['expires']): ?>
      <p class="text-sm text-slate-600"><?= $st['days'] > 0 ? 'Valid until' : 'Expired on' ?>: <b><?= bn_date($st['expires']) ?></b><?php if ($st['days'] > 0): ?> <span class="text-slate-500">(<?= bn($st['days']) ?> days left)</span><?php endif; ?></p>
    <?php elseif (!$on): ?>
      <p class="text-sm text-slate-600">No charges right now, every feature is open.</p>
    <?php endif; ?>
    <?php if ($st['status'] === 'grace'): ?><p class="text-sm text-amber-900">Everything keeps working for a few more days. If you do not renew by then, the online store closes and the panel becomes view-only.</p><?php endif; ?>
    <?php if ($st['status'] === 'expired'): ?><p class="text-sm text-rose-800">All your data is safe and viewable. The store and panel reopen as soon as your payment is checked.</p><?php endif; ?>
  </div>
  <div class="card lg:col-span-2">
    <div class="card-h"><h2>Usage</h2></div>
    <div class="card-b grid sm:grid-cols-3 gap-5">
      <?php foreach (Plans::LIMITS as $k => $label): $max = $st['limits'][$k]; $pc = $max === null ? 0 : ($max === 0 ? 100 : min(100, (int) round($usage[$k] * 100 / $max))); ?>
      <div><div class="text-sm text-slate-500"><?= te($label) ?></div>
        <div class="text-lg font-semibold num"><?= bn($usage[$k]) ?> <span class="text-sm font-normal text-slate-500"><?= $max === null ? 'no limit' : '/ ' . bn($max) ?></span></div>
        <?php if ($max !== null): ?><div class="h-1.5 rounded-full bg-slate-100 mt-1.5 overflow-hidden"><div class="h-full <?= $pc >= 90 ? 'bg-amber-500' : 'bg-emerald-600' ?>" style="width:<?= $pc ?>%"></div></div><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if ($on && $plans && $payTo && $st['status'] !== 'free'): ?>
<form method="post" action="<?= e(url('billing/pay')) ?>" class="card">
  <?= csrf_field() ?>
  <div class="card-h"><h2>Choose or renew a plan</h2></div>
  <div class="card-b space-y-5">
    <div class="grid md:grid-cols-3 gap-3">
      <?php $first = true; foreach ($plans as $k => $p): $sel = isset($plans[$current]) ? $current === $k : $first; $first = false; ?>
      <div class="rounded-xl border <?= $current === $k ? 'border-emerald-600' : 'border-slate-200' ?> p-4 space-y-3">
        <div><div class="font-semibold text-slate-900"><?= te($p['name']) ?></div><div class="text-xs text-slate-500"><?= te($p['tagline']) ?></div></div>
        <div class="space-y-1.5">
          <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="radio" name="choice" value="<?= $k ?>:1" required <?= $sel ? 'checked' : '' ?>> <span>1 month</span> <b class="ml-auto num"><?= money($p['month']) ?></b></label>
          <?php if ($p['year'] > 0): ?><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="radio" name="choice" value="<?= $k ?>:12"> <span>1 year</span> <b class="ml-auto num"><?= money($p['year']) ?></b></label><?php endif; ?>
        </div>
        <ul class="text-sm text-slate-600 space-y-1 border-t border-slate-100 pt-3">
          <?php foreach (Plans::LIMITS as $l => $label): ?><li><?= $p[$l] === null ? 'Unlimited' : bn($p[$l]) . '' ?> <?= te($label) ?></li><?php endforeach; ?>
          <?php foreach (Plans::FEATURES as $f => $label): $has = in_array($f, $p['features'], true); ?><li class="<?= $has ? '' : 'text-slate-400 line-through' ?>"><?= te($label) ?></li><?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="grid md:grid-cols-2 gap-5">
      <div class="space-y-2">
        <div class="label">1. Send the money to this number</div>
        <?php $i = 0; foreach ($payTo as $m => $num): ?>
        <label class="flex items-center gap-2 border border-slate-200 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="method" value="<?= $m ?>" required <?= $i++ ? '' : 'checked' ?>> <b><?= $m === 'bkash' ? 'bKash' : 'Nagad' ?></b> <span class="ml-auto font-mono select-all"><?= te($num) ?></span></label>
        <?php endforeach; ?>
        <?php if ($payNote !== ''): ?><p class="hint"><?= te($payNote) ?></p><?php endif; ?>
      </div>
      <div class="space-y-3">
        <div><label class="label" for="trx">2. Enter the Transaction ID (TrxID)</label><input id="trx" name="trx" class="input font-mono uppercase" required autocomplete="off" placeholder="9BG7H2K4LM"></div>
        <div><label class="label" for="snd">Number you sent it from</label><input id="snd" name="sender" class="input" inputmode="tel" placeholder="01XXXXXXXXX"></div>
        <button class="btn btn-primary">Submit payment details</button>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>

<?php if ($payments): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>Past payments</h2></div>
  <table class="tbl"><thead><tr><th>Date</th><th>Plan</th><th class="text-right">Amount</th><th>TrxID</th><th>Status</th><th>Valid until</th></tr></thead><tbody>
  <?php $all = Plans::all(); foreach ($payments as $p): [$pl, $pc] = $pst[$p['status']]; ?>
    <tr><td><?= bn_date($p['created_at']) ?></td><td><?= te($all[$p['plan']]['name'] ?? $p['plan']) ?>, <?= bn($p['months']) ?> Month</td><td class="text-right num"><?= money($p['amount']) ?></td><td class="font-mono text-xs"><?= te($p['trx']) ?></td>
      <td><span class="badge <?= $pc ?>"><?= te($pl) ?></span><?php if ($p['note']): ?><div class="text-xs text-slate-500 mt-1"><?= te($p['note']) ?></div><?php endif; ?></td><td><?= $p['expires_at'] ? bn_date($p['expires_at']) : '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
