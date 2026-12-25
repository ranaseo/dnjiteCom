<?php
use App\Services\OrderService;

$o = $order ?? [];
$val = fn(string $k, $d = '') => old($k, $o[$k] ?? $d);
$rows = $items ?: [['product_id' => '', 'name' => '', 'qty' => 1, 'price' => '']];
$oldItems = old('items');
if (is_array($oldItems) && $oldItems) {
    $rows = array_values($oldItems);
}
$action = $order ? url('orders/' . $order['id']) : url('orders');
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900"><?= te($title) ?></h1>
  <?php if ($order): ?><a href="<?= e(url('orders/' . $order['id'])) ?>" class="btn">← Back to order</a><?php endif; ?>
</div>

<form method="post" action="<?= e($action) ?>" id="orderForm" class="grid lg:grid-cols-5 gap-4" autocomplete="off">
  <?= csrf_field() ?>
  <div class="lg:col-span-3 space-y-4">
    <?php if (!$order && empty($reviewer)): ?>
    <div class="card">
      <div class="card-h"><h2>Paste a message</h2><span class="text-xs text-slate-500">Name, phone and address fill in automatically</span></div>
      <div class="card-b space-y-2">
        <textarea id="pasteBox" rows="4" class="input" placeholder="Paste the customer's message here, for example:&#10;Name: Rahim Uddin&#10;01712345678&#10;House 12, Road 5, Mirpur 10, Dhaka&#10;2 pcs, total 1250 taka"></textarea>
        <div class="flex items-center gap-3"><button type="button" id="parseBtn" class="btn btn-sm">✨ Fill in</button><span id="parseMsg" class="text-xs text-slate-500"></span></div>
      </div>
    </div>
    <?php endif; ?>

    <div class="card">
      <div class="card-h"><h2>Customer</h2></div>
      <div class="card-b grid sm:grid-cols-2 gap-4">
        <div>
          <label class="label" for="recipient_phone">Mobile number *</label>
          <input id="recipient_phone" name="recipient_phone" class="input num" required inputmode="tel" value="<?= e($val('recipient_phone')) ?>" placeholder="01XXXXXXXXX">
          <div id="fraudBox" class="mt-2 text-xs"></div>
        </div>
        <div>
          <label class="label" for="recipient_name">Name *</label>
          <input id="recipient_name" name="recipient_name" class="input" required value="<?= e($val('recipient_name')) ?>">
        </div>
        <div class="sm:col-span-2">
          <label class="label" for="recipient_address">Full address *</label>
          <textarea id="recipient_address" name="recipient_address" rows="2" class="input" required minlength="10"><?= e($val('recipient_address')) ?></textarea>
          <p class="hint">House/road, area, thana, district. The clearer the address, the fewer the returns.</p>
        </div>
        <?php if ($pathaoReady): ?>
        <div class="sm:col-span-2 grid grid-cols-3 gap-2" id="pathaoLoc"
             data-city="<?= e($val('pathao_city_id')) ?>" data-zone="<?= e($val('pathao_zone_id')) ?>" data-area="<?= e($val('pathao_area_id')) ?>"
             data-url="<?= e(url('api/pathao/locations')) ?>">
          <div><label class="label">Pathao city</label><select name="pathao_city_id" class="input"><option value="">—</option></select></div>
          <div><label class="label">Zone</label><select name="pathao_zone_id" class="input"><option value="">—</option></select></div>
          <div><label class="label">Area</label><select name="pathao_area_id" class="input"><option value="">—</option></select></div>
          <p class="hint col-span-3">Only needed when sending with Pathao.</p>
        </div>
        <?php endif; ?>
        <div>
          <label class="label" for="source">Order source</label>
          <select id="source" name="source" class="input">
            <?php foreach (OrderService::SOURCES as $k => $v): ?><option value="<?= e($k) ?>" <?= $val('source', 'facebook') === $k ? 'selected' : '' ?>><?= te($v) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="label" for="courier_note">Note for courier</label>
          <input id="courier_note" name="courier_note" class="input" maxlength="255" value="<?= e($val('courier_note')) ?>" placeholder="e.g. deliver in the afternoon">
        </div>
        <div class="sm:col-span-2">
          <label class="label" for="note">Internal note</label>
          <input id="note" name="note" class="input" value="<?= e($val('note')) ?>" placeholder="Only your team sees this">
        </div>
      </div>
      <div id="dupeBox" class="hidden mx-4 mb-4 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-3 py-2"></div>
    </div>
  </div>

  <div class="lg:col-span-2 space-y-4">
    <div class="card">
      <div class="card-h"><h2>Products</h2><button type="button" id="addItem" class="btn btn-sm">+ Line</button></div>
      <div class="card-b space-y-3" id="items">
        <?php foreach ($rows as $i => $it): ?>
          <div class="item grid grid-cols-12 gap-2 items-start">
            <input type="hidden" name="items[<?= $i ?>][product_id]" value="<?= e($it['product_id'] ?? '') ?>" class="pid">
            <div class="col-span-12"><input name="items[<?= $i ?>][name]" class="input pname" list="productList" placeholder="Product name or SKU" value="<?= e($it['name'] ?? '') ?>" required></div>
            <div class="col-span-3"><input name="items[<?= $i ?>][qty]" type="number" min="1" class="input qty num" value="<?= e($it['qty'] ?? 1) ?>" aria-label="Qty"></div>
            <div class="col-span-5"><input name="items[<?= $i ?>][price]" type="number" min="0" step="0.01" class="input price num" placeholder="Price" value="<?= e($it['price'] ?? '') ?>" aria-label="Unit price"></div>
            <div class="col-span-3 text-right text-sm pt-2 num line">৳0</div>
            <div class="col-span-1 pt-1"><button type="button" class="rm text-slate-400 hover:text-rose-600 text-lg" aria-label="Remove line">×</button></div>
          </div>
        <?php endforeach; ?>
      </div>
      <datalist id="productList">
        <?php foreach ($products as $p): ?><option value="<?= e($p['name']) ?>" data-id="<?= (int) $p['id'] ?>" data-price="<?= e($p['sale_price']) ?>" data-sku="<?= e($p['sku']) ?>"><?= te(($p['sku'] ? $p['sku'] . ' · ' : '') . 'Stock ' . $p['stock']) ?></option><?php endforeach; ?>
      </datalist>
    </div>

    <div class="card card-b space-y-3">
      <div class="grid grid-cols-3 gap-2">
        <div><label class="label" for="delivery_charge">Delivery charge</label><input id="delivery_charge" name="delivery_charge" type="number" min="0" step="1" class="input num calc" value="<?= e($val('delivery_charge', $defaultDelivery)) ?>"></div>
        <div><label class="label" for="discount">Discount</label><input id="discount" name="discount" type="number" min="0" step="1" class="input num calc" value="<?= e($val('discount', 0)) ?>"></div>
        <div><label class="label" for="advance_paid">Advance received</label><input id="advance_paid" name="advance_paid" type="number" min="0" step="1" class="input num calc" value="<?= e($val('advance_paid', 0)) ?>"></div>
      </div>
      <dl class="text-sm space-y-1 pt-2 border-t border-slate-100">
        <div class="flex justify-between"><dt class="text-slate-500">Product price</dt><dd id="tSub" class="num">৳0</dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Total</dt><dd id="tTotal" class="num font-medium">৳0</dd></div>
        <div class="flex justify-between text-base"><dt class="font-semibold">Courier will collect (COD)</dt><dd id="tCod" class="num font-semibold text-emerald-700">৳0</dd></div>
      </dl>
    </div>

    <?php if (!empty($reviewer)): ?>
    <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-3 py-2">Test account: the form is filled in from the Messenger message. Saving is turned off for this account.</div>
    <?php else: ?>
    <div class="flex flex-wrap gap-2">
      <button class="btn btn-primary flex-1">Save</button>
      <?php if (!$order && can('orders.confirm')): ?>
        <button name="confirm_now" value="1" class="btn flex-1">Save & confirm</button>
      <?php endif; ?>
      <?php if (!$order): ?><button name="after" value="new" class="btn w-full">Save and add another</button><?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</form>
<script>
window.ORDER_FORM = {
  parseUrl: <?= json_encode(url('orders/parse')) ?>,
  fraudUrl: <?= json_encode(can('fraud.check') ? url('api/fraud') : null) ?>,
  fraudPage: <?= json_encode(url('fraud')) ?>,
  orderUrl: <?= json_encode(url('orders')) ?>,
  currentId: <?= (int) ($order['id'] ?? 0) ?>
};
</script>
