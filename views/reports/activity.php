<h1 class="text-xl font-semibold text-slate-900">কার্যক্রম লগ</h1>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>সময়</th><th>কে</th><th>কাজ</th><th>বিষয়</th><th>বিস্তারিত</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td class="text-xs whitespace-nowrap"><?= bn_date($r['created_at'], true) ?></td><td><?= e($r['user_name'] ?? 'সিস্টেম') ?></td><td class="font-mono text-xs"><?= e($r['action']) ?></td>
        <td class="text-xs"><?php if ($r['subject_type'] === 'order' && $r['subject_id']): ?><a href="<?= e(url('orders/' . $r['subject_id'])) ?>">অর্ডার #<?= bn($r['subject_id']) ?></a><?php else: ?><?= e(trim(($r['subject_type'] ?? '') . ' ' . ($r['subject_id'] ?? ''))) ?><?php endif; ?></td>
        <td class="text-xs text-slate-600 max-w-96 break-all"><?= e($r['details'] ?? '') ?></td><td class="text-xs text-slate-400"><?= e($r['ip'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
</div>
