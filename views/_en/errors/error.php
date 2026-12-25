<div class="card p-8 text-center">
  <div class="text-5xl font-bold text-emerald-700"><?= bn($status) ?></div>
  <h1 class="text-lg font-semibold mt-3"><?= te($title) ?></h1>
  <?php if ($message): ?><p class="text-sm text-slate-600 mt-2"><?= te($message) ?></p><?php endif; ?>
  <a href="<?= e(url('/')) ?>" class="btn btn-primary mt-6">Back to dashboard</a>
</div>
