<div class="card p-7">
  <h1 class="text-xl font-semibold text-slate-900">কোন দোকানে কাজ করবেন?</h1>
  <?php if (!$businesses): ?>
    <p class="text-sm text-slate-600 mt-4">আপনাকে এখনো কোনো দোকানে যোগ করা হয়নি। দোকানের মালিককে বলুন আপনাকে টিমে যোগ করতে।</p>
  <?php else: ?>
    <div class="mt-5 space-y-2">
      <?php foreach ($businesses as $b): ?>
        <form method="post" action="<?= e(url('business/select')) ?>">
          <?= csrf_field() ?>
          <input type="hidden" name="business_id" value="<?= (int) $b['id'] ?>">
          <button class="w-full text-left card px-4 py-3 hover:border-emerald-500 flex items-center justify-between">
            <span class="font-medium"><?= e($b['name']) ?></span>
            <span class="text-xs text-slate-500"><?= e(App\Services\Permissions::ROLES[$b['role']] ?? $b['role']) ?></span>
          </button>
        </form>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('logout')) ?>" class="mt-5"><?= csrf_field() ?><button class="btn btn-sm">লগআউট</button></form>
</div>
