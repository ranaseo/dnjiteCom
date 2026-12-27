<div class="card p-7">
  <?php if (!empty($waiting)): ?>
    <?php if ($waiting['status'] === 'pending'): ?>
      <h1 class="text-xl font-semibold text-slate-900">Your request has been sent</h1>
      <p class="text-slate-600 mt-3"><b><?= te($waiting['name']) ?></b> is waiting to be activated. Once DNJ IT approves it, refresh this page and the panel will open.</p>
    <?php elseif ($waiting['status'] === 'suspended'): ?>
      <h1 class="text-xl font-semibold text-slate-900">This shop is suspended</h1>
      <p class="text-slate-600 mt-3"><b><?= te($waiting['name']) ?></b> has been suspended for now. All your data is still here. Write to us to turn it back on.</p>
    <?php else: ?>
      <h1 class="text-xl font-semibold text-slate-900">Your request wasn't approved</h1>
      <p class="text-slate-600 mt-3"><b><?= te($waiting['name']) ?></b> can't be activated right now. Message us to ask why or to apply again.</p>
    <?php endif; ?>
    <div class="flex flex-wrap gap-2 mt-5">
      <?php if ($waiting['status'] === 'pending'): ?><a href="<?= e(url('business/select')) ?>" class="btn btn-primary">Check again</a><?php endif; ?>
      <a href="https://wa.me/8801303824359" target="_blank" rel="noopener" class="btn">Message us on WhatsApp</a>
    </div>
  <?php else: ?><h1 class="text-xl font-semibold text-slate-900">Which shop do you want to work in?</h1><?php endif; ?>
  <?php if (!empty($waiting)): ?>
  <?php elseif (!$businesses): ?>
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
