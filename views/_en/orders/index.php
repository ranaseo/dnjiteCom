<?php
use App\Services\OrderService;
use App\Services\OrderStatus;

$tabs = ['' => 'All'] + OrderStatus::LABELS;
$all = array_sum($counts);
?>
<div class="flex flex-wrap items-center justify-between gap-3">
  <h1 class="text-xl font-semibold text-slate-900">Orders <span class="text-slate-400 font-normal text-base">(<?= bn($total) ?>)</span></h1>
  <div class="flex gap-2">
    <?php if (can('orders.edit')): ?><a href="<?= e(url('orders/create')) ?>" class="btn btn-primary">+ New order</a><?php endif; ?>
  </div>
</div>

<div class="flex gap-1 overflow-x-auto pb-1 bg-slate-100 rounded-xl p-1">
  <?php foreach ($tabs as $k => $label): $n = $k === '' ? $all : ($counts[$k] ?? 0); ?>
    <a href="<?= e(url('orders', array_filter(['status' => $k, 'q' => $filters['q']]))) ?>" class="tab <?= $filters['status'] === $k ? 'tab-on' : '' ?>"><?= te($label) ?> <span class="text-xs text-slate-400"><?= bn($n) ?></span></a>
  <?php endforeach; ?>
</div>

<form class="card card-b grid grid-cols-2 md:grid-cols-6 gap-3 items-end">
  <input type="hidden" name="status" value="<?= e($filters['status']) ?>">
  <div class="col-span-2"><label class="label">Search</label><input name="q" class="input" value="<?= e($filters['q']) ?>" placeholder="Invoice, name, phone, consignment"></div>
  <div><label class="label">Source</label>
    <select name="source" class="input"><option value="">All</option>
      <?php foreach (OrderService::SOURCES as $k => $v): ?><option value="<?= e($k) ?>" <?= $filters['source'] === $k ? 'selected' : '' ?>><?= te($v) ?></option><?php endforeach; ?>
    </select></div>
  <div><label class="label">From date</label><input type="date" name="from" class="input" value="<?= e($filters['from']) ?>"></div>
  <div><label class="label">To</label><input type="date" name="to" class="input" value="<?= e($filters['to']) ?>"></div>
  <div class="flex gap-2"><button class="btn btn-primary flex-1">Filter</button><a href="<?= e(url('orders')) ?>" class="btn">Reset</a></div>
</form>

<form method="post" action="<?= e(url('orders/bulk-status')) ?>" id="bulkForm" class="card">
  <?= csrf_field() ?>
  <div class="card-h flex-wrap">
    <div class="text-sm text-slate-600"><span id="selCount">0</span> selected</div>
    <div class="flex flex-wrap gap-2">
      <?php if (can('orders.confirm')): ?>
        <button name="status" value="confirmed" class="btn btn-sm" data-needs-selection>✓ Confirm</button>
        <button name="status" value="hold" class="btn btn-sm" data-needs-selection>Hold</button>
        <button name="status" value="cancelled" class="btn btn-sm btn-danger" data-needs-selection data-confirm="Cancel the selected orders?">Cancel</button>
      <?php endif; ?>
      <?php if ($couriers && can('orders.confirm')): ?>
        <span class="flex gap-1.5"><?php if (count($couriers) > 1): ?><select name="courier" class="input !w-auto !py-1 !text-xs" aria-label="Which courier"><?php foreach ($couriers as $k => $d): ?><option value="<?= e($k) ?>" <?= $defaultCourier === $k ? 'selected' : '' ?>><?= te($d->label()) ?></option><?php endforeach; ?></select><?php else: ?><input type="hidden" name="courier" value="<?= e((string) array_key_first($couriers)) ?>"><?php endif; ?><input type="hidden" name="from" value="orders">
        <button name="confirm" value="1" formaction="<?= e(url('courier/book')) ?>" class="btn btn-sm btn-primary" data-needs-selection data-confirm="The selected orders will be confirmed and booked with the courier now. Any order you already sent will be booked again. Book them?">Book courier</button></span>
      <?php endif; ?>
      <?php if (can('labels.print')): ?>
        <button type="button" class="btn btn-sm" data-needs-selection id="printSel">🖨 Labels/invoices</button>
      <?php endif; ?>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="tbl">
      <thead><tr>
        <th class="w-8"><input type="checkbox" id="checkAll" aria-label="Select all"></th>
        <th>Invoice</th><th>Customer</th><th>Address</th><th class="text-right">Total</th><th class="text-right">COD</th><th>Status</th><th>Courier</th><th>Time</th>
      </tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><input type="checkbox" name="ids[]" value="<?= (int) $o['id'] ?>" class="rowCheck" aria-label="Select <?= te($o['invoice']) ?>"></td>
          <td class="whitespace-nowrap"><a href="<?= e(url('orders/' . $o['id'])) ?>" class="font-medium"><?= te($o['invoice']) ?></a>
            <div class="text-xs text-slate-500"><?= te(OrderService::SOURCES[$o['source']] ?? $o['source']) ?></div>
            <?php if ($o['adv_status'] === 'pending'): ?><span class="badge bg-pink-100 text-pink-800" title="TrxID <?= te((string) $o['adv_trx']) ?>">Advance to verify</span><?php elseif ($o['adv_status'] === 'verified'): ?><span class="badge bg-green-100 text-green-800">Advance ✓</span><?php endif; ?>
            <?php if ($o['warning']): ?><span class="badge bg-amber-100 text-amber-800" title="<?= te($o['warning']) ?>">⚠ Repeat order</span><?php endif; ?></td>
          <td><?= te($o['recipient_name']) ?> <?php if ((int) $o['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">Blocked</span><?php endif; ?>
            <div class="text-xs text-slate-500 num"><a href="<?= e(url('fraud', ['phone' => $o['recipient_phone']])) ?>" class="text-slate-500" title="Fraud check"><?= te($o['recipient_phone']) ?></a></div>
            <?php if (can('orders.confirm')): $mg = $msgs[(int) $o['id']]; ?><div class="mt-1.5" data-msg="<?= e(json_encode(['phone' => $mg['phone'], 'tpl' => $mg['tpl'], 'vars' => $mg['vars']], JSON_UNESCAPED_UNICODE)) ?>" data-msg-url="<?= e(url('orders/' . $o['id'] . '/message')) ?>"><div class="flex gap-1.5">
              <a href="tel:<?= e($mg['phone']) ?>" class="btn btn-primary btn-sm" data-msg-call><svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.9v3a2 2 0 01-2.2 2 19.8 19.8 0 01-8.6-3 19.5 19.5 0 01-6-6 19.8 19.8 0 01-3.1-8.7A2 2 0 014.1 2h3a2 2 0 012 1.7c.1 1 .4 1.9.7 2.8a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.3-1.3a2 2 0 012.1-.4c.9.3 1.8.6 2.8.7a2 2 0 011.7 2z"/></svg> Call</a>
              <a href="<?= e($mg['wa']) ?>" target="_blank" rel="noopener" class="btn btn-sm !text-green-800 !border-green-700" data-msg-direct aria-label="WhatsApp" title="WhatsApp"><svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.500-.7-1.700-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.700 6.700 0 01-3.300-2.900c-.3-.4.300-.4.700-1.300.1-.2 0-.300 0-.4l-.8-1.800c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.300c-.2.300-.9.9-.9 2.200s1 2.500 1.100 2.700c.1.2 1.900 2.900 4.600 4 1.700.7 2.400.8 3.200.7.5-.1 1.500-.6 1.700-1.200.2-.6.2-1.100.2-1.200-.1-.1-.3-.2-.5-.300z"/></svg> <span class="hidden 2xl:inline">WhatsApp</span></a>
              <button type="button" class="btn btn-sm" data-msg-open>Message</button>
              </div><div class="text-xs text-slate-500 mt-1 empty:hidden" data-msg-last><?php if ($mg['last']): ?><?= te(App\Services\OrderMessage::howLabel((string) $mg['last']['status'])) ?>: <?= bn_date((string) $mg['last']['created_at'], true) ?><?php endif; ?></div></div><?php endif; ?></td>
          <td class="text-slate-600 max-w-64"><div class="line-clamp-2"><?= te($o['recipient_address']) ?></div></td>
          <td class="text-right num"><?= money($o['total']) ?></td>
          <td class="text-right num font-medium"><?= money($o['cod_amount']) ?></td>
          <td><?= status_badge($o['status']) ?><?php if (isset($calls[(int) $o['id']])): [$cl, $cc] = App\Services\AutoCall::describe($calls[(int) $o['id']]); ?><div class="mt-1"><span class="badge <?= $cc ?>" title="Auto call">Call: <?= te($cl) ?></span></div><?php endif; ?></td>
          <td class="text-xs whitespace-nowrap"><?= $o['courier'] ? te(ucfirst($o['courier'])) . '<div class="text-slate-500 num">' . te($o['consignment_id']) . '</div>' : '<span class="text-slate-400">—</span>' ?></td>
          <td class="text-xs text-slate-500 whitespace-nowrap"><?= bn_date($o['created_at'], true) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$orders): ?><tr><td colspan="9" class="text-center text-slate-500 py-10">No orders found</td></tr><?php endif; ?>
      </tbody>
    </table>
  </div>
  <?php if ($pages > 1): ?>
    <div class="flex items-center justify-between px-4 py-3 text-sm">
      <span class="text-slate-500">Page <?= bn($page) ?> / <?= bn($pages) ?></span>
      <div class="flex gap-2">
        <?php if ($page > 1): ?><a class="btn btn-sm" href="<?= e(url('orders', array_filter($filters) + ['page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
        <?php if ($page < $pages): ?><a class="btn btn-sm" href="<?= e(url('orders', array_filter($filters) + ['page' => $page + 1])) ?>">Next →</a><?php endif; ?>
      </div>
    </div>
  <?php endif; ?>
</form>
<?= App\Core\View::partial('orders/_message', ['msgTpls' => $msgTpls, 'smsReady' => $smsReady]) ?>
<script>window.LABEL_URL = <?= json_encode(url('labels')) ?>;</script>
