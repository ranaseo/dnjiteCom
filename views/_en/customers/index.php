<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">Customers</h1>
  <form class="flex gap-2"><input name="q" class="input" value="<?= e($q) ?>" placeholder="Name or phone"><button class="btn">Search</button><a class="btn" href="<?= e(url('customers', ['blocked' => 1])) ?>">Blocked</a></form>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Name</th><th>Phone</th><th>District</th><th class="text-right">Orders</th><th class="text-right">Delivered</th><th class="text-right">Returned</th><th class="text-right">Purchases</th></tr></thead>
    <tbody>
    <?php foreach ($customers as $c): ?>
      <tr>
        <td><a href="<?= e(url('customers/' . $c['id'])) ?>" class="font-medium"><?= te($c['name']) ?></a> <?php if ((int) $c['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">Blocked</span><?php endif; ?></td>
        <td class="num"><?= te($c['phone']) ?></td>
        <td><?= te(App\Services\OrderParser::districtBn($c['district']) ?? '—') ?></td>
        <td class="text-right num"><?= bn($c['orders_count']) ?></td>
        <td class="text-right num text-green-700"><?= bn($c['delivered']) ?></td>
        <td class="text-right num <?= $c['returned'] > 0 ? 'text-rose-700 font-medium' : '' ?>"><?= bn($c['returned']) ?></td>
        <td class="text-right num"><?= money($c['spent']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$customers): ?><tr><td colspan="7" class="text-center py-8 text-slate-500">No customers</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
