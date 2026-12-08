<?php
/** @var array $p @var callable $link */
$img = App\Controllers\StorefrontController::firstImage($p['images']);
$href = $link('p/' . rawurlencode((string) ($p['slug'] ?: $p['id'])));
$off = (float) $p['compare_price'] > (float) $p['sale_price'] ? (int) round(100 - (float) $p['sale_price'] * 100 / (float) $p['compare_price']) : 0;
$soldOut = ($s['store_block_out_of_stock'] ?? '0') === '1' && (int) $p['stock'] <= 0;
?>
<div class="card overflow-hidden flex flex-col group">
  <a href="<?= e($href) ?>" class="block relative aspect-square bg-slate-100 overflow-hidden">
    <?php if ($img): ?><img src="<?= e($img) ?>" alt="<?= e($p['name']) ?>" loading="lazy" class="w-full h-full object-cover transition-transform group-hover:scale-105"><?php else: ?><div class="w-full h-full grid place-items-center text-slate-300 text-4xl">🛍</div><?php endif; ?>
    <?php if ($off > 0): ?><span class="absolute top-2 left-2 badge bg-rose-600 text-white"><?= bn($off) ?>% ছাড়</span><?php endif; ?>
  </a>
  <div class="p-3 flex flex-col gap-2 flex-1">
    <a href="<?= e($href) ?>" class="text-sm text-slate-800 line-clamp-2 min-h-10"><?= e($p['name']) ?></a>
    <div class="mt-auto flex items-baseline gap-2">
      <span class="font-semibold text-brand"><?= money($p['sale_price']) ?></span>
      <?php if ($off > 0): ?><span class="text-xs text-slate-400 line-through"><?= money($p['compare_price']) ?></span><?php endif; ?>
    </div>
    <?php if ($soldOut): ?>
      <button class="btn w-full" disabled>স্টক শেষ</button>
    <?php else: ?>
      <button class="btn btn-brand w-full" data-add="<?= (int) $p['id'] ?>" data-name="<?= e($p['name']) ?>" data-price="<?= e((string) $p['sale_price']) ?>">কার্টে নিন</button>
    <?php endif; ?>
  </div>
</div>
