<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">গ্রাহক</h1>
  <form class="flex gap-2"><input name="q" class="input" value="<?= e($q) ?>" placeholder="নাম বা ফোন"><button class="btn">খুঁজুন</button><a class="btn" href="<?= e(url('customers', ['blocked' => 1])) ?>">ব্লকড</a></form>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>নাম</th><th>ফোন</th><th>জেলা</th><th class="text-right">অর্ডার</th><th class="text-right">ডেলিভারড</th><th class="text-right">রিটার্ন</th><th class="text-right">কেনাকাটা</th></tr></thead>
    <tbody>
    <?php foreach ($customers as $c): ?>
      <tr>
        <td><a href="<?= e(url('customers/' . $c['id'])) ?>" class="font-medium"><?= e($c['name']) ?></a> <?php if ((int) $c['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">ব্লকড</span><?php endif; ?></td>
        <td class="num"><?= e($c['phone']) ?></td>
        <td><?= e(App\Services\OrderParser::districtBn($c['district']) ?? '—') ?></td>
        <td class="text-right num"><?= bn($c['orders_count']) ?></td>
        <td class="text-right num text-green-700"><?= bn($c['delivered']) ?></td>
        <td class="text-right num <?= $c['returned'] > 0 ? 'text-rose-700 font-medium' : '' ?>"><?= bn($c['returned']) ?></td>
        <td class="text-right num"><?= money($c['spent']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$customers): ?><tr><td colspan="7" class="text-center py-8 text-slate-500">কোনো গ্রাহক নেই</td></tr><?php endif; ?>
    </tbody>
  </table>
</div>
