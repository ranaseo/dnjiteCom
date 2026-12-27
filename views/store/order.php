<?php
use App\Services\OrderStatus;
$statusNote = [
    'new' => 'আমরা শিগগিরই ফোন করে অর্ডার কনফার্ম করব।', 'confirmed' => 'অর্ডার কনফার্ম হয়েছে, প্যাক হচ্ছে।', 'hold' => 'অর্ডারটি অপেক্ষায় আছে।',
    'booked' => 'কুরিয়ারে দেওয়া হয়েছে।', 'in_transit' => 'পণ্য পথে আছে।', 'delivered' => 'ডেলিভারি হয়ে গেছে। ধন্যবাদ!', 'cancelled' => 'অর্ডারটি বাতিল হয়েছে।',
][$o['status']] ?? '';
?>
<div class="max-w-xl mx-auto space-y-4" data-clarity-mask="true">
  <?php if ($fresh && $o['status'] === 'new'): ?>
  <div class="card card-b text-center py-8">
    <div class="w-16 h-16 mx-auto rounded-full bg-green-100 text-green-700 grid place-items-center text-3xl">✓</div>
    <h1 class="text-xl font-semibold mt-3"><?= e($thanksTitle) ?></h1>
    <p class="text-slate-600 mt-1"><?= e($thanksText) ?></p>
    <p class="text-slate-600 mt-1">অর্ডার নম্বর <b><?= e($o['invoice']) ?></b></p>
  </div>
  <?php if ($thanksSpecial !== ''): ?><div class="card card-b bg-amber-50 border-amber-200 text-amber-900 text-sm whitespace-pre-line"><?= e($thanksSpecial) ?></div><?php endif; ?>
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
    <?php if ((float) $o['discount'] >= 1): ?><div class="flex justify-between text-green-700"><span>ছাড়<?= $o['coupon_code'] ? ' (' . e($o['coupon_code']) . ')' : '' ?></span><span>−<?= money($o['discount']) ?></span></div><?php endif; ?>
    <div class="flex justify-between border-t border-slate-100 pt-1"><span>ডেলিভারি</span><span><?= money($o['delivery_charge']) ?></span></div>
    <div class="flex justify-between font-semibold"><span>মোট (ডেলিভারির সময় দেবেন)</span><span><?= money($o['cod_amount']) ?></span></div>
  </div>
  <?php if ($o['adv_status']): ?>
  <div class="card card-b text-sm"><span class="text-slate-500">অগ্রিম:</span> <?= money($o['adv_amount']) ?> · <?= e($o['adv_method'] === 'bkash' ? 'bKash' : 'Nagad') ?> · TrxID <span class="font-mono"><?= e($o['adv_trx']) ?></span> — <b><?= e(App\Services\CheckoutRules::ADV_STATUSES[$o['adv_status']] ?? $o['adv_status']) ?></b></div>
  <?php endif; ?>
  <div class="card card-b text-sm text-slate-600">ডেলিভারি: <?= e($o['recipient_name']) ?>, <?= e($o['recipient_phone']) ?><br><?= e($o['recipient_address']) ?></div>
  <?php if ($againUrl && $fresh): ?>
  <div class="card card-b text-center space-y-2 border-brand">
    <?php if ($s['store_again_title']): ?><div class="font-semibold"><?= e($s['store_again_title']) ?></div><?php endif; ?>
    <?php if ($s['store_again_text']): ?><p class="text-sm text-slate-600"><?= e($s['store_again_text']) ?></p><?php endif; ?>
    <a href="<?= e($againUrl . (str_contains($againUrl, '?') ? '&' : '?') . 'again=' . rawurlencode((string) $o['public_token'])) ?>" class="btn btn-brand w-full"><?= e($s['store_again_button'] ?: 'আরেকটি অর্ডার করুন') ?></a>
  </div>
  <?php endif; ?>
  <a href="<?= e($link('/')) ?>" class="btn w-full">আরও কেনাকাটা করুন</a>
</div>
<?php if ($fresh): ?><script>window.__purchase=<?= json_encode(['id' => $o['invoice'], 'event_id' => 'dnjit-' . $o['id'] . '-placed', 'value' => (float) $o['total'], 'landing' => (bool) $o['landing_id'], 'items' => array_map(fn($i) => ['name' => $i['name'], 'qty' => (int) $i['qty'], 'price' => (float) $i['price']], $items)], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script><?php endif; ?>
