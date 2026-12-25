<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900">Which shop do you want to work in?</h1>
  <?php if (!$businesses): ?>
    <p class="text-sm text-slate-600 mt-4">You haven't been added to a shop yet. Ask the shop owner to add you to the team.</p>
  <?php else: ?>
    <div class="mt-5 space-y-2">
      <?php foreach ($businesses as $b): ?>
        <form method="post" action="<?= e(url('business/select')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="business_id" value="<?= (int) $b['id'] ?>">
          <button class="w-full text-left card px-4 py-3 hover:border-emerald-500 flex items-center justify-between">
            <span class="font-medium"><?= te($b['name']) ?></span>
            <span class="text-xs text-slate-500"><?= te(App\Services\Permissions::ROLES[$b['role']] ?? $b['role']) ?></span>
          </button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('logout')) ?>" class="mt-5"><?= csrf_field() ?><button class="btn btn-sm">Log out</button></form>
</div>
