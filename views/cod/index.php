<?php use App\Services\Couriers\Couriers; ?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div><h1 class="text-xl font-semibold text-slate-900">COD হিসাব</h1><p class="text-sm text-slate-500">কুরিয়ার কত টাকা দেবে, কত দিয়েছে, কোথায় গরমিল</p></div>
  <a href="<?= e(url('cod/import')) ?>" class="btn btn-primary">⬆ পেমেন্ট স্টেটমেন্ট আপলোড</a>
</div>

<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">কুরিয়ারের কাছে মোট পাওনা</div><div class="v"><?= money($out['total']) ?></div><div class="text-xs text-slate-500 mt-1"><?= bn(count($out['rows'])) ?>টা ডেলিভারড পার্সেল</div></div>
  <div class="stat"><div class="k"><?= bn($out['days']) ?> দিনের বেশি বকেয়া</div><div class="v <?= $out['overdue'] > 0 ? 'text-rose-700' : '' ?>"><?= money($out['overdue']) ?></div></div>
  <?php foreach ($out['by_courier'] as $c => $amt): ?>
    <div class="stat"><div class="k"><?= e(Couriers::ALL[$c] ?? $c) ?>-এর কাছে</div><div class="v"><?= money($amt) ?></div></div>
  <?php endforeach; ?>
  <div class="stat"><div class="k">এই মাসে পেয়েছেন</div><div class="v text-emerald-700"><?= money($received) ?></div></div>
</div>

<div class="grid lg:grid-cols-2 gap-4">
  <div class="card">
    <div class="card-h"><h2>টাকা আসেনি এমন পার্সেল</h2></div>
    <div class="overflow-x-auto max-h-[32rem] overflow-y-auto">
      <table class="tbl">
        <thead><tr><th>ইনভয়েস</th><th>কুরিয়ার</th><th>ডেলিভারি</th><th class="text-right">পাওনা</th></tr></thead>
        <tbody>
        <?php foreach (array_reverse($out['rows']) as $r): ?>
          <tr class="<?= $r['is_overdue'] ? 'bg-rose-50/60' : '' ?>"><td><a href="<?= e(url('orders/' . $r['order_id'])) ?>"><?= e($r['invoice']) ?></a><div class="text-xs text-slate-500 num"><?= e($r['consignment_id']) ?></div></td>
            <td><?= e(Couriers::ALL[$r['courier']] ?? $r['courier']) ?></td>
            <td class="text-xs <?= $r['is_overdue'] ? 'text-rose-700 font-medium' : 'text-slate-500' ?>"><?= bn_date($r['delivered_at']) ?><?= $r['is_overdue'] ? ' · বকেয়া' : '' ?></td>
            <td class="text-right num"><?= money($r['due']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$out['rows']): ?><tr><td colspan="4" class="text-center py-6 text-slate-500">সব টাকা পাওয়া গেছে ✓</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
  <div class="card">
    <div class="card-h"><h2>পাওয়া পেমেন্ট</h2></div>
    <div class="overflow-x-auto">
      <table class="tbl">
        <thead><tr><th>#</th><th>কুরিয়ার</th><th>তারিখ</th><th class="text-right">টাকা</th><th class="text-right">মিলেছে</th><th class="text-right">সমস্যা</th></tr></thead>
        <tbody>
        <?php foreach ($settlements as $s): ?>
          <tr><td><a href="<?= e(url('cod/' . $s['id'])) ?>">#<?= bn($s['id']) ?></a><div class="text-xs text-slate-500"><?= e($s['reference'] ?? '') ?></div></td><td><?= e(Couriers::ALL[$s['courier']] ?? $s['courier']) ?></td><td class="text-xs"><?= bn_date($s['received_at']) ?></td>
            <td class="text-right num"><?= money($s['amount_received']) ?></td><td class="text-right num text-green-700"><?= bn($s['matched_count']) ?></td>
            <td class="text-right num <?= $s['unmatched_count'] ? 'text-rose-700 font-medium' : '' ?>"><?= bn($s['unmatched_count']) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$settlements): ?><tr><td colspan="6" class="text-center py-6 text-slate-500">এখনো কোনো পেমেন্ট আপলোড হয়নি</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
