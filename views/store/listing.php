<h1 class="text-xl font-semibold text-slate-900 mb-4"><?= e($heading) ?></h1>
<?php if (!$products): ?><div class="card card-b text-center text-slate-500 py-10">কোনো পণ্য পাওয়া যায়নি।</div><?php endif; ?>
<div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3"><?php foreach ($products as $p): include __DIR__ . '/_card.php'; endforeach; ?></div>
