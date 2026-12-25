<?php use App\Services\Couriers\Couriers; ?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div><h1 class="text-xl font-semibold text-slate-900">COD accounts</h1><p class="text-sm text-slate-500">What the courier owes, what it has paid, and where it doesn't match</p></div>
  <a href="<?= e(url('cod/import')) ?>" class="btn btn-primary">⬆ Upload payment statement</a>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">Total owed by couriers</div><div class="v"><?= money($out['total']) ?></div><div class="text-xs text-slate-500 mt-1"><?= bn(count($out['rows'])) ?> delivered parcels</div></div>
  <div class="stat"><div class="k"><?= bn($out['days']) ?> days or more overdue</div><div class="v <?= $out['overdue'] > 0 ? 'text-rose-700' : '' ?>"><?= money($out['overdue']) ?></div></div>
  <?php foreach ($out['by_courier'] as $c => $amt): ?>
    <div class="stat"><div class="k"><?= te(Couriers::ALL[$c] ?? $c) ?> owes</div><div class="v"><?= money($amt) ?></div></div>
  <?php endforeach; ?>
  <div class="stat"><div class="k">Received this month</div><div class="v text-emerald-700"><?= money($received) ?></div></div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
  <div class="card">
    <div class="card-h"><h2>Parcels not paid yet</h2></div>
    <div class="overflow-x-auto max-h-[32rem] overflow-y-auto">
      <table class="tbl">
        <thead><tr><th>Invoice</th><th>Courier</th><th>On delivery</th><th class="text-right">Owed</th></tr></thead>
        <tbody>
        <?php foreach (array_reverse($out['rows']) as $r): ?>
          <tr class="<?= $r['is_overdue'] ? 'bg-rose-50/60' : '' ?>"><td><a href="<?= e(url('orders/' . $r['order_id'])) ?>"><?= te($r['invoice']) ?></a><div class="text-xs text-slate-500 num"><?= te($r['consignment_id']) ?></div></td>
            <td><?= te(Couriers::ALL[$r['courier']] ?? $r['courier']) ?></td>
            <td class="text-xs <?= $r['is_overdue'] ? 'text-rose-700 font-medium' : 'text-slate-500' ?>"><?= bn_date($r['delivered_at']) ?><?= $r['is_overdue'] ? ' · overdue' : '' ?></td>
            <td class="text-right num"><?= money($r['due']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$out['rows']): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">All money received ✓</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-h"><h2>Payments received</h2></div>
    <div class="overflow-x-auto">
      <table class="tbl">
        <thead><tr><th>#</th><th>Courier</th><th>Date</th><th class="text-right">Amount</th><th class="text-right">Matched</th><th class="text-right">Problem</th></tr></thead>
        <tbody>
        <?php foreach ($settlements as $s): ?>
          <tr><td><a href="<?= e(url('cod/' . $s['id'])) ?>">#<?= bn($s['id']) ?></a><div class="text-xs text-slate-500"><?= te($s['reference'] ?? '') ?></div></td><td><?= te(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></td><td class="text-xs"><?= bn_date($s['received_at']) ?></td>
            <td class="text-right num"><?= money($s['amount_received']) ?></td><td class="text-right num text-green-700"><?= bn($s['matched_count']) ?></td>
            <td class="text-right num <?= $s['unmatched_count'] ? 'text-rose-700 font-medium' : '' ?>"><?= bn($s['unmatched_count']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$settlements): ?><tr><td colspan="6" class="text-center py-6 text-slate-500">No payment uploaded yet</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
