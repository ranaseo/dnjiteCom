<h1 class="text-xl font-semibold text-slate-900">Activity log</h1>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Time</th><th>Who</th><th>Action</th><th>Item</th><th>Details</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($rows as $r): ?>
      <tr><td class="text-xs whitespace-nowrap"><?= bn_date($r['created_at'], true) ?></td><td><?= te($r['user_name'] ?? 'System') ?></td><td class="font-mono text-xs"><?= te($r['action']) ?></td>
        <td class="text-xs"><?php if ($r['subject_type'] === 'order' && $r['subject_id']): ?><a href="<?= e(url('orders/' . $r['subject_id'])) ?>">Order #<?= bn($r['subject_id']) ?></a><?php else: ?><?= te(trim(($r['subject_type'] ?? '') . ' ' . ($r['subject_id'] ?? ''))) ?><?php endif; ?></td>
        <td class="text-xs text-slate-600 max-w-96 break-all"><?= te($r['details'] ?? '') ?></td><td class="text-xs text-slate-400"><?= te($r['ip'] ?? '') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
</div>
