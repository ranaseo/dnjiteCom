<?php
use App\Services\OrderStatus;
$statusNote = [
    'new' => 'আমরা শিগগিরই ফোন করে অর্ডার কনফার্ম করব।', 'confirmed' => 'অর্ডার কনফার্ম হয়েছে, প্যাক হচ্ছে।', 'hold' => 'অর্ডারটি অপেক্ষায় আছে।',
    'booked' => 'কুরিয়ারে দেওয়া হয়েছে।', 'in_transit' => 'পণ্য পথে আছে।', 'delivered' => 'ডেলিভারি হয়ে গেছে। ধন্যবাদ!', 'cancelled' => 'অর্ডারটি বাতিল হয়েছে।',
][$o['status']] ?? '';
?>
<div class="max-w-xl mx-auto space-y-4">
  <?php if ($fresh && $o['status'] === 'new'): ?>
  <div class="card card-b text-center py-8">
    <div class="w-16 h-16 mx-auto rounded-full bg-green-100 text-green-700 grid place-items-center text-3xl">✓</div>
    <h1 class="text-xl font-semibold mt-3">ধন্যবাদ, অর্ডার পেয়েছি!</h1>
    <p class="text-slate-600 mt-1">অর্ডার নম্বর <b><?= e($o['invoice']) ?></b></p>
  </div>
  <?php else: ?>
  <h1 class="text-xl font-semibold">অর্ডার <?= e($o['invoice']) ?></h1>
  <?php endif; ?>
  <div class="card card-b space-y-2">
    <div class="flex justify-between"><span class="text-slate-500">অবস্থা</span><b><?= e(OrderStatus::label($o['status'])) ?></b></div>
    <?php if ($statusNote): ?><p class="text-sm text-slate-600"><?= e($statusNote) ?></p><?php endif; ?>
    <?php if ($ship && $ship['tracking_code'] && $ship['courier'] === 'steadfast'): ?><a class="text-sm text-brand" target="_blank" rel="noopener" href="https://steadfast.com.bd/t/<?= e($ship['tracking_code']) ?>">কুরিয়ারে ট্র্যাক করুন →</a><?php endif; ?>
  </div>
  <div class="card card-b text-sm space-y-1">
    <?php foreach ($items as $i): ?><div class="flex justify-between"><span><?= e($i['name']) ?> × <?= bn($i['qty']) ?></span><span><?= money($i['qty'] * $i['price']) ?></span></div><?php endforeach; ?>
    <div class="flex justify-between border-t border-slate-100 pt-1"><span>ডেলিভারি</span><span><?= money($o['delivery_charge']) ?></span></div>
    <div class="flex justify-between font-semibold"><span>মোট (ডেলিভারির সময় দেবেন)</span><span><?= money($o['cod_amount']) ?></span></div>
  </div>
  <div class="card card-b text-sm text-slate-600">ডেলিভারি: <?= e($o['recipient_name']) ?>, <?= e($o['recipient_phone']) ?><br><?= e($o['recipient_address']) ?></div>
  <a href="<?= e($link('/')) ?>" class="btn w-full">আরও কেনাকাটা করুন</a>
</div>
<?php if ($fresh): ?><script>window.__purchase=<?= json_encode(['id' => $o['invoice'], 'event_id' => 'dnjit-' . $o['id'] . '-placed', 'value' => (float) $o['total'], 'items' => array_map(fn($i) => ['name' => $i['name'], 'qty' => (int) $i['qty'], 'price' => (float) $i['price']], $items)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><?php endif; ?>
