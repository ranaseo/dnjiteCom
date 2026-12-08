<?php
use App\Services\ReturnService;
?>
<div>
  <h1 class="text-xl font-semibold text-slate-900">রিটার্ন</h1>
  <p class="text-sm text-slate-500">কুরিয়ার রিটার্ন বা আংশিক ডেলিভারি দেখালে এখানে আসে। পণ্য হাতে পেয়ে গুনে "গ্রহণ" করলে তবেই ভালো পণ্য স্টকে ফেরে।</p>
</div>

<div class="grid grid-cols-3 gap-3">
  <div class="stat"><div class="k">গত ৩০ দিনে রিটার্ন</div><div class="v"><?= bn((int) $summary['n']) ?></div></div>
  <div class="stat"><div class="k">রিটার্ন চার্জ (৩০ দিন)</div><div class="v"><?= money($summary['charge']) ?></div></div>
  <div class="stat"><div class="k">নষ্ট/হারানো পণ্য (৩০ দিন)</div><div class="v"><?= bn((int) $summary['damaged']) ?></div></div>
</div>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach (ReturnService::STATUSES as $k => $label): ?>
    <a href="<?= e(url('returns', ['status' => $k])) ?>" class="tab <?= $status === $k ? 'tab-on' : '' ?>"><?= e($label) ?> <span class="text-xs text-slate-400"><?= bn($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<?php if (!$rows): ?><div class="card card-b text-center text-slate-500 py-8">কিছু নেই</div><?php endif; ?>

<div class="space-y-3">
<?php foreach ($rows as $r): $its = $items[$r['order_id']] ?? []; ?>
  <div class="card">
    <div class="card-h">
      <div>
        <a href="<?= e(url('orders/' . $r['order_id'])) ?>" class="font-semibold"><?= e($r['invoice']) ?></a>
        <span class="text-sm text-slate-500">· <?= e($r['recipient_name']) ?> · <?= e($r['recipient_phone']) ?></span>
        <div class="text-xs text-slate-500 mt-0.5">
          <?= e(ucfirst((string) $r['courier'])) ?> <?= $r['consignment_id'] ? '#' . e($r['consignment_id']) : '' ?>
          <?= $r['order_status'] === 'partial' ? ' · <span class="text-amber-700">আংশিক ডেলিভারি</span>' : '' ?>
          <?= $r['reason'] ? ' · কারণ: ' . e($r['reason']) : '' ?>
          · রিটার্ন চার্জ <?= money($r['return_charge']) ?>
        </div>
      </div>
      <div class="text-xs text-slate-500 text-right">
        <?= e(bn_date((string) $r['created_at'], true)) ?>
        <?php if ($r['status'] === 'received'): ?><div class="text-green-700">গ্রহণ: <?= e(bn_date((string) $r['received_at'], true)) ?><?= $r['received_by_name'] ? ' · ' . e($r['received_by_name']) : '' ?></div><?php endif; ?>
      </div>
    </div>
    <?php if ($r['status'] === 'pending' && can('products.manage')): ?>
    <form method="post" action="<?= e(url('returns/' . $r['id'] . '/receive')) ?>" class="card-b space-y-3">
      <?= csrf_field() ?>
      <table class="tbl">
        <tr><th>পণ্য</th><th class="text-right">পাঠানো</th><th class="text-right">ভালো অবস্থায় ফেরত</th></tr>
        <?php foreach ($its as $i): ?>
        <tr><td><?= e($i['name']) ?><?= $i['product_id'] ? '' : ' <span class="text-xs text-slate-400">(স্টকের পণ্য নয়)</span>' ?></td>
          <td class="text-right num"><?= bn($i['qty']) ?></td>
          <td class="text-right"><input type="number" name="good[<?= (int) $i['id'] ?>]" value="<?= (int) $i['qty'] ?>" min="0" max="<?= (int) $i['qty'] ?>" class="input !w-auto w-24 text-right"></td></tr>
        <?php endforeach; ?>
      </table>
      <div class="flex flex-wrap gap-2 items-end">
        <div class="flex-1 min-w-56"><label class="label">নোট (ঐচ্ছিক)</label><input name="note" class="input" placeholder="যেমন: প্যাকেট ছেঁড়া, ১টা নষ্ট"></div>
        <button class="btn btn-primary">পণ্য হাতে পেয়েছি — গ্রহণ করুন</button>
      </div>
      <p class="hint">আংশিক ডেলিভারিতে যতগুলো আসলে ফেরত এসেছে শুধু ততগুলো লিখুন। নষ্ট বা না আসা পণ্য স্টকে যোগ হবে না, আলাদা গোনা থাকবে।</p>
    </form>
    <?php elseif ($r['status'] === 'received'): ?>
    <div class="card-b text-sm">স্টকে যোগ: <b><?= bn((int) $r['restocked_qty']) ?></b>টা · নষ্ট/হারানো: <b class="<?= (int) $r['damaged_qty'] > 0 ? 'text-rose-700' : '' ?>"><?= bn((int) $r['damaged_qty']) ?></b>টা<?= $r['note'] ? ' · ' . e($r['note']) : '' ?></div>
    <?php endif; ?>
  </div>
<?php endforeach; ?>
</div>
