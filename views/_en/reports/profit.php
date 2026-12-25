<?php
use App\Services\OrderParser;
use App\Services\ProfitService;

$s = $summary;
$steps = [
    ['Sales', $s['sales'], 'total'],
    ['Cost price', -$s['cogs'], 'step'],
    ['Courier charge', -$s['courier'], 'step'],
    ['Return charge', -$s['returns'], 'step'],
    ['Ads', -$s['ad_spend'], 'step'],
    ['Other expenses', -$s['expenses'], 'step'],
    ['Real profit', $s['net'], 'total'],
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
  <h1 class="text-xl font-semibold text-slate-900">Profit & loss</h1>
  <form class="flex gap-2"><input type="month" name="month" class="input" value="<?= e($month) ?>"><button class="btn">View</button></form>
</div>

<div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
  <div class="stat"><div class="k">Sales (<?= te(['delivered' => 'Delivered', 'confirmed' => 'Confirmed+', 'placed' => 'Orders'][$s['basis']]) ?>)</div><div class="v"><?= money($s['sales']) ?></div><div class="text-xs text-slate-500 mt-1"><?= $s['basis'] === 'delivered' ? bn($s['delivered']) . ' delivered + ' . bn($s['partial']) . ' Partial' : bn($s['sold']) . ' orders' ?> · <a class="text-emerald-700" href="<?= e(url('accounting')) ?>">Rules</a></div></div>
  <div class="stat"><div class="k">Gross profit</div><div class="v"><?= money($s['gross']) ?></div><div class="text-xs text-slate-500 mt-1">Sales − cost price</div></div>
  <div class="stat"><div class="k">Real profit</div><div class="v <?= $s['net'] < 0 ? 'text-rose-700' : 'text-emerald-700' ?>"><?= money($s['net']) ?></div><div class="text-xs text-slate-500 mt-1">After all expenses</div></div>
  <div class="stat"><div class="k">Ad spend</div><div class="v"><?= money($s['ads_total']) ?></div><div class="text-xs text-slate-500 mt-1">ROAS <?= $s['roas'] === null ? '—' : bn($s['roas']) . 'x' ?> · Per order <?= $s['cpa'] === null ? '—' : money($s['cpa']) ?></div></div>
  <div class="stat"><div class="k">Returns</div><div class="v"><?= bn($s['returned']) ?> <span class="text-base font-normal text-slate-500">(<?= $s['return_rate'] === null ? '—' : bn($s['return_rate']) . '%' ?>)</span></div></div>
</div>

<div class="card">
  <div class="card-h"><h2>From sales to real profit</h2><span class="text-xs text-slate-500">How much is deducted at each step</span></div>
  <div class="card-b">
    <svg viewBox="0 0 <?= $W ?> <?= $H ?>" class="w-full h-auto" role="img" aria-label="Steps from sales to real profit">
      <line x1="20" x2="<?= $W - 20 ?>" y1="<?= $base ?>" y2="<?= $base ?>" stroke="#94a3b8"/>
      <?php $run = 0.0; foreach ($steps as $i => [$label, $val, $kind]):
        $x = 20 + $i * ($bw + $gap);
        if ($kind === 'total') { $y0 = 0.0; $y1 = $val; $run = $val; } else { $y0 = $run; $y1 = $run + $val; $run = $y1; }
        $hi = max($y0, $y1); $lo = min($y0, $y1);
        $yTop = $base - $hi * $scale; $h = max(1, ($hi - $lo) * $scale);
        $fill = $kind === 'total' ? ($val < 0 ? '#e11d48' : '#047857') : '#fda4af';
      ?>
        <rect x="<?= $x ?>" y="<?= $yTop ?>" width="<?= $bw ?>" height="<?= $h ?>" rx="3" fill="<?= $fill ?>"/>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $yTop - 6 ?>" text-anchor="middle" font-size="12" font-weight="600" fill="#0f172a"><?= te(($kind === 'step' && $val != 0 ? '−' : '') . money(abs($val))) ?></text>
        <text x="<?= $x + $bw / 2 ?>" y="<?= $top + $plotH + 26 ?>" text-anchor="middle" font-size="12" fill="#475569"><?= te($label) ?></text>
        <?php if ($i < count($steps) - 1): ?>
          <line x1="<?= $x + $bw ?>" x2="<?= $x + $bw + $gap ?>" y1="<?= $base - $run * $scale ?>" y2="<?= $base - $run * $scale ?>" stroke="#94a3b8" stroke-dasharray="3 3"/>
        <?php endif; ?>
      <?php endforeach; ?>
    </svg>
    <?php if ($s['expense_by_category']): ?>
      <div class="flex flex-wrap gap-x-5 gap-y-1 text-xs text-slate-600 mt-2">Expense breakdown:
        <?php foreach ($s['expense_by_category'] as $cat => $amt): ?><span><?= te(ProfitService::EXPENSE_CATEGORIES[$cat] ?? $cat) ?> <span class="num font-medium"><?= money($amt) ?></span></span><?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>Last 6 months</h2></div>
    <table class="tbl">
      <thead><tr><th>Month</th><th class="text-right">Sales</th><th class="text-right">Real profit</th><th class="text-right">Return rate</th></tr></thead>
      <tbody><?php foreach (array_reverse($trend) as $t): ?>
        <tr><td><?= te(bn_date($t['month'] . '-01')) ?></td><td class="text-right num"><?= money($t['sales']) ?></td><td class="text-right num <?= $t['net'] < 0 ? 'text-rose-700' : '' ?>"><?= money($t['net']) ?></td><td class="text-right num"><?= $t['return_rate'] === null ? '—' : bn($t['return_rate']) . '%' ?></td></tr>
      <?php endforeach; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>Returns by area</h2></div>
    <table class="tbl">
      <thead><tr><th>District</th><th class="text-right">Delivered</th><th class="text-right">Returns</th><th class="text-right">Return rate</th></tr></thead>
      <tbody><?php foreach ($districts as $d): $tot = $d['ok'] + $d['ret']; ?>
        <tr><td><?= te(OrderParser::districtBn($d['district']) ?? $d['district']) ?></td><td class="text-right num"><?= bn($d['ok']) ?></td><td class="text-right num text-rose-700"><?= bn($d['ret']) ?></td><td class="text-right num font-medium"><?= bn((int) round($d['ret'] * 100 / max(1, $tot))) ?>%</td></tr>
      <?php endforeach; ?>
      <?php if (!$districts): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">No data this month</td></tr><?php endif; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>Profit by product</h2></div>
    <table class="tbl">
      <thead><tr><th>Products</th><th class="text-right">Sales</th><th class="text-right">Qty</th><th class="text-right">Gross profit</th></tr></thead>
      <tbody><?php foreach ($products as $p): ?>
        <tr><td><?= te($p['name']) ?></td><td class="text-right num"><?= money($p['sales']) ?></td><td class="text-right num"><?= bn($p['qty']) ?></td><td class="text-right num font-medium"><?= money($p['sales'] - $p['cost']) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$products): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">No deliveries this month</td></tr><?php endif; ?></tbody>
    </table>
  </div>
  <div class="card overflow-x-auto">
    <div class="card-h"><h2>Most returned products</h2></div>
    <table class="tbl">
      <thead><tr><th>Products</th><th class="text-right">Returns</th></tr></thead>
      <tbody><?php foreach ($returnsByProduct as $p): ?><tr><td><?= te($p['name']) ?></td><td class="text-right num text-rose-700"><?= bn($p['c']) ?></td></tr><?php endforeach; ?>
      <?php if (!$returnsByProduct): ?><tr><td colspan="2" class="text-center py-6 text-slate-500">No returns</td></tr><?php endif; ?></tbody>
    </table>
  </div>
</div>
<p class="text-xs text-slate-500">How this is calculated: a parcel counts in the month it was delivered or returned. For partial deliveries, sales = money actually collected and the full cost price is counted.</p>
