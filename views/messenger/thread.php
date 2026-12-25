<div class="flex items-center gap-3"><a href="<?= e(url('messenger')) ?>" class="btn btn-sm">← ফিরে যান</a><h1 class="text-xl font-semibold"><?= e($d['name'] ?: ($d['profile_name'] ?: 'গ্রাহক')) ?> · <span class="font-mono text-base"><?= e((string) $d['phone']) ?></span></h1></div>
<div class="card card-b max-w-2xl space-y-2">
  <?php foreach ($msgs as $m): ?>
    <div class="<?= $m['from_page'] ? 'ml-auto bg-emerald-600 text-white rounded-2xl rounded-tr-sm' : 'bg-slate-100 rounded-2xl rounded-tl-sm' ?> px-3 py-2 w-fit max-w-[85%] text-sm whitespace-pre-line"><?= e((string) $m['text']) ?><div class="text-[10px] opacity-70 mt-1"><?= e(bn_date((string) $m['created_at'], true)) ?></div></div>
  <?php endforeach; ?>
  <?php if (!$msgs): ?><p class="text-slate-500 text-sm">মেসেজ নেই</p><?php endif; ?>
</div>
<?php if ($d['status'] === 'pending'): ?>
<div class="flex gap-2">
  <form method="post" action="<?= e(url('messenger/' . $d['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn btn-primary">অর্ডার বানান</button></form>
  <?php if (!$reviewer): ?><form method="post" action="<?= e(url('messenger/' . $d['id'] . '/dismiss')) ?>"><?= csrf_field() ?><button class="btn">বাদ দিন</button></form><?php endif; ?>
</div>
<?php endif; ?>
