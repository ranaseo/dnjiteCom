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
    <div class="flex items-center gap-3"><h1 class="text-xl font-semibold text-slate-900"><?= e($o['invoice']) ?></h1><?= status_badge($o['status']) ?></div>
    <p class="text-sm text-slate-500 mt-1"><?= e(OrderService::SOURCES[$o['source']] ?? $o['source']) ?> · <?= bn_date($o['created_at'], true) ?></p>
  </div>
  <div class="flex flex-wrap gap-2">
    <?php if ($editable && can('orders.edit')): ?><a href="<?= e(url('orders/' . $o['id'] . '/edit')) ?>" class="btn">এডিট</a><?php endif; ?>
    <?php if (can('labels.print')): ?><a href="<?= e(url('labels', ['orders' => $o['id']])) ?>" target="_blank" class="btn">🖨 লেবেল</a><?php endif; ?>
    <?php if (can('orders.confirm')): foreach ($next as $to): ?>
      <form method="post" action="<?= e(url('orders/' . $o['id'] . '/status')) ?>">
        <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($to) ?>">
        <button class="btn <?= $to === 'confirmed' ? 'btn-primary' : ($to === 'cancelled' || $to === 'returned' ? 'btn-danger' : '') ?>" <?= in_array($to, ['cancelled', 'returned', 'delivered', 'partial'], true) ? 'data-confirm="অর্ডারটি &quot;' . e(OrderStatus::label($to)) . '&quot; করবেন?"' : '' ?>><?= e($to === 'new' ? 'আবার নতুনে' : OrderStatus::action($to)) ?></button>
      </form>
    <?php endforeach; endif; ?>
  </div>
</div>

<?php if ($o['warning']): ?>
  <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-4 py-3">⚠ <?= e($o['warning']) ?></div>
<?php endif; ?>
<?php if ($o['adv_status']): $advTone = ['pending' => 'bg-pink-50 border-pink-200 text-pink-900', 'verified' => 'bg-green-50 border-green-200 text-green-900', 'rejected' => 'bg-slate-50 border-slate-200 text-slate-700'][$o['adv_status']] ?? ''; ?>
  <div class="rounded-lg border px-4 py-3 text-sm flex flex-wrap items-center gap-3 <?= $advTone ?>">
    <div><b>অগ্রিম <?= money($o['adv_amount']) ?></b> · <?= e($o['adv_method'] === 'bkash' ? 'bKash' : 'Nagad') ?> · TrxID <span class="font-mono select-all"><?= e((string) $o['adv_trx']) ?></span><?= $o['adv_sender'] ? ' · পাঠিয়েছে ' . e($o['adv_sender']) : '' ?> — <?= e(App\Services\CheckoutRules::ADV_STATUSES[$o['adv_status']] ?? $o['adv_status']) ?></div>
    <?php if (can('orders.confirm') && in_array($o['status'], ['new', 'confirmed', 'hold'], true)): ?>
      <div class="ml-auto flex gap-2">
        <?php if ($o['adv_status'] !== 'verified'): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/advance')) ?>"><?= csrf_field() ?><input type="hidden" name="verified" value="1"><button class="btn btn-sm btn-primary" data-confirm="bKash/Nagad অ্যাপে TrxID মিলিয়েছেন? যাচাই করলে COD থেকে এই টাকা কমবে।">যাচাই হয়েছে</button></form><?php endif; ?>
        <?php if ($o['adv_status'] !== 'rejected'): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/advance')) ?>"><?= csrf_field() ?><input type="hidden" name="verified" value="0"><button class="btn btn-sm" data-confirm="এই পেমেন্ট পাওয়া যায়নি হিসেবে চিহ্নিত করবেন?">পাওয়া যায়নি</button></form><?php endif; ?>
      </div>
    <?php endif; ?>
  </div>
<?php endif; ?>

<?php if ($duplicates): ?>
  <div class="rounded-lg bg-amber-50 border border-amber-200 text-amber-900 text-sm px-4 py-3">
    ⚠ একই নম্বরে আরও খোলা অর্ডার আছে:
    <?php foreach ($duplicates as $d): ?><a href="<?= e(url('orders/' . $d['id'])) ?>" class="font-medium ml-1"><?= e($d['invoice']) ?></a> (<?= e(OrderStatus::label($d['status'])) ?>, <?= money($d['total']) ?>)<?php endforeach; ?>
  </div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-4">
  <div class="lg:col-span-2 space-y-4">
    <div class="card">
      <div class="card-h"><h2>পণ্য</h2></div>
      <table class="tbl">
        <thead><tr><th>পণ্য</th><th class="text-right">পরিমাণ</th><th class="text-right">দাম</th><th class="text-right">মোট</th></tr></thead>
        <tbody>
        <?php foreach ($o['items'] as $it): ?>
          <tr><td><?= e($it['name']) ?><?php if ($it['sku']): ?><div class="text-xs text-slate-500"><?= e($it['sku']) ?></div><?php endif; ?></td>
            <td class="text-right num"><?= bn($it['qty']) ?></td><td class="text-right num"><?= money($it['price']) ?></td><td class="text-right num"><?= money($it['qty'] * $it['price']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <dl class="text-sm px-4 py-3 space-y-1 ml-auto max-w-xs">
        <div class="flex justify-between"><dt class="text-slate-500">পণ্যের দাম</dt><dd class="num"><?= money($o['subtotal']) ?></dd></div>
        <div class="flex justify-between"><dt class="text-slate-500">ডেলিভারি চার্জ</dt><dd class="num"><?= money($o['delivery_charge']) ?></dd></div>
        <?php if ((float) $o['discount'] > 0): ?><div class="flex justify-between"><dt class="text-slate-500">ছাড়</dt><dd class="num">−<?= money($o['discount']) ?></dd></div><?php endif; ?>
        <div class="flex justify-between font-medium"><dt>মোট</dt><dd class="num"><?= money($o['total']) ?></dd></div>
        <?php if ((float) $o['advance_paid'] > 0): ?><div class="flex justify-between"><dt class="text-slate-500">অগ্রিম</dt><dd class="num">−<?= money($o['advance_paid']) ?></dd></div><?php endif; ?>
        <div class="flex justify-between font-semibold text-emerald-700 text-base"><dt>COD</dt><dd class="num"><?= money($o['cod_amount']) ?></dd></div>
      </dl>
      <?php if ($o['note'] || $o['courier_note']): ?>
        <div class="px-4 pb-4 text-sm space-y-1">
          <?php if ($o['note']): ?><p><span class="text-slate-500">নোট:</span> <?= e($o['note']) ?></p><?php endif; ?>
          <?php if ($o['courier_note']): ?><p><span class="text-slate-500">কুরিয়ার নোট:</span> <?= e($o['courier_note']) ?></p><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <div class="card">
      <div class="card-h"><h2>কুরিয়ার ও ট্র্যাকিং</h2>
        <?php if ($o['status'] === 'confirmed' && can('courier.book') && $couriers): ?>
          <form method="post" action="<?= e(url('courier/book')) ?>" class="flex gap-2">
            <?= csrf_field() ?><input type="hidden" name="ids[]" value="<?= (int) $o['id'] ?>">
            <select name="courier" class="input !py-1 !w-auto"><?php foreach ($couriers as $k => $d): ?><option value="<?= e($k) ?>"><?= e($d->label()) ?></option><?php endforeach; ?></select>
            <button class="btn btn-primary btn-sm">বুক করুন</button>
          </form>
        <?php endif; ?>
      </div>
      <?php if (!$shipments): ?>
        <p class="card-b text-sm text-slate-500"><?= $o['status'] === 'confirmed' ? ($couriers ? 'এখনো কুরিয়ারে বুক হয়নি।' : 'কুরিয়ার বুক করতে আগে সেটিংসে API কী দিন।') : 'কনফার্ম হলে কুরিয়ারে বুক করা যাবে।' ?></p>
      <?php endif; ?>
      <?php foreach ($shipments as $s): $url = Couriers::make($s['courier'], (int) $s['business_id'])->trackingUrl($s); ?>
        <div class="card-b border-b border-slate-100 grid sm:grid-cols-4 gap-3 text-sm">
          <div><div class="text-xs text-slate-500">কুরিয়ার</div><div class="font-medium"><?= e(ucfirst($s['courier'])) ?></div></div>
          <div><div class="text-xs text-slate-500">কনসাইনমেন্ট</div><div class="num"><?= $url ? '<a target="_blank" rel="noopener" href="' . e($url) . '">' . e($s['consignment_id']) . '</a>' : e($s['consignment_id']) ?></div></div>
          <div><div class="text-xs text-slate-500">অবস্থা</div><div><?= e($s['courier_status'] ?? $s['status']) ?></div></div>
          <div><div class="text-xs text-slate-500">চার্জ / আদায়</div><div class="num"><?= money($s['charge']) ?> / <?= $s['cod_collected'] === null ? '—' : money($s['cod_collected']) ?></div></div>
          <?php if ($s['settlement_id']): ?><div class="sm:col-span-4 text-xs text-emerald-700">✓ টাকা পাওয়া গেছে (পেমেন্ট #<?= bn($s['settlement_id']) ?>): <?= money($s['settled_amount']) ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
      <?php if ($events): ?>
        <ol class="card-b space-y-2 text-sm">
          <?php foreach ($events as $ev): ?>
            <li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($ev['created_at'], true) ?></span><span><?= e($ev['courier_status'] ?? $ev['status']) ?> <span class="text-xs text-slate-400">(<?= e($ev['source']) ?>)</span></span></li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </div>

    <?php if ($activity || $sms): ?>
    <div class="card">
      <div class="card-h"><h2>ইতিহাস</h2></div>
      <ul class="card-b space-y-2 text-sm">
        <?php foreach ($sms as $m): ?><li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($m['created_at'], true) ?></span><span>SMS (<?= e($m['status']) ?>): <?= e($m['message']) ?></span></li><?php endforeach; ?>
        <?php foreach ($activity as $a): $d = json_decode((string) $a['details'], true) ?: []; ?>
          <li class="flex gap-3"><span class="text-xs text-slate-500 w-32 shrink-0"><?= bn_date($a['created_at'], true) ?></span>
            <span><?= e($a['user_name'] ?? 'সিস্টেম') ?> — <?= e(match ($a['action']) { 'order.created' => 'অর্ডার তৈরি', 'order.updated' => 'অর্ডার এডিট', 'order.status' => 'অবস্থা: ' . OrderStatus::label($d['from'] ?? '') . ' → ' . OrderStatus::label($d['to'] ?? ''), 'order.booked' => 'কুরিয়ারে বুক (' . ($d['courier'] ?? '') . ')', default => $a['action'] }) ?></span></li>
        <?php endforeach; ?>
      </ul>
    </div>
    <?php endif; ?>
  </div>

  <div class="space-y-4">
    <div class="card">
      <div class="card-h"><h2>গ্রাহক</h2><?php if ($customer): ?><a class="text-sm" href="<?= e(url('customers/' . $customer['id'])) ?>">প্রোফাইল →</a><?php endif; ?></div>
      <div class="card-b text-sm space-y-2">
        <div class="font-medium text-base"><?= e($o['recipient_name']) ?> <?php if ($customer && (int) $customer['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">ব্লকড</span><?php endif; ?></div>
        <div class="num"><a href="tel:<?= e($o['recipient_phone']) ?>"><?= e($o['recipient_phone']) ?></a></div>
        <div class="text-slate-600"><?= e($o['recipient_address']) ?></div>
        <?php foreach ($calls as $c): [$cl, $cc] = App\Services\AutoCall::describe($c); ?><div class="flex flex-wrap items-center gap-2 text-xs text-slate-500"><span class="badge <?= $cc ?>">কল: <?= e($cl) ?></span><?= bn_date((string) ($c['called_at'] ?? $c['due_at']), true) ?><?= $c['error'] ? ' · ' . e($c['error']) : '' ?></div><?php endforeach; ?>
        <?php if ($canCall && can('orders.confirm')): ?><form method="post" action="<?= e(url('orders/' . $o['id'] . '/call')) ?>"><?= csrf_field() ?><button class="btn btn-sm" data-confirm="গ্রাহকের কাছে এখনই অটো কল যাবে। দেবেন?">অটো কল দিন</button></form><?php endif; ?>
        <?php if ($customer && $customer['block_reason']): ?><div class="text-rose-700 text-xs">ব্লকের কারণ: <?= e($customer['block_reason']) ?></div><?php endif; ?>
      </div>
    </div>
    <?php if ($fraud): [$lvLabel, $lvClass, $lvAdvice] = FraudService::LEVELS[$fraud['level']]; ?>
    <div class="card">
      <div class="card-h"><h2>ফ্রড চেক</h2><a class="text-sm" href="<?= e(url('fraud', ['phone' => $o['recipient_phone']])) ?>">কুরিয়ার থেকে চেক →</a></div>
      <div class="card-b text-sm space-y-2">
        <div class="flex items-center gap-2"><span class="badge ring-1 <?= $lvClass ?>"><?= e($lvLabel) ?></span><?php if ($fraud['rate'] !== null): ?><span class="num"><?= bn($fraud['rate']) ?>% সফল</span><?php endif; ?></div>
        <p class="text-slate-600">ডেলিভারড <?= bn($fraud['delivered']) ?> · রিটার্ন <?= bn($fraud['returned']) ?><?= $fraud['blocked_by'] ? ' · ' . bn($fraud['blocked_by']) . 'টা দোকান ব্লক করেছে' : '' ?></p>
        <p class="text-xs text-slate-500"><?= e($lvAdvice) ?></p>
        <?php if ($customer && can('customers.block')): ?>
          <form method="post" action="<?= e(url('customers/' . $customer['id'] . '/block')) ?>" class="pt-1 flex gap-2">
            <?= csrf_field() ?>
            <?php if ((int) $customer['is_blocked'] === 1): ?>
              <input type="hidden" name="block" value="0"><button class="btn btn-sm">ব্লক তুলে নিন</button>
            <?php else: ?>
              <input type="hidden" name="block" value="1"><input name="reason" class="input !py-1 text-xs" placeholder="কারণ (ঐচ্ছিক)"><button class="btn btn-sm btn-danger">ব্লক</button>
            <?php endif; ?>
          </form>
        <?php endif; ?>
      </div>
    </div>
    <?php endif; ?>
  </div>
</div>
