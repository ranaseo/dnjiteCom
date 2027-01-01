<?php
$c = fn($s) => $counts[$s] ?? 0;
$moving = $c('booked') + $c('in_transit');
$max = max(1, max(array_column($daily, 'orders')));
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900">Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= te(explode(' ', auth()['name'])[0]) ?></h1>
    <p class="text-sm text-slate-500"><?= bn_date(today()) ?> — today at a glance</p>
  </div>
  <?php if (can('orders.edit')): ?><a href="<?= e(url('orders/create')) ?>" class="btn btn-primary">+ New order</a><?php endif; ?>
</div>

<?php if (can('orders.view')): ?>
<div class="card card-b flex flex-wrap items-center gap-3" data-push-card hidden>
  <div class="min-w-0 flex-1 basis-56"><p class="font-semibold text-slate-900">Get new orders on your phone</p><p class="text-sm text-slate-600">Notifications arrive even when the app is closed.</p></div>
  <div class="flex gap-2 w-full sm:w-auto"><button type="button" class="btn btn-primary flex-1 sm:flex-none" data-push>Turn on</button><button type="button" class="btn" data-push-later>Later</button></div>
</div>
<?php endif; ?>
<?= App\Core\View::partial('dashboard/_todo', compact('todo', 'msgTpls', 'smsReady')) ?>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">Today's orders</div><div class="v"><?= bn($todayOrders) ?></div><div class="text-xs text-slate-500 mt-1"><?= money($todayValue) ?></div></div>
  <a href="<?= e(url('orders', ['status' => 'new'])) ?>" class="stat hover:border-sky-300"><div class="k">Waiting for confirmation</div><div class="v text-sky-700"><?= bn($c('new')) ?></div><div class="text-xs text-slate-500 mt-1">On hold: <?= bn($c('hold')) ?></div></a>
  <a href="<?= e(url('courier')) ?>" class="stat hover:border-emerald-300"><div class="k">Waiting to be booked</div><div class="v text-emerald-700"><?= bn($c('confirmed')) ?></div><div class="text-xs text-slate-500 mt-1">Confirmed, not sent to courier yet</div></a>
  <a href="<?= e(url('shipments')) ?>" class="stat hover:border-violet-300"><div class="k">With courier</div><div class="v text-violet-700"><?= bn($moving) ?></div><div class="text-xs text-slate-500 mt-1">On the way to customers</div></a>
</div>

<?php if ($profit || $cod): ?>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <?php if ($profit): ?>
    <div class="stat"><div class="k">Sales this month (delivered)</div><div class="v"><?= money($profit['sales']) ?></div><div class="text-xs text-slate-500 mt-1"><?= bn($profit['delivered'] + $profit['partial']) ?> parcels</div></div>
    <a href="<?= e(url('reports/profit')) ?>" class="stat hover:border-emerald-300"><div class="k">Real profit this month</div><div class="v <?= $profit['net'] < 0 ? 'text-rose-700' : 'text-emerald-700' ?>"><?= money($profit['net']) ?></div><div class="text-xs text-slate-500 mt-1">After courier, returns and expenses</div></a>
    <div class="stat"><div class="k">Return rate</div><div class="v <?= ($profit['return_rate'] ?? 0) > 20 ? 'text-rose-700' : '' ?>"><?= $profit['return_rate'] === null ? '—' : bn($profit['return_rate']) . '%' ?></div><div class="text-xs text-slate-500 mt-1"><?= bn($profit['returned']) ?> returned, return charges <?= money($profit['returns']) ?></div></div>
  <?php endif; ?>
  <?php if ($cod): ?>
    <a href="<?= e(url('cod')) ?>" class="stat hover:border-amber-300"><div class="k">Owed by couriers</div><div class="v"><?= money($cod['total']) ?></div><div class="text-xs mt-1 <?= $cod['overdue'] > 0 ? 'text-rose-600 font-medium' : 'text-slate-500' ?>"><?= $cod['overdue'] > 0 ? money($cod['overdue']) . ' — ' . bn($cod['days']) . ' days or more overdue' : 'Nothing overdue' ?></div></a>
  <?php endif; ?>
</div>
<?php endif; ?>

<div>
  <div class="card">
    <div class="card-h"><h2>Last 14 days</h2>
      <div class="flex gap-3 text-xs text-slate-500">
        <span class="flex items-center gap-1"><i class="w-2.5 h-2.5 rounded-sm bg-emerald-600 inline-block"></i>Orders</span>
        <span class="flex items-center gap-1"><i class="w-2.5 h-2.5 rounded-sm bg-rose-400 inline-block"></i>Returns</span>
      </div>
    </div>
    <div class="card-b">
      <?php $w = 760; $h = 200; $pad = 28; $bw = ($w - $pad) / count($daily); ?>
      <svg viewBox="0 0 <?= $w ?> <?= $h + 28 ?>" class="w-full max-w-4xl mx-auto h-auto" role="img" aria-label="Orders and returns, last 14 days">
        <?php foreach ([0, 0.5, 1] as $t): $y = $h - $t * ($h - 16); ?>
          <line x1="<?= $pad ?>" x2="<?= $w ?>" y1="<?= $y ?>" y2="<?= $y ?>" stroke="#e2e8f0"/>
          <text x="<?= $pad - 6 ?>" y="<?= $y + 4 ?>" text-anchor="end" font-size="11" fill="#64748b"><?= bn((int) round($t * $max)) ?></text>
        <?php endforeach; ?>
        <?php foreach ($daily as $i => $d):
          $x = $pad + $i * $bw;
          $oh = $d['orders'] / $max * ($h - 16);
          $rh = $d['returned'] / $max * ($h - 16);
        ?>
          <rect x="<?= $x + $bw * 0.18 ?>" y="<?= $h - $oh ?>" width="<?= $bw * 0.4 ?>" height="<?= max(0, $oh) ?>" rx="2" fill="#059669"><title><?= bn_date($d['date']) ?>: <?= bn($d['orders']) ?> orders</title></rect>
          <rect x="<?= $x + $bw * 0.6 ?>" y="<?= $h - $rh ?>" width="<?= $bw * 0.22 ?>" height="<?= max(0, $rh) ?>" rx="2" fill="#fb7185"><title><?= bn_date($d['date']) ?>: <?= bn($d['returned']) ?> returns</title></rect>
          <?php if ($i % 2 === 0 || $i === count($daily) - 1): ?>
            <text x="<?= $x + $bw / 2 ?>" y="<?= $h + 18 ?>" text-anchor="middle" font-size="11" fill="#64748b"><?= bn(date('j', strtotime($d['date']))) ?></text>
          <?php endif; ?>
        <?php endforeach; ?>
      </svg>
    </div>
  </div>
</div>

<div class="card">
  <div class="card-h"><h2>Recent orders</h2><a href="<?= e(url('orders')) ?>" class="text-sm">All orders →</a></div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>Invoice</th><th>Customer</th><th>Source</th><th class="text-right">Total</th><th>Status</th><th>Time</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $o): ?>
        <tr>
          <td><a href="<?= e(url('orders/' . $o['id'])) ?>" class="font-medium"><?= te($o['invoice']) ?></a></td>
          <td><?= te($o['recipient_name']) ?><div class="text-xs text-slate-500 num"><?= te($o['recipient_phone']) ?></div></td>
          <td class="text-slate-600"><?= te(App\Services\OrderService::SOURCES[$o['source']] ?? $o['source']) ?></td>
          <td class="text-right num"><?= money($o['total']) ?></td>
          <td><?= status_badge($o['status']) ?></td>
          <td class="text-slate-500 text-xs"><?= bn_date($o['created_at'], true) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="6" class="text-center text-slate-500 py-8">No orders yet. <a href="<?= e(url('orders/create')) ?>">Add your first order</a></td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
