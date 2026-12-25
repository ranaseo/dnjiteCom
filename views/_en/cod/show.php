<?php
use App\Services\Couriers\Couriers;

$labels = ['matched' => ['Matched', 'bg-green-100 text-green-800'], 'mismatch' => ['Amount mismatch', 'bg-rose-100 text-rose-800'], 'not_found' => ['Parcel not found', 'bg-amber-100 text-amber-800'], 'duplicate' => ['Already received', 'bg-slate-200 text-slate-700']];
$diff = (float) $s['amount_received'] - (float) $s['lines_total'];
?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900">Payment #<?= bn($s['id']) ?> — <?= te(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></h1><a href="<?= e(url('cod')) ?>" class="btn">← COD accounts</a></div>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">Received</div><div class="v"><?= money($s['amount_received']) ?></div><div class="text-xs text-slate-500 mt-1"><?= bn_date($s['received_at']) ?> · <?= te($s['reference'] ?? '') ?></div></div>
  <div class="stat"><div class="k">Statement total</div><div class="v"><?= money($s['lines_total']) ?></div><?php if (abs($diff) >= 1): ?><div class="text-xs text-rose-700 mt-1">Difference <?= money($diff) ?></div><?php endif; ?></div>
  <div class="stat"><div class="k">Matched</div><div class="v text-green-700"><?= bn($s['matched_count']) ?></div></div>
  <div class="stat"><div class="k">Needs checking</div><div class="v <?= $s['unmatched_count'] ? 'text-rose-700' : '' ?>"><?= bn($s['unmatched_count']) ?></div></div>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Consignment</th><th>Order</th><th class="text-right">Our record</th><th class="text-right">Courier says</th><th class="text-right">Charge</th><th class="text-right">Net</th><th>Result</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $l): [$lab, $cls] = $labels[$l['match_status']] ?? [$l['match_status'], '']; ?>
      <tr>
        <td class="num"><?= te($l['consignment_id']) ?></td>
        <td><?= $l['order_id'] ? '<a href="' . te(url('orders/' . $l['order_id'])) . '">' . te($l['invoice']) . '</a>' : '—' ?></td>
        <td class="text-right num"><?= $l['expected'] === null ? '—' : money($l['expected']) ?></td>
        <td class="text-right num <?= $l['match_status'] === 'mismatch' ? 'text-rose-700 font-semibold' : '' ?>"><?= money($l['collected']) ?></td>
        <td class="text-right num text-slate-600"><?= money($l['charge']) ?></td>
        <td class="text-right num"><?= money($l['net']) ?></td>
        <td><span class="badge <?= $cls ?>"><?= te($lab) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
