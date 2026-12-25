<div class="flex items-center gap-3"><a href="<?= e(url('messenger')) ?>" class="btn btn-sm">← Back</a><h1 class="text-xl font-semibold"><?= te($d['name'] ?: ($d['profile_name'] ?: 'Customer')) ?> · <span class="font-mono text-base"><?= te((string) $d['phone']) ?></span></h1></div>
<div class="card card-b max-w-2xl space-y-2">
  <?php foreach ($msgs as $m): ?>
    <div class="<?= $m['from_page'] ? 'ml-auto bg-emerald-600 text-white rounded-2xl rounded-tr-sm' : 'bg-slate-100 rounded-2xl rounded-tl-sm' ?> px-3 py-2 w-fit max-w-[85%] text-sm whitespace-pre-line"><?= te((string) $m['text']) ?><div class="text-[10px] opacity-70 mt-1"><?= te(bn_date((string) $m['created_at'], true)) ?></div></div>
  <?php endforeach; ?>
  <?php if (!$msgs): ?><p class="text-slate-500 text-sm">No messages</p><?php endif; ?>
</div>
<?php if ($d['status'] === 'pending'): ?>
<div class="flex gap-2">
  <form method="post" action="<?= e(url('messenger/' . $d['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn btn-primary">Create order</button></form>
  <?php if (!$reviewer): ?><form method="post" action="<?= e(url('messenger/' . $d['id'] . '/dismiss')) ?>"><?= csrf_field() ?><button class="btn">Dismiss</button></form><?php endif; ?>
</div>
<?php endif; ?>
