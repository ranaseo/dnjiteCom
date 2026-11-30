<?php
use App\Services\Couriers\Couriers;

$labels = ['matched' => ['মিলেছে', 'bg-green-100 text-green-800'], 'mismatch' => ['টাকার গরমিল', 'bg-rose-100 text-rose-800'], 'not_found' => ['পার্সেল পাওয়া যায়নি', 'bg-amber-100 text-amber-800'], 'duplicate' => ['আগেই পেয়েছিলেন', 'bg-slate-200 text-slate-700']];
$diff = (float) $s['amount_received'] - (float) $s['lines_total'];
?>
<div class="flex items-center justify-between"><h1 class="text-xl font-semibold text-slate-900">পেমেন্ট #<?= bn($s['id']) ?> — <?= e(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></h1><a href="<?= e(url('cod')) ?>" class="btn">← COD হিসাব</a></div>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">পেয়েছেন</div><div class="v"><?= money($s['amount_received']) ?></div><div class="text-xs text-slate-500 mt-1"><?= bn_date($s['received_at']) ?> · <?= e($s['reference'] ?? '') ?></div></div>
  <div class="stat"><div class="k">স্টেটমেন্টের যোগফল</div><div class="v"><?= money($s['lines_total']) ?></div><?php if (abs($diff) >= 1): ?><div class="text-xs text-rose-700 mt-1">পার্থক্য <?= money($diff) ?></div><?php endif; ?></div>
  <div class="stat"><div class="k">মিলেছে</div><div class="v text-green-700"><?= bn($s['matched_count']) ?></div></div>
  <div class="stat"><div class="k">দেখতে হবে</div><div class="v <?= $s['unmatched_count'] ? 'text-rose-700' : '' ?>"><?= bn($s['unmatched_count']) ?></div></div>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>কনসাইনমেন্ট</th><th>অর্ডার</th><th class="text-right">আমাদের হিসাবে</th><th class="text-right">কুরিয়ার বলছে</th><th class="text-right">চার্জ</th><th class="text-right">নিট</th><th>ফলাফল</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $l): [$lab, $cls] = $labels[$l['match_status']] ?? [$l['match_status'], '']; ?>
      <tr>
        <td class="num"><?= e($l['consignment_id']) ?></td>
        <td><?= $l['order_id'] ? '<a href="' . e(url('orders/' . $l['order_id'])) . '">' . e($l['invoice']) . '</a>' : '—' ?></td>
        <td class="text-right num"><?= $l['expected'] === null ? '—' : money($l['expected']) ?></td>
        <td class="text-right num <?= $l['match_status'] === 'mismatch' ? 'text-rose-700 font-semibold' : '' ?>"><?= money($l['collected']) ?></td>
        <td class="text-right num text-slate-600"><?= money($l['charge']) ?></td>
        <td class="text-right num"><?= money($l['net']) ?></td>
        <td><span class="badge <?= $cls ?>"><?= e($lab) ?></span></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
