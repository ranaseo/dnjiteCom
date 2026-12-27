<div class="card p-7">
  <?php if (!empty($waiting)): ?>
    <?php if ($waiting['status'] === 'pending'): ?>
      <h1 class="text-xl font-semibold text-slate-900">আপনার আবেদন জমা হয়েছে</h1>
      <p class="text-slate-600 mt-3"><b><?= e($waiting['name']) ?></b> চালু হওয়ার অপেক্ষায় আছে। DNJ IT অনুমোদন দিলে এই পাতা রিফ্রেশ করলেই প্যানেল খুলবে।</p>
    <?php elseif ($waiting['status'] === 'suspended'): ?>
      <h1 class="text-xl font-semibold text-slate-900">দোকানটা এখন বন্ধ আছে</h1>
      <p class="text-slate-600 mt-3"><b><?= e($waiting['name']) ?></b> সাময়িক বন্ধ করা হয়েছে। আপনার সব তথ্য রয়ে গেছে। চালু করতে আমাদের লিখুন।</p>
    <?php else: ?>
      <h1 class="text-xl font-semibold text-slate-900">আবেদনটা অনুমোদন হয়নি</h1>
      <p class="text-slate-600 mt-3"><b><?= e($waiting['name']) ?></b> এখন চালু করা যাচ্ছে না। কারণ জানতে বা আবার আবেদন করতে আমাদের লিখুন।</p>
    <?php endif; ?>
    <div class="flex flex-wrap gap-2 mt-5">
      <?php if ($waiting['status'] === 'pending'): ?><a href="<?= e(url('business/select')) ?>" class="btn btn-primary">আবার দেখুন</a><?php endif; ?>
      <a href="https://wa.me/8801303824359" target="_blank" rel="noopener" class="btn">WhatsApp-এ লিখুন</a>
    </div>
  <?php else: ?><h1 class="text-xl font-semibold text-slate-900">কোন দোকানে কাজ করবেন?</h1><?php endif; ?>
  <?php if (!empty($waiting)): ?>
  <?php elseif (!$businesses): ?>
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
