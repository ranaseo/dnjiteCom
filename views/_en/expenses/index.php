<?php $total = array_sum($byCat); ?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">Expenses</h1>
  <form class="flex gap-2"><input type="month" name="month" class="input" value="<?= e($month) ?>"><button class="btn">View</button></form>
</div>
<div class="grid lg:grid-cols-3 gap-4">
  <form method="post" action="<?= e(url('expenses')) ?>" class="card card-b space-y-3">
    <?= csrf_field() ?>
    <h2 class="font-semibold">New expense</h2>
    <div><label class="label">Type</label><select name="category" class="input"><?php foreach ($cats as $k => $v): ?><option value="<?= e($k) ?>"><?= te($v) ?></option><?php endforeach; ?></select></div>
    <div><label class="label">Amount</label><input name="amount" type="number" step="0.01" min="0" class="input num" required></div>
    <div><label class="label">Date</label><input name="spent_on" type="date" class="input" value="<?= e(today()) ?>"></div>
    <div><label class="label">Note</label><input name="note" class="input" placeholder="e.g. Facebook boost — Eid collection"></div>
    <button class="btn btn-primary w-full">Add</button>
  </form>
  <div class="lg:col-span-2 space-y-4">
    <div class="card card-b">
      <div class="flex justify-between items-baseline"><h2 class="font-semibold">Total this month</h2><div class="text-2xl font-semibold num"><?= money($total) ?></div></div>
      <div class="mt-3 space-y-2">
        <?php foreach ($byCat as $cat => $amt): ?>
          <div class="text-sm"><div class="flex justify-between"><span><?= te($cats[$cat] ?? $cat) ?></span><span class="num"><?= money($amt) ?></span></div>
            <div class="h-2 bg-slate-100 rounded mt-1"><div class="h-2 bg-emerald-600 rounded" style="width: <?= $total > 0 ? round($amt / $total * 100, 1) : 0 ?>%"></div></div></div>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card overflow-x-auto">
      <table class="tbl">
        <thead><tr><th>Date</th><th>Type</th><th>Note</th><th class="text-right">Amount</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
          <tr><td class="text-xs"><?= bn_date($r['spent_on']) ?></td><td><?= te($cats[$r['category']] ?? $r['category']) ?></td><td class="text-slate-600"><?= te($r['note'] ?? '') ?><div class="text-xs text-slate-400"><?= te($r['user_name'] ?? '') ?></div></td><td class="text-right num"><?= money($r['amount']) ?></td>
            <td class="text-right"><form method="post" action="<?= e(url('expenses/' . $r['id'] . '/delete')) ?>"><?= csrf_field() ?><button class="text-xs text-rose-600" data-confirm="Delete this expense?">Delete</button></form></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="text-center py-6 text-slate-500">No expenses this month</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
