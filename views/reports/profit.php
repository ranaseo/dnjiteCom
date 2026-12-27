<?php
use App\Services\OrderParser;
use App\Services\ProfitService;

$s = $summary;
$steps = [
    ['বিক্রি', $s['sales'], 'total'],
    ['ক্রয়মূল্য', -$s['cogs'], 'step'],
    ['কুরিয়ার চার্জ', -$s['courier'], 'step'],
    ['রিটার্ন চার্জ', -$s['returns'], 'step'],
    ['বিজ্ঞাপন', -$s['ad_spend'], 'step'],
    ['অন্যান্য খরচ', -$s['expenses'], 'step'],
    ['আসল লাভ', $s['net'], 'total'],
];
$levels = [0.0];
$acc = 0.0;
foreach ($steps as [$_l, $_v, $_k]) { $acc = $_k === 'total' ? $_v : $acc + $_v; $levels[] = $acc; }
$peak = max(1.0, ...$levels);
$lowest = min(0.0, ...$levels);
$W = 760; $top = 24; $plotH = 200; $scale = $plotH / ($peak - $lowest); $base = $top + $peak * $scale; $H = (int) ceil($top + $plotH + 34);
$bw = 84; $gap = ($W - 40 - count($steps) * $bw) / (count($steps) - 1);
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">লাভ-ক্ষতি</h1>
  <form class="flex gap-2"><input type="month" name="month" class="input" value="<?= e($month) ?>"><button class="btn">দেখুন</button></form>
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
  <div class="stat"><div class="k">বিক্রি (<?= e(['delivered' => 'ডেলিভারড', 'confirmed' => 'কনফার্ম+', 'placed' => 'অর্ডার'][$s['basis']]) ?>)</div><div class="v"><?= money($s['sales']) ?></div><div class="text-xs text-slate-500 mt-1"><?= $s['basis'] === 'delivered' ? bn($s['delivered']) . ' ডেলিভারড + ' . bn($s['partial']) . ' আংশিক' : bn($s['sold']) . 'টা অর্ডার' ?> · <a class="text-emerald-700" href="<?= e(url('accounting')) ?>">নিয়ম</a></div></div>
  <div class="stat"><div class="k">গ্রস লাভ</div><div class="v"><?= money($s['gross']) ?></div><div class="text-xs text-slate-500 mt-1">বিক্রি − ক্রয়মূল্য</div></div>
  <div class="stat"><div class="k">আসল লাভ</div><div class="v <?= $s['net'] < 0 ? 'text-rose-700' : 'text-emerald-700' ?>"><?= money($s['net']) ?></div><div class="text-xs text-slate-500 mt-1">সব খরচ বাদে</div></div>
  <div class="stat"><div class="k">বিজ্ঞাপন খরচ</div><div class="v"><?= money($s['ads_total']) ?></div><div class="text-xs text-slate-500 mt-1">ROAS <?= $s['roas'] === null ? '—' : bn($s['roas']) . 'x' ?> · প্রতি অর্ডারে <?= $s['cpa'] === null ? '—' : money($s['cpa']) ?></div></div>
  <div class="stat"><div class="k">রিটার্ন</div><div class="v"><?= bn($s['returned']) ?>টা <span class="text-base font-normal text-slate-500">(<?= $s['return_rate'] === null ? '—' : bn($s['return_rate']) . '%' ?>)</span></div></div>
</div>

<div class="card">
  <div class="card-h flex-wrap gap-2"><h2>প্রতিদিনের অ্যাড খরচ আর বিক্রি</h2>
    <?php if ($fb['on']): ?><form method="post" action="<?= e(url('accounting/facebook/sync')) ?>" class="flex items-center gap-2"><?= csrf_field() ?><span class="text-xs text-slate-500">ফেসবুক থেকে শেষ এসেছে: <?= bn_date((string) $fb['at'], true) ?></span><button class="btn btn-sm">এখনই আনুন</button></form>
    <?php else: ?><a class="btn btn-sm btn-primary" href="<?= e(url('accounting', ['tab' => 'facebook'])) ?>">ফেসবুক অ্যাড অ্যাকাউন্ট যুক্ত করুন</a><?php endif; ?></div>
  <?php if ($fb['error']): ?><p class="mx-4 mt-3 text-sm text-rose-800 bg-rose-50 border border-rose-200 rounded-lg px-3 py-2"><?= e((string) $fb['error']) ?> <a class="underline" href="<?= e(url('accounting', ['tab' => 'facebook'])) ?>">ঠিক করুন</a></p><?php endif; ?>
  <div class="overflow-x-auto max-h-[32rem] overflow-y-auto"><table class="tbl">
    <thead class="sticky top-0 bg-white"><tr><th>তারিখ</th><th class="text-right">অ্যাড খরচ</th><th class="text-right">অর্ডার</th><th class="text-right">বিক্রি</th><th class="text-right">প্রতি অর্ডারে অ্যাড</th><th class="text-right">ROAS</th><th class="text-right">অ্যাড বাদে থাকে</th></tr></thead>
    <?php $line = function (array $r, string $name, string $cls = '') { ?>
    <tr class="<?= $cls ?>"><td class="whitespace-nowrap"><?= $name ?></td>
      <td class="text-right num whitespace-nowrap"><?php if ($r['ads'] > 0): ?><?php if ($r['usd'] > 0): ?>$<?= bn(number_format($r['usd'], 2)) ?><div class="text-xs text-slate-500 font-normal"><?= money(round($r['ads'])) ?></div><?php else: ?><?= money(round($r['ads'])) ?><?php endif; ?><?php else: ?>—<?php endif; ?></td>
      <td class="text-right num"><?= $r['orders'] ? bn($r['orders']) : '—' ?></td><td class="text-right num"><?= $r['value'] > 0 ? money(round($r['value'])) : '—' ?></td>
      <td class="text-right num"><?= $r['cpa'] === null ? '—' : money(round($r['cpa'])) ?></td><td class="text-right num"><?= $r['roas'] === null ? '—' : bn($r['roas']) . 'x' ?></td>
      <td class="text-right num font-medium <?= $r['left'] < 0 ? 'text-rose-700' : '' ?>"><?= $r['orders'] || $r['ads'] > 0 ? money(round($r['left'])) : '—' ?></td></tr>
    <?php }; ?>
    <tbody>
      <?php $line($daily['total'], 'মোট', 'font-semibold bg-emerald-50'); ?>
      <?php foreach ($daily['rows'] as $r) { $line($r, e(bn_date($r['date'])) . ($r['date'] === today() ? ' <span class="badge bg-slate-100 text-slate-700">আজ</span>' : '')); } ?>
    </tbody>
  </table></div>
  <p class="px-4 py-3 text-xs text-slate-600">বিক্রি এখানে ধরা হয়েছে যেদিন অর্ডার এসেছে সেদিনের হিসাবে, বাতিল বাদে, সব উৎস মিলিয়ে। অ্যাড বাদে থাকে = পণ্যের দাম − কেনা দাম − অ্যাড খরচ। কুরিয়ার, রিটার্ন আর অন্য খরচ এতে বাদ যায়নি।<?php if ($daily['no_cost']): ?> <b class="text-amber-800">কিছু পণ্যের কেনা দাম বসানো নেই, তাই শেষ ঘরের অঙ্ক বেশি দেখাচ্ছে।</b><?php endif; ?></p>
</div>

<div class="card">
  <div class="card-h"><h2>বিক্রি থেকে আসল লাভ</h2><span class="text-xs text-slate-500">প্রতিটা ধাপে কত টাকা কমলো</span></div>
  <div class="card-b">
    <svg viewBox="0 0 <?= $W ?> <?= $H ?>" class="w-full h-auto" role="img" aria-label="বিক্রি থেকে আসল লাভের ধাপ">
      <line x1="20" x2="<?= $W - 20 ?>" y1="<?= $base ?>" y2="<?= $base ?>" stroke="#94a3b8"/>
      <?php $run = 0.0; foreach ($steps as $i => [$label, $val, $kind]):
        $x = 20 + $i * ($bw + $gap);
        if ($kind === 'total') { $y0 = 0.0; $y1 = $val; $run = $val; } else { $y0 = $run; $y1 = $run + $val; $run = $y1; }
        $hi = max($y0, $y1); $lo = min($y0, $y1);
        $yTop = $base - $hi * $scale; $h = max(1, ($hi - $lo) * $scale);
        $fill = $kind === 'total' ? ($val < 0 ? '#e11d48' : '#047857') : '#fda4af';
      ?>
        <rect x="<?= $x ?>" y="<?= $yTop ?>" width="<?= $bw ?>" height="<?= $h ?>" rx="3" fill="<?= $fill ?>"/>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $yTop - 6 ?>" text-anchor="middle" font-size="12" font-weight="600" fill="#0f172a"><?= e(($kind === 'step' && $val != 0 ? '−' : '') . money(abs($val))) ?></text>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $top + $plotH + 26 ?>" text-anchor="middle" font-size="12" fill="#475569"><?= e($label) ?></text>
        <?php if ($i < count($steps) - 1): ?>
          <line x1="<?= $x + $bw ?>" x2="<?= $x + $bw + $gap ?>" y1="<?= $base - $run * $scale ?>" y2="<?= $base - $run * $scale ?>" stroke="#94a3b8" stroke-dasharray="3 3"/>
        <?php endif; ?>
      <?php endforeach; ?>
    </svg>
    <?php if ($s['expense_by_category']): ?>
      <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600 mt-2">খরচের ভাগ:
        <?php foreach ($s['expense_by_category'] as $cat => $amt): ?><span><?= e(ProfitService::EXPENSE_CATEGORIES[$cat] ?? $cat) ?> <span class="num font-medium"><?= money($amt) ?></span></span><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>গত ৬ মাস</h2></div>
    <table class="tbl">
      <thead><tr><th>মাস</th><th class="text-right">বিক্রি</th><th class="text-right">আসল লাভ</th><th class="text-right">রিটার্ন হার</th></tr></thead>
      <tbody><?php foreach (array_reverse($trend) as $t): ?>
        <tr><td><?= e(bn_date($t['month'] . '-01')) ?></td><td class="text-right num"><?= money($t['sales']) ?></td><td class="text-right num <?= $t['net'] < 0 ? 'text-rose-700' : '' ?>"><?= money($t['net']) ?></td><td class="text-right num"><?= $t['return_rate'] === null ? '—' : bn($t['return_rate']) . '%' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>এলাকাভিত্তিক রিটার্ন</h2></div>
    <table class="tbl">
      <thead><tr><th>জেলা</th><th class="text-right">ডেলিভারড</th><th class="text-right">রিটার্ন</th><th class="text-right">রিটার্ন হার</th></tr></thead>
      <tbody><?php foreach ($districts as $d): $tot = $d['ok'] + $d['ret']; ?>
        <tr><td><?= e(OrderParser::districtBn($d['district']) ?? $d['district']) ?></td><td class="text-right num"><?= bn($d['ok']) ?></td><td class="text-right num text-rose-700"><?= bn($d['ret']) ?></td><td class="text-right num font-medium"><?= bn((int) round($d['ret'] * 100 / max(1, $tot))) ?>%</td></tr>
      <?php endforeach; ?>
      <?php if (!$districts): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">এই মাসে ডেটা নেই</td></tr><?php endif; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>পণ্যভিত্তিক লাভ</h2></div>
    <table class="tbl">
      <thead><tr><th>পণ্য</th><th class="text-right">বিক্রি</th><th class="text-right">পরিমাণ</th><th class="text-right">গ্রস লাভ</th></tr></thead>
      <tbody><?php foreach ($products as $p): ?>
        <tr><td><?= e($p['name']) ?></td><td class="text-right num"><?= money($p['sales']) ?></td><td class="text-right num"><?= bn($p['qty']) ?></td><td class="text-right num font-medium"><?= money($p['sales'] - $p['cost']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">এই মাসে ডেলিভারি নেই</td></tr><?php endif; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>যে পণ্য সবচেয়ে বেশি ফেরত আসে</h2></div>
    <table class="tbl">
      <thead><tr><th>পণ্য</th><th class="text-right">রিটার্ন</th></tr></thead>
      <tbody><?php foreach ($returnsByProduct as $p): ?><tr><td><?= e($p['name']) ?></td><td class="text-right num text-rose-700"><?= bn($p['c']) ?></td></tr><?php endforeach; ?>
      <?php if (!$returnsByProduct): ?><tr><td colspan="2" class="text-center py-6 text-slate-500">কোনো রিটার্ন নেই</td></tr><?php endif; ?></tbody>
    </table>
  </div>
</div>
<p class="text-xs text-slate-500">হিসাবের নিয়ম: পার্সেল যেদিন ডেলিভারড বা রিটার্ন হয়েছে সেই মাসে ধরা হয়। আংশিক ডেলিভারিতে বিক্রি = আসলে আদায় হওয়া টাকা, ক্রয়মূল্য পুরোটা ধরা হয়।</p>
