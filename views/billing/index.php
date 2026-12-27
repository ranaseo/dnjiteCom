<?php
use App\Services\Plans;
$badge = ['trial' => ['ট্রায়াল চলছে', 'bg-sky-100 text-sky-800'], 'active' => ['চালু', 'bg-green-100 text-green-800'], 'grace' => ['মেয়াদ শেষ, নবায়ন করুন', 'bg-amber-100 text-amber-900'], 'expired' => ['মেয়াদ শেষ', 'bg-rose-100 text-rose-800'], 'free' => ['চালু', 'bg-green-100 text-green-800']];
[$bl, $bc] = $badge[$st['status']];
$pst = ['pending' => ['যাচাই হচ্ছে', 'bg-amber-100 text-amber-800'], 'approved' => ['পাওয়া গেছে', 'bg-green-100 text-green-800'], 'rejected' => ['মেলেনি', 'bg-rose-100 text-rose-800']];
?>
<h1 class="text-xl font-semibold text-slate-900">প্ল্যান ও বিল</h1>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card card-b space-y-2">
    <div class="flex items-center justify-between gap-2"><div class="text-lg font-semibold text-slate-900"><?= $st['plan'] ? e($st['name']) : e($st['name']) ?></div><span class="badge <?= $bc ?>"><?= e($bl) ?></span></div>
    <?php if ($st['expires']): ?>
      <p class="text-sm text-slate-600"><?= $st['days'] > 0 ? 'মেয়াদ আছে' : 'মেয়াদ শেষ হয়েছে' ?>: <b><?= bn_date($st['expires']) ?></b><?php if ($st['days'] > 0): ?> <span class="text-slate-500">(<?= bn($st['days']) ?> দিন বাকি)</span><?php endif; ?></p>
    <?php elseif (!$on): ?>
      <p class="text-sm text-slate-600">এখন কোনো চার্জ নেই, সব ফিচার খোলা।</p>
    <?php endif; ?>
    <?php if ($st['status'] === 'grace'): ?><p class="text-sm text-amber-900">আর কয়েক দিন সব আগের মতো চলবে। তার আগে নবায়ন না করলে অনলাইন স্টোর বন্ধ হবে আর প্যানেলে নতুন কাজ করা যাবে না।</p><?php endif; ?>
    <?php if ($st['status'] === 'expired'): ?><p class="text-sm text-rose-800">সব তথ্য নিরাপদ আছে এবং দেখা যায়। পেমেন্ট যাচাই হলেই স্টোর আর প্যানেল আবার চালু হবে।</p><?php endif; ?>
  </div>
  <div class="card lg:col-span-2">
    <div class="card-h"><h2>কতটা ব্যবহার হয়েছে</h2></div>
    <div class="card-b grid sm:grid-cols-3 gap-5">
      <?php foreach (Plans::LIMITS as $k => $label): $max = $st['limits'][$k]; $pc = $max === null ? 0 : ($max === 0 ? 100 : min(100, (int) round($usage[$k] * 100 / $max))); ?>
      <div><div class="text-sm text-slate-500"><?= e($label) ?></div>
        <div class="text-lg font-semibold num"><?= bn($usage[$k]) ?> <span class="text-sm font-normal text-slate-500"><?= $max === null ? 'সীমা নেই' : '/ ' . bn($max) ?></span></div>
        <?php if ($max !== null): ?><div class="h-1.5 rounded-full bg-slate-100 mt-1.5 overflow-hidden"><div class="h-full <?= $pc >= 90 ? 'bg-amber-500' : 'bg-emerald-600' ?>" style="width:<?= $pc ?>%"></div></div><?php endif; ?></div>
      <?php endforeach; ?>
    </div>
  </div>
</div>

<?php if ($on && $plans && $payTo && $st['status'] !== 'free'): ?>
<form method="post" action="<?= e(url('billing/pay')) ?>" class="card">
  <?= csrf_field() ?>
  <div class="card-h"><h2>প্ল্যান নিন বা নবায়ন করুন</h2></div>
  <div class="card-b space-y-5">
    <div class="grid md:grid-cols-3 gap-3">
      <?php $first = true; foreach ($plans as $k => $p): $sel = isset($plans[$current]) ? $current === $k : $first; $first = false; ?>
      <div class="rounded-xl border <?= $current === $k ? 'border-emerald-600' : 'border-slate-200' ?> p-4 space-y-3">
        <div><div class="font-semibold text-slate-900"><?= e($p['name']) ?></div><div class="text-xs text-slate-500"><?= e($p['tagline']) ?></div></div>
        <div class="space-y-1.5">
          <label class="flex items-center gap-2 text-sm cursor-pointer"><input type="radio" name="choice" value="<?= $k ?>:1" required <?= $sel ? 'checked' : '' ?>> <span>১ মাস</span> <b class="ml-auto num"><?= money($p['month']) ?></b></label>
          <?php if ($p['year'] > 0): ?><label class="flex items-center gap-2 text-sm cursor-pointer"><input type="radio" name="choice" value="<?= $k ?>:12"> <span>১ বছর</span> <b class="ml-auto num"><?= money($p['year']) ?></b></label><?php endif; ?>
        </div>
        <ul class="text-sm text-slate-600 space-y-1 border-t border-slate-100 pt-3">
          <?php foreach (Plans::LIMITS as $l => $label): ?><li><?= $p[$l] === null ? 'যত খুশি' : bn($p[$l]) . 'টা' ?> <?= e($label) ?></li><?php endforeach; ?>
          <?php foreach (Plans::FEATURES as $f => $label): $has = in_array($f, $p['features'], true); ?><li class="<?= $has ? '' : 'text-slate-400 line-through' ?>"><?= e($label) ?></li><?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <div class="grid md:grid-cols-2 gap-5">
      <div class="space-y-2">
        <div class="label">১. এই নম্বরে টাকা পাঠান</div>
        <?php $i = 0; foreach ($payTo as $m => $num): ?>
        <label class="flex items-center gap-2 border border-slate-200 rounded-lg px-3 py-2.5 cursor-pointer"><input type="radio" name="method" value="<?= $m ?>" required <?= $i++ ? '' : 'checked' ?>> <b><?= $m === 'bkash' ? 'bKash' : 'Nagad' ?></b> <span class="ml-auto font-mono select-all"><?= e($num) ?></span></label>
        <?php endforeach; ?>
        <?php if ($payNote !== ''): ?><p class="hint"><?= e($payNote) ?></p><?php endif; ?>
      </div>
      <div class="space-y-3">
        <div><label class="label" for="trx">২. Transaction ID (TrxID) লিখুন</label><input id="trx" name="trx" class="input font-mono uppercase" required autocomplete="off" placeholder="9BG7H2K4LM"></div>
        <div><label class="label" for="snd">যে নম্বর থেকে পাঠিয়েছেন</label><input id="snd" name="sender" class="input" inputmode="tel" placeholder="01XXXXXXXXX"></div>
        <button class="btn btn-primary">পেমেন্টের তথ্য জমা দিন</button>
      </div>
    </div>
  </div>
</form>
<?php endif; ?>

<?php if ($payments): ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>আগের পেমেন্ট</h2></div>
  <table class="tbl"><thead><tr><th>তারিখ</th><th>প্ল্যান</th><th class="text-right">টাকা</th><th>TrxID</th><th>অবস্থা</th><th>মেয়াদ</th></tr></thead><tbody>
  <?php $all = Plans::all(); foreach ($payments as $p): [$pl, $pc] = $pst[$p['status']]; ?>
    <tr><td><?= bn_date($p['created_at']) ?></td><td><?= e($all[$p['plan']]['name'] ?? $p['plan']) ?>, <?= bn($p['months']) ?> মাস</td><td class="text-right num"><?= money($p['amount']) ?></td><td class="font-mono text-xs"><?= e($p['trx']) ?></td>
      <td><span class="badge <?= $pc ?>"><?= e($pl) ?></span><?php if ($p['note']): ?><div class="text-xs text-slate-500 mt-1"><?= e($p['note']) ?></div><?php endif; ?></td><td><?= $p['expires_at'] ? bn_date($p['expires_at']) : '—' ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>
