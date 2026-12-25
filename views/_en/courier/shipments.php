<?php
use App\Services\Couriers\Couriers;
use App\Services\Couriers\StatusMap;

$statusLabels = ['pending' => 'Waiting for pickup', 'hold' => 'On hold', 'in_transit' => 'In transit', 'delivered' => 'Delivered', 'partial' => 'Partial', 'returned' => 'Returned', 'cancelled' => 'Cancelled'];
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">Parcel tracking</h1>
  <form method="post" action="<?= e(url('courier/sync')) ?>"><?= csrf_field() ?><button class="btn">↻ Get status from courier</button></form>
</div>

<?php if ($perf): ?>
<div class="card">
  <div class="card-h"><h2>Courier performance (60 days)</h2></div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>Courier</th><th class="text-right">Total</th><th class="text-right">Delivered</th><th class="text-right">Returned</th><th class="text-right">Ongoing</th><th class="text-right">Success</th></tr></thead>
      <tbody>
      <?php foreach ($perf as $courier => $st):
        $ok = ($st['delivered'] ?? 0) + ($st['partial'] ?? 0); $ret = $st['returned'] ?? 0; $tot = array_sum($st); $live = $tot - $ok - $ret - ($st['cancelled'] ?? 0); ?>
        <tr><td class="font-medium"><?= te(Couriers::ALL[$courier] ?? $courier) ?></td><td class="text-right num"><?= bn($tot) ?></td><td class="text-right num text-green-700"><?= bn($ok) ?></td><td class="text-right num text-rose-700"><?= bn($ret) ?></td><td class="text-right num"><?= bn($live) ?></td>
          <td class="text-right num font-medium"><?= ($ok + $ret) ? bn((int) round($ok * 100 / ($ok + $ret))) . '%' : '—' ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
</div>
<?php endif; ?>

<form class="flex flex-wrap gap-2">
  <select name="status" class="input !w-auto"><option value="">All statuses</option><?php foreach ($statusLabels as $k => $v): ?><option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= te($v) ?></option><?php endforeach; ?></select>
  <select name="courier" class="input !w-auto"><option value="">All couriers</option><?php foreach (Couriers::ALL as $k => $v): ?><option value="<?= e($k) ?>" <?= $courier === $k ? 'selected' : '' ?>><?= te($v) ?></option><?php endforeach; ?></select>
  <button class="btn">Filter</button>
</form>

<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Invoice</th><th>Courier</th><th>Consignment</th><th>Customer</th><th>Status</th><th class="text-right">COD</th><th class="text-right">Charge</th><th>Amount</th><th>Booked</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $s): $url = Couriers::make($s['courier'], (int) $s['business_id'])->trackingUrl($s); ?>
      <tr>
        <td><a href="<?= e(url('orders/' . $s['order_id'])) ?>" class="font-medium"><?= te($s['invoice']) ?></a></td>
        <td><?= te(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></td>
        <td class="num"><?= $url ? '<a target="_blank" rel="noopener" href="' . te($url) . '">' . te($s['consignment_id']) . '</a>' : te($s['consignment_id']) ?></td>
        <td><?= te($s['recipient_name']) ?><div class="text-xs text-slate-500 num"><?= te($s['recipient_phone']) ?></div></td>
        <td><?= status_badge(StatusMap::orderStatus($s['status'])) ?><div class="text-xs text-slate-400 mt-0.5"><?= te($s['courier_status']) ?></div></td>
        <td class="text-right num"><?= money($s['cod_collected'] ?? $s['cod_expected']) ?></td>
        <td class="text-right num text-slate-600"><?= money($s['charge']) ?></td>
        <td class="text-xs"><?= $s['settlement_id'] ? '<span class="text-green-700">✓ Received</span>' : (in_array($s['status'], ['delivered', 'partial'], true) ? '<span class="text-amber-700">Due</span>' : '—') ?></td>
        <td class="text-xs text-slate-500"><?= bn_date($s['booked_at'], true) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="9" class="text-center py-8 text-slate-500">No parcels</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
