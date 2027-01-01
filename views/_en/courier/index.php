<?php use App\Services\FraudService; ?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <div>
    <h1 class="text-xl font-semibold text-slate-900">Courier booking</h1>
    <p class="text-sm text-slate-500">Select confirmed orders, book them together and print labels</p>
  </div>
  <form method="post" action="<?= e(url('courier/sync')) ?>"><?= csrf_field() ?><button class="btn">↻ Sync status</button></form>
</div>

<?php if (!$couriers): ?>
  <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 px-4 py-3 text-sm">No courier is set up. <a href="<?= e(url('settings', ['tab' => 'couriers'])) ?>" class="font-medium">Add your Steadfast or Pathao API key in Settings →</a></div>
<?php endif; ?>

<form method="post" action="<?= e(url('courier/book')) ?>" class="card" id="bookForm">
  <?= csrf_field() ?>
  <div class="card-h flex-wrap">
    <h2>Waiting to be booked <span class="text-slate-400 font-normal">(<?= bn(count($orders)) ?>)</span></h2>
    <div class="flex flex-wrap items-center gap-2">
      <span class="text-sm text-slate-600"><span id="selCount">0</span> · COD <span id="selCod" class="num font-medium">৳0</span></span>
      <select name="courier" class="input !w-auto !py-1.5" <?= $couriers ? '' : 'disabled' ?>>
        <?php foreach ($couriers as $k => $d): ?><option value="<?= e($k) ?>" <?= $default === $k ? 'selected' : '' ?>><?= te($d->label()) ?></option><?php endforeach; ?>
      </select>
      <label class="text-sm flex items-center gap-1"><input type="checkbox" name="print" value="1" checked> Labels after booking</label>
      <button class="btn btn-primary" data-needs-selection <?= $couriers ? '' : 'disabled' ?>>Book</button>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th class="w-8"><input type="checkbox" id="checkAll" aria-label="Select all"></th><th>Invoice</th><th>Customer</th><th>Address</th><th>Risk</th><th class="text-right">COD</th><th>Confirmed</th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): [$lvLabel, $lvClass] = FraudService::LEVELS[$o['fraud_level']]; $blocked = (int) $o['is_blocked'] === 1; ?>
        <tr class="<?= $blocked ? 'bg-rose-50/50' : '' ?>">
          <td><input type="checkbox" name="ids[]" value="<?= (int) $o['id'] ?>" class="rowCheck" data-cod="<?= e($o['cod_amount']) ?>" <?= $blocked ? 'disabled' : ($all && $o['fraud_level'] !== 'risky' ? 'checked' : '') ?> aria-label="Select <?= te($o['invoice']) ?>"></td>
          <td><a href="<?= e(url('orders/' . $o['id'])) ?>" class="font-medium"><?= te($o['invoice']) ?></a></td>
          <td><?= te($o['recipient_name']) ?><div class="text-xs text-slate-500 num"><?= te($o['recipient_phone']) ?></div></td>
          <td class="max-w-72 text-slate-600"><div class="line-clamp-2"><?= te($o['recipient_address']) ?></div></td>
          <td><span class="badge ring-1 <?= $lvClass ?>"><?= te($blocked ? 'Blocked' : $lvLabel) ?></span><?php if ($o['fraud_rate'] !== null): ?><div class="text-xs text-slate-500 num mt-0.5"><?= bn($o['fraud_rate']) ?>%</div><?php endif; ?></td>
          <td class="text-right num font-medium"><?= money($o['cod_amount']) ?></td>
          <td class="text-xs text-slate-500"><?= bn_date($o['confirmed_at'], true) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="7" class="text-center py-10 text-slate-500">No confirmed orders to book</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</form>

<div class="card">
  <div class="card-h"><h2>Recent bookings (3 days)</h2>
    <?php if ($recent && can('labels.print')): ?><a target="_blank" class="btn btn-sm" href="<?= e(url('labels', ['ids' => implode(',', array_column($recent, 'id'))])) ?>">🖨 All labels</a><?php endif; ?>
  </div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr><th>Invoice</th><th>Courier</th><th>Consignment</th><th>Customer</th><th class="text-right">COD</th><th>Status</th><th>Booked</th></tr></thead>
      <tbody>
      <?php foreach ($recent as $s): ?>
        <tr><td><a href="<?= e(url('orders/' . $s['order_id'])) ?>"><?= te($s['invoice']) ?></a></td><td><?= te(ucfirst($s['courier'])) ?></td><td class="num"><?= te($s['consignment_id']) ?></td>
          <td><?= te($s['recipient_name']) ?></td><td class="text-right num"><?= money($s['cod_expected']) ?></td><td><?= status_badge(App\Services\Couriers\StatusMap::orderStatus($s['status'])) ?></td><td class="text-xs text-slate-500"><?= bn_date($s['booked_at'], true) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$recent): ?><tr><td colspan="7" class="text-center py-6 text-slate-500">No bookings in the last 3 days</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
