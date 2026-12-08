<?php /** @var array $banners @var array $featured @var array $products */ ?>
<?php if ($banners): ?>
<div class="relative rounded-2xl overflow-hidden mb-6" data-slider>
  <?php foreach ($banners as $i => $bn): ?>
    <a href="<?= e($bn['link'] ?: '#') ?>" class="<?= $i ? 'hidden' : 'block' ?>" data-slide>
      <img src="<?= e($bn['image']) ?>" alt="<?= e($bn['title'] ?? '') ?>" class="w-full aspect-[16/6] object-cover" <?= $i ? 'loading="lazy"' : '' ?>>
    </a>
  <?php endforeach; ?>
  <?php if (count($banners) > 1): ?><div class="absolute bottom-3 inset-x-0 flex justify-center gap-1.5"><?php foreach ($banners as $i => $_): ?><button class="w-2.5 h-2.5 rounded-full bg-white/70" data-dot="<?= $i ?>" aria-label="ব্যানার <?= $i + 1 ?>"></button><?php endforeach; ?></div><?php endif; ?>
</div>
<?php elseif ($s['store_tagline']): ?>
<div class="rounded-2xl bg-brand text-white px-6 py-10 mb-6">
  <h1 class="text-2xl sm:text-3xl font-semibold"><?= e($b['name']) ?></h1>
  <p class="mt-2 opacity-90"><?= e($s['store_tagline']) ?></p>
</div>
<?php endif; ?>

<?php if ($featured && $page === 1): ?>
<section class="mb-8">
  <h2 class="text-lg font-semibold text-slate-900 mb-3">বিশেষ পণ্য</h2>
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3"><?php foreach ($featured as $p): include __DIR__ . '/_card.php'; endforeach; ?></div>
</section>
<?php endif; ?>

<section>
  <h2 class="text-lg font-semibold text-slate-900 mb-3"><?= e($s['store_home_title'] ?: 'সব পণ্য') ?></h2>
  <?php if (!$products): ?><div class="card card-b text-center text-slate-500 py-10">শিগগিরই পণ্য আসছে।</div><?php endif; ?>
  <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3"><?php foreach ($products as $p): include __DIR__ . '/_card.php'; endforeach; ?></div>
  <?php if ($pages > 1): ?>
  <div class="flex justify-center gap-1 mt-6">
    <?php for ($i = 1; $i <= $pages; $i++): ?><a href="<?= e($link('/', $i > 1 ? ['page' => $i] : [])) ?>" class="btn btn-sm <?= $i === $page ? 'btn-brand' : '' ?>"><?= bn($i) ?></a><?php endfor; ?>
  </div>
  <?php endif; ?>
</section>
