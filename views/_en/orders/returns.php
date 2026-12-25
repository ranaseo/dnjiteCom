<?php
use App\Services\ReturnService;
?>
<div>
  <h1 class="text-xl font-semibold text-slate-900">Returns</h1>
  <p class="text-sm text-slate-500">Parcels appear here when the courier marks them returned or partially delivered. Good items go back into stock only after you count them and click "Receive".</p>
</div>

<div class="grid grid-cols-3 gap-3">
  <div class="stat"><div class="k">Returns in the last 30 days</div><div class="v"><?= bn((int) $summary['n']) ?></div></div>
  <div class="stat"><div class="k">Return charges (30 days)</div><div class="v"><?= money($summary['charge']) ?></div></div>
  <div class="stat"><div class="k">Damaged/lost items (30 days)</div><div class="v"><?= bn((int) $summary['damaged']) ?></div></div>
</div>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach (ReturnService::STATUSES as $k => $label): ?>
    <a href="<?= e(url('returns', ['status' => $k])) ?>" class="tab <?= $status === $k ? 'tab-on' : '' ?>"><?= te($label) ?> <span class="text-xs text-slate-400"><?= bn($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<?php if (!$rows): ?><div class="card card-b text-center text-slate-500 py-8">Nothing here</div><?php endif; ?>

<div class="space-y-3">
<?php foreach ($rows as $r): $its = $items[$r['order_id']] ?? []; ?>
  <div class="card">
    <div class="card-h">
      <div>
        <a href="<?= e(url('orders/' . $r['order_id'])) ?>" class="font-semibold"><?= te($r['invoice']) ?></a>
        <span class="text-sm text-slate-500">· <?= te($r['recipient_name']) ?> · <?= te($r['recipient_phone']) ?></span>
        <div class="text-xs text-slate-500 mt-0.5">
          <?= te(ucfirst((string) $r['courier'])) ?> <?= $r['consignment_id'] ? '#' . te($r['consignment_id']) : '' ?>
          <?= $r['order_status'] === 'partial' ? ' · <span class="text-amber-700">Partial delivery</span>' : '' ?>
          <?= $r['reason'] ? ' · Reason: ' . te($r['reason']) : '' ?>
          · Return charge <?= money($r['return_charge']) ?>
        </div>
      </div>
      <div class="text-xs text-slate-500 text-right">
        <?= te(bn_date((string) $r['created_at'], true)) ?>
        <?php if ($r['status'] === 'received'): ?><div class="text-green-700">Received: <?= te(bn_date((string) $r['received_at'], true)) ?><?= $r['received_by_name'] ? ' · ' . te($r['received_by_name']) : '' ?></div><?php endif; ?>
      </div>
    </div>
    <?php if ($r['status'] === 'pending' && can('products.manage')): ?>
    <form method="post" action="<?= e(url('returns/' . $r['id'] . '/receive')) ?>" class="card-b space-y-3">
      <?= csrf_field() ?>
      <table class="tbl">
        <tr><th>Products</th><th class="text-right">Sent</th><th class="text-right">Returned in good condition</th></tr>
        <?php foreach ($its as $i): ?>
        <tr><td><?= te($i['name']) ?><?= $i['product_id'] ? '' : ' <span class="text-xs text-slate-400">(not a stock product)</span>' ?></td>
          <td class="text-right num"><?= bn($i['qty']) ?></td>
          <td class="text-right"><input type="number" name="good[<?= (int) $i['id'] ?>]" value="<?= (int) $i['qty'] ?>" min="0" max="<?= (int) $i['qty'] ?>" class="input !w-auto w-24 text-right"></td></tr>
        <?php endforeach; ?>
      </table>
      <div class="flex flex-wrap gap-2 items-end">
        <div class="flex-1 min-w-56"><label class="label">Note (optional)</label><input name="note" class="input" placeholder="e.g. torn packet, 1 damaged"></div>
        <button class="btn btn-primary">I have the items — receive</button>
      </div>
      <p class="hint">For a partial delivery, enter only the quantity that actually came back. Damaged or missing items are not added to stock; they are counted separately.</p>
    </form>
    <?php elseif ($r['status'] === 'received'): ?>
    <div class="card-b text-sm">Added to stock: <b><?= bn((int) $r['restocked_qty']) ?></b>· Damaged/lost: <b class="<?= (int) $r['damaged_qty'] > 0 ? 'text-rose-700' : '' ?>"><?= bn((int) $r['damaged_qty']) ?></b><?= $r['note'] ? ' · ' . te($r['note']) : '' ?></div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
