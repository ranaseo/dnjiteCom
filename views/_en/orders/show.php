<?php
use App\Services\FraudService;
use App\Services\OrderService;
use App\Services\OrderStatus;
use App\Services\Couriers\Couriers;

$o = $order;
$next = OrderStatus::MANUAL[$o['status']] ?? [];
$editable = in_array($o['status'], ['new', 'confirmed', 'hold'], true);
?>
<div class="flex flex-wrap items-start justify-between gap-3">
  <div>
    <div class="flex items-center gap-3"><h1 class="text-xl font-semibold text-slate-900"><?= te($o['invoice']) ?></h1><?= status_badge($o['status']) ?></div>
    <p class="text-sm text-slate-500 mt-1"><?= te(OrderService::SOURCES[$o['source']] ?? $o['source']) ?> · <?= bn_date($o['created_at'], true) ?></p>
  </div>
  <div class="flex flex-wrap gap-2">
    <?php if ($editable && can('orders.edit')): ?><a href="<?= e(url('orders/' . $o['id'] . '/edit')) ?>" class="btn">Edit</a><?php endif; ?>
    <?php if (can('labels.print')): ?><a href="<?= e(url('labels', ['orders' => $o['id']])) ?>" target="_blank" class="btn">🖨 Label</a><?php endif; ?>
    <?php if (can('orders.confirm')): foreach ($next as $to): ?>
      <form method="post" action="<?= e(url('orders/' . $o['id'] . '/status')) ?>">
        <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($to) ?>">
        <button class="btn <?= $to === 'confirmed' ? 'btn-primary' : ($to === 'cancelled' || $to === 'returned' ? 'btn-danger' : '') ?>" <?= in_array($to, ['cancelled', 'returned', 'delivered', 'partial'], true) ? 'data-confirm="Change this order to &quot;' . e(OrderStatus::label($to)) . '&quot;?"' : '' ?>><?= te($to === 'new' ? 'Back to new' : OrderStatus::action($to)) ?></button>
      </form>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php if ($o['warning']): ?>
  <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-4 py-3">⚠ <?= te($o['warning']) ?></div>
<?php endif; ?>
<?php if ($o['adv_status']): $advTone = ['pending' => 'bg-pink-50 border-pink-200 text-pink-900', 'verified' => 'bg-green-50 border-green-200 text-green-900', 'rejected' => 'bg-slate-50 border-slate-200 text-slate-700'][$o['adv_status']] ?? ''; ?>
  <div class="rounded-lg border px-4 py-3 text-sm flex flex-wrap items-center gap-3 <?= $advTone ?>">
    <div><b>Advance <?= money($o['adv_amount']) ?></b> · <?= te($o['adv_method'] === 'bkash' ? 'bKash' : 'Nagad') ?> · TrxID <span class="font-mono select-all"><?= te((string) $o['adv_trx']) ?></span><?= $o['adv_sender'] ? ' · Sent from ' . te($o['adv_sender']) : '' ?> — <?= te(App\Services\CheckoutRules::ADV_STATUSES[$o['adv_status']] ?? $o['adv_status']) ?></div>
    <?php if (can('orders.confirm') && in_array($o['status'], ['new', 'confirmed', 'hold'], true)): ?>
      <div class="ml-auto flex gap-2">
        <?php if ($o['adv_status'] !== 'verified'): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/advance')) ?>"><?= csrf_field() ?><input type="hidden" name="verified" value="1"><button class="btn btn-sm btn-primary" data-confirm="Have you matched the TrxID in the bKash/Nagad app? Verifying reduces the COD by this amount.">Verify</button></form><?php endif; ?>
        <?php if ($o['adv_status'] !== 'rejected'): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/advance')) ?>"><?= csrf_field() ?><input type="hidden" name="verified" value="0"><button class="btn btn-sm" data-confirm="Mark this payment as not received?">Not received</button></form><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($duplicates): ?>
  <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-4 py-3">
    ⚠ This number has other open orders:
    <?php foreach ($duplicates as $d): ?><a href="<?= e(url('orders/' . $d['id'])) ?>" class="font-medium ml-1"><?= te($d['invoice']) ?></a> (<?= te(OrderStatus::label($d['status'])) ?>, <?= money($d['total']) ?>)<?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-4">
  <div class="lg:col-span-2 space-y-4">
    <div class="card">
      <div class="card-h"><h2>Products</h2></div>
      <table class="tbl">
        <thead><tr><th>Products</th><th class="text-right">Qty</th><th class="text-right">Price</th><th class="text-right">Total</th></tr></thead>
        <tbody>
        <?php foreach ($o['items'] as $it): ?>
          <tr><td><?= te($it['name']) ?><?php if ($it['sku']): ?><div class="text-xs text-slate-500"><?= te($it['sku']) ?></div><?php endif; ?></td>
            <td class="text-right num"><?= bn($it['qty']) ?></td><td class="text-right num"><?= money($it['price']) ?></td><td class="text-right num"><?= money($it['qty'] * $it['price']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <dl class="text-sm px-4 py-3 space-y-1 ml-auto max-w-xs">
        <div class="flex justify-between"><dt class="text-slate-500">Product price</dt><dd class="num"><?= money($o['subtotal']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">Delivery charge</dt><dd class="num"><?= money($o['delivery_charge']) ?></dd></div>
        <?php if ((float) $o['discount'] > 0): ?><div class="flex justify-between"><dt class="text-slate-500">Discount</dt><dd class="num">−<?= money($o['discount']) ?></dd></div><?php endif; ?>
        <div class="flex justify-between font-medium"><dt>Total</dt><dd class="num"><?= money($o['total']) ?></dd></div>
        <?php if ((float) $o['advance_paid'] > 0): ?><div class="flex justify-between"><dt class="text-slate-500">Advance</dt><dd class="num">−<?= money($o['advance_paid']) ?></dd></div><?php endif; ?>
        <div class="flex justify-between font-semibold text-emerald-700 text-base"><dt>COD</dt><dd class="num"><?= money($o['cod_amount']) ?></dd></div>
      </dl>
      <?php if ($o['note'] || $o['courier_note']): ?>
        <div class="px-4 pb-4 text-sm space-y-1">
          <?php if ($o['note']): ?><p><span class="text-slate-500">Note:</span> <?= te($o['note']) ?></p><?php endif; ?>
          <?php if ($o['courier_note']): ?><p><span class="text-slate-500">Courier note:</span> <?= te($o['courier_note']) ?></p><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-h"><h2>Courier & tracking</h2>
      </div>
      <?php $canBook = $editable && can('courier.book') && ($o['status'] === 'confirmed' || can('orders.confirm')) && (int) ($customer['is_blocked'] ?? 0) !== 1; ?>
      <?php if ($canBook && $couriers): ?>
        <form method="post" action="<?= e(url('courier/book')) ?>" class="card-b flex flex-wrap items-end gap-3">
          <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $o['id'] ?>"><input type="hidden" name="from" value="order"><?php if ($o['status'] !== 'confirmed'): ?><input type="hidden" name="confirm" value="1"><?php endif; ?>
          <div class="w-full sm:w-44"><label class="label" for="bookCourier">Which courier</label><select id="bookCourier" name="courier" class="input"><?php foreach ($couriers as $k => $d): ?><option value="<?= e($k) ?>" <?= $defaultCourier === $k ? 'selected' : '' ?>><?= te($d->label()) ?></option><?php endforeach; ?></select></div>
          <button class="btn btn-primary w-full sm:w-auto" data-confirm="COD <?= money($o['cod_amount']) ?>. Book this parcel with the courier?"><?php if ($o['status'] === 'confirmed'): ?>Book courier<?php else: ?>Confirm and book courier<?php endif; ?></button>
          <p class="hint !mt-0 w-full">Check the address, phone and COD amount before booking.</p>
        </form>
      <?php elseif ($canBook): ?>
        <p class="card-b text-sm text-slate-600">No courier is connected to this shop. <?php if (can('settings.manage')): ?><a href="<?= e(url('settings', ['tab' => 'couriers'])) ?>" class="font-medium underline">Add the courier API key</a><?php endif; ?></p>
      <?php elseif (!$shipments): ?>
        <p class="card-b text-sm text-slate-500">Not booked with a courier yet.</p>
      <?php endif; ?>
      <?php foreach ($shipments as $s): $url = Couriers::make($s['courier'], (int) $s['business_id'])->trackingUrl($s); ?>
        <div class="card-b border-b border-slate-100 grid sm:grid-cols-4 gap-3 text-sm">
          <div><div class="text-xs text-slate-500">Courier</div><div class="font-medium"><?= te(ucfirst($s['courier'])) ?></div></div>
          <div><div class="text-xs text-slate-500">Consignment</div><div class="num"><?= $url ? '<a target="_blank" rel="noopener" href="' . te($url) . '">' . te($s['consignment_id']) . '</a>' : te($s['consignment_id']) ?></div></div>
          <div><div class="text-xs text-slate-500">Status</div><div><?= te($s['courier_status'] ?? $s['status']) ?></div></div>
          <div><div class="text-xs text-slate-500">Charge / collected</div><div class="num"><?= money($s['charge']) ?> / <?= $s['cod_collected'] === null ? '—' : money($s['cod_collected']) ?></div></div>
          <?php if ($s['settlement_id']): ?><div class="sm:col-span-4 text-xs text-emerald-700">✓ Money received (payment #<?= bn($s['settlement_id']) ?>): <?= money($s['settled_amount']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($events): ?>
        <ol class="card-b space-y-2 text-sm">
          <?php foreach ($events as $ev): ?>
            <li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($ev['created_at'], true) ?></span><span><?= te($ev['courier_status'] ?? $ev['status']) ?> <span class="text-xs text-slate-400">(<?= te($ev['source']) ?>)</span></span></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>

    <?php if ($activity || $sms): ?>
    <div class="card">
      <div class="card-h"><h2>History</h2></div>
      <ul class="card-b space-y-2 text-sm">
        <?php foreach ($sms as $m): ?><li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($m['created_at'], true) ?></span><span class="whitespace-pre-line min-w-0"><b class="font-medium"><?= te(App\Services\OrderMessage::howLabel((string) $m['status'])) ?></b><?= $m['message'] !== '' ? ': ' . te($m['message']) : '' ?></span></li><?php endforeach; ?>
        <?php foreach ($activity as $a): $d = json_decode((string) $a['details'], true) ?: []; ?>
          <li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($a['created_at'], true) ?></span>
            <span><?= te($a['user_name'] ?? 'System') ?> — <?= te(match ($a['action']) { 'order.created' => 'Order created', 'order.updated' => 'Order edited', 'order.status' => 'Status: ' . OrderStatus::label($d['from'] ?? '') . ' → ' . OrderStatus::label($d['to'] ?? ''), 'order.booked' => 'Booked with courier (' . ($d['courier'] ?? '') . ')', default => $a['action'] }) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>

  <div class="space-y-4">
    <div class="card">
      <div class="card-h"><h2>Customer</h2><?php if ($customer): ?><a class="text-sm" href="<?= e(url('customers/' . $customer['id'])) ?>">Profile →</a><?php endif; ?></div>
      <div class="card-b text-sm space-y-2">
        <div class="font-medium text-base"><?= te($o['recipient_name']) ?> <?php if ($customer && (int) $customer['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">Blocked</span><?php endif; ?></div>
        <div class="num"><a href="tel:<?= e($o['recipient_phone']) ?>"><?= te($o['recipient_phone']) ?></a></div>
        <div class="text-slate-600"><?= te($o['recipient_address']) ?></div>
        <?php if (can('orders.confirm')): ?><div class="pt-1" data-msg="<?= e(json_encode(['phone' => $msg['phone'], 'tpl' => $msg['tpl'], 'vars' => $msg['vars']], JSON_UNESCAPED_UNICODE)) ?>" data-msg-url="<?= e(url('orders/' . $o['id'] . '/message')) ?>"><div class="flex gap-2">
              <a href="tel:<?= e($msg['phone']) ?>" class="btn btn-primary " data-msg-call><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.9v3a2 2 0 01-2.2 2 19.8 19.8 0 01-8.6-3 19.5 19.5 0 01-6-6 19.8 19.8 0 01-3.1-8.7A2 2 0 014.1 2h3a2 2 0 012 1.7c.1 1 .4 1.9.7 2.8a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.3-1.3a2 2 0 012.1-.4c.9.3 1.8.6 2.8.7a2 2 0 011.7 2z"/></svg> Call</a>
              <a href="<?= e($msg['wa']) ?>" target="_blank" rel="noopener" class="btn  !text-green-800 !border-green-700" data-msg-direct><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.500-.7-1.700-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.700 6.700 0 01-3.300-2.900c-.3-.4.300-.4.700-1.300.1-.2 0-.300 0-.4l-.8-1.800c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.300c-.2.300-.9.9-.9 2.200s1 2.500 1.100 2.700c.1.2 1.900 2.900 4.600 4 1.700.7 2.400.8 3.200.7.5-.1 1.500-.6 1.700-1.200.2-.6.2-1.100.2-1.200-.1-.1-.3-.2-.5-.300z"/></svg> WhatsApp</a>
              <button type="button" class="btn " data-msg-open>Message</button>
              </div><div class="text-xs text-slate-500 mt-1 empty:hidden" data-msg-last><?php if ($msg['last']): ?><?= te(App\Services\OrderMessage::howLabel((string) $msg['last']['status'])) ?>: <?= bn_date((string) $msg['last']['created_at'], true) ?><?php endif; ?></div></div><?php endif; ?>
        <?php foreach ($calls as $c): [$cl, $cc] = App\Services\AutoCall::describe($c); ?><div class="flex flex-wrap items-center gap-2 text-xs text-slate-500"><span class="badge <?= $cc ?>">Call: <?= te($cl) ?></span><?= bn_date((string) ($c['called_at'] ?? $c['due_at']), true) ?><?= $c['error'] ? ' · ' . te($c['error']) : '' ?></div><?php endforeach; ?>
        <?php if ($canCall && can('orders.confirm')): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/call')) ?>"><?= csrf_field() ?><button class="btn btn-sm" data-confirm="The customer will get an auto call now. Go ahead?">Auto call now</button></form><?php endif; ?>
        <?php if ($customer && $customer['block_reason']): ?><div class="text-rose-700 text-xs">Reason for blocking: <?= te($customer['block_reason']) ?></div><?php endif; ?>
      </div>
    </div>
    <?php if ($fraud): [$lvLabel, $lvClass, $lvAdvice] = FraudService::LEVELS[$fraud['level']]; ?>
    <div class="card">
      <div class="card-h"><h2>Fraud check</h2><a class="text-sm" href="<?= e(url('fraud', ['phone' => $o['recipient_phone']])) ?>">Check with courier →</a></div>
      <div class="card-b text-sm space-y-2">
        <div class="flex items-center gap-2"><span class="badge ring-1 <?= $lvClass ?>"><?= te($lvLabel) ?></span><?php if ($fraud['rate'] !== null): ?><span class="num"><?= bn($fraud['rate']) ?>% successful</span><?php endif; ?></div>
        <p class="text-slate-600">Delivered <?= bn($fraud['delivered']) ?> · Returned <?= bn($fraud['returned']) ?><?= $fraud['blocked_by'] ? ' · ' . bn($fraud['blocked_by']) . ' shop(s) blocked this number' : '' ?></p>
        <p class="text-xs text-slate-500"><?= te($lvAdvice) ?></p>
        <?php if ($customer && can('customers.block')): ?>
          <form method="post" action="<?= e(url('customers/' . $customer['id'] . '/block')) ?>" class="pt-1 flex gap-2">
            <?= csrf_field() ?>
            <?php if ((int) $customer['is_blocked'] === 1): ?>
              <input type="hidden" name="block" value="0"><button class="btn btn-sm">Unblock</button>
            <?php else: ?>
              <input type="hidden" name="block" value="1"><input name="reason" class="input !py-1 text-xs" placeholder="Reason (optional)"><button class="btn btn-sm btn-danger">Block</button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
<?= App\Core\View::partial('orders/_message', ['msgTpls' => $msgTpls, 'smsReady' => $smsReady]) ?>
