<?php
/** @var array $p @var array $images */
$off = (float) $p['compare_price'] > (float) $p['sale_price'] ? (int) round(100 - (float) $p['sale_price'] * 100 / (float) $p['compare_price']) : 0;
$soldOut = $s['store_block_out_of_stock'] === '1' && (int) $p['stock'] <= 0;
$ld = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $p['name'], 'image' => $images, 'sku' => $p['sku'] ?: (string) $p['id'],
    'description' => mb_substr(trim((string) $p['description']), 0, 500),
    'offers' => ['@type' => 'Offer', 'priceCurrency' => 'BDT', 'price' => (float) $p['sale_price'], 'availability' => $soldOut ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock', 'url' => $canonical]];
?>
<nav class="text-sm text-slate-500 mb-4"><a href="<?= e($link('/')) ?>">হোম</a><?php if ($cat): ?> / <a href="<?= e($link('c/' . rawurlencode($cat['slug']))) ?>"><?= e($cat['name']) ?></a><?php endif; ?></nav>
<div class="grid md:grid-cols-2 gap-6">
  <div>
    <div class="card overflow-hidden aspect-square bg-slate-100">
      <?php if ($images): ?><img id="mainImg" src="<?= e($images[0]) ?>" alt="<?= e($p['name']) ?>" class="w-full h-full object-cover"><?php else: ?><div class="w-full h-full grid place-items-center text-6xl text-slate-300">🛍</div><?php endif; ?>
    </div>
    <?php if (count($images) > 1): ?>
    <div class="flex gap-2 mt-2 overflow-x-auto"><?php foreach ($images as $im): ?><button type="button" class="w-16 h-16 rounded-lg overflow-hidden border border-slate-200 shrink-0" onclick="document.getElementById('mainImg').src='<?= e($im) ?>'"><img src="<?= e($im) ?>" alt="" class="w-full h-full object-cover" loading="lazy"></button><?php endforeach; ?></div>
    <?php endif; ?>
  </div>
  <div class="space-y-4">
    <h1 class="text-2xl font-semibold text-slate-900"><?= e($p['name']) ?></h1>
    <div class="flex items-baseline gap-3">
      <span class="text-3xl font-bold text-brand"><?= money($p['sale_price']) ?></span>
      <?php if ($off > 0): ?><span class="text-lg text-slate-400 line-through"><?= money($p['compare_price']) ?></span><span class="badge bg-rose-600 text-white"><?= bn($off) ?>% ছাড়</span><?php endif; ?>
    </div>
    <?php if ($soldOut): ?>
      <div class="badge bg-slate-200 text-slate-700">স্টক শেষ</div>
    <?php else: ?>
    <div class="flex items-center gap-2">
      <div class="flex items-center border border-slate-300 rounded-lg"><button type="button" class="px-3 py-2" data-qty-minus>−</button><input type="number" min="1" max="50" value="1" data-qty class="w-14 text-center border-0 py-2 bg-transparent" aria-label="পরিমাণ"><button type="button" class="px-3 py-2" data-qty-plus>+</button></div>
      <button class="btn flex-1" data-add="<?= (int) $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e((string) $p['sale_price']) ?>" data-with-qty>কার্টে নিন</button>
    </div>
    <button class="btn btn-brand w-full !py-3 text-base" data-buy-now="<?= (int) $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e((string) $p['sale_price']) ?>">এখনই অর্ডার করুন</button>
    <?php endif; ?>
    <p class="text-sm text-slate-500"><?= e($s['store_checkout_note']) ?></p>
    <?php if ($s['store_phone']): ?><p class="text-sm">ফোনে অর্ডার: <a href="tel:<?= e($s['store_phone']) ?>" class="font-semibold text-brand"><?= e($s['store_phone']) ?></a></p><?php endif; ?>
    <?php if (trim((string) $p['description']) !== ''): ?>
      <div class="card card-b text-sm leading-relaxed text-slate-700"><?= nl2br(e((string) $p['description'])) ?></div>
    <?php endif; ?>
  </div>
</div>
<?php if ($related): ?>
<section class="mt-10"><h2 class="text-lg font-semibold mb-3">আরও দেখুন</h2>
<div class="grid grid-cols-2 sm:grid-cols-4 gap-3"><?php foreach ($related as $rp): $p0 = $p; $p = $rp; include __DIR__ . '/_card.php'; $p = $p0; endforeach; ?></div></section>
<?php endif; ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<script>window.__viewItem=<?= json_encode(['id' => (string) $p['id'], 'name' => $p['name'], 'price' => (float) $p['sale_price']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
