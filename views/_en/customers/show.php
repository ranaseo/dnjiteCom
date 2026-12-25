<?php use App\Services\FraudService; $c = $customer; [$lvLabel, $lvClass] = FraudService::LEVELS[$fraud['level']]; ?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900"><?= te($c['name']) ?> <?php if ((int) $c['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white align-middle">Blocked</span><?php endif; ?></h1>
    <p class="text-sm text-slate-500 num"><?= te($c['phone']) ?> · <?= te($c['address']) ?></p>
  </div>
  <div class="flex gap-2">
    <a href="<?= e(url('fraud', ['phone' => $c['phone']])) ?>" class="btn">Fraud check</a>
    <?php if (can('customers.block')): ?>
      <form method="post" action="<?= e(url('customers/' . $c['id'] . '/block')) ?>" class="flex gap-2"><?= csrf_field() ?>
        <?php if ((int) $c['is_blocked'] === 1): ?><input type="hidden" name="block" value="0"><button class="btn">Unblock</button>
        <?php else: ?><input type="hidden" name="block" value="1"><input name="reason" class="input" placeholder="Reason for blocking"><button class="btn btn-danger">Block</button><?php endif; ?>
      </form>
    <?php endif; ?>
  </div>
</div>
<div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
  <div class="stat"><div class="k">Risk</div><div class="mt-2"><span class="badge ring-1 <?= $lvClass ?>"><?= te($lvLabel) ?></span></div></div>
  <div class="stat"><div class="k">Success (across all shops)</div><div class="v"><?= $fraud['rate'] === null ? '—' : bn($fraud['rate']) . '%' ?></div></div>
  <div class="stat"><div class="k">Orders in this shop</div><div class="v"><?= bn(count($orders)) ?></div></div>
  <div class="stat"><div class="k">Total purchases</div><div class="v"><?= money(array_sum(array_map(fn($o) => in_array($o['status'], ['delivered', 'partial'], true) ? (float) $o['total'] : 0, $orders))) ?></div></div>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <thead><tr><th>Invoice</th><th>Date</th><th class="text-right">Total</th><th>Status</th></tr></thead>
    <tbody><?php foreach ($orders as $o): ?>
      <tr><td><a href="<?= e(url('orders/' . $o['id'])) ?>"><?= te($o['invoice']) ?></a></td><td><?= bn_date($o['created_at']) ?></td><td class="text-right num"><?= money($o['total']) ?></td><td><?= status_badge($o['status']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
</div>
