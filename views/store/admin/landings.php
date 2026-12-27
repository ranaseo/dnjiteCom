<?php include __DIR__ . '/_nav.php'; ?>
<div class="card overflow-x-auto">
  <div class="card-h"><h2>ল্যান্ডিং পেজ</h2><a href="<?= e(url('store/landing/new')) ?>" class="btn btn-sm btn-primary">নতুন বানান</a></div>
  <?php if (!$rows): ?>
    <div class="p-8 text-center text-slate-600 max-w-lg mx-auto"><p>এক পণ্যের বিক্রির পাতা, সাথে অর্ডার ফর্ম। Facebook বা TikTok বিজ্ঞাপনের লিংকে দিন, অর্ডার সরাসরি প্যানেলে আসবে।</p><a href="<?= e(url('store/landing/new')) ?>" class="btn btn-primary mt-4">প্রথমটা বানান</a></div>
  <?php else: ?>
  <table class="tbl">
    <thead><tr><th>পেজ</th><th class="text-right">দেখেছে</th><th class="text-right">অর্ডার</th><th class="text-right">অর্ডারের হার</th><th class="text-right">ডেলিভারি</th><th class="text-right">বিক্রি</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $l): $live = $base . '/l/' . rawurlencode((string) $l['slug']); ?>
      <tr>
        <td><a class="font-medium" href="<?= e(url('store/landing/' . $l['id'])) ?>"><?= e($l['title']) ?></a> <?php if (!$l['is_published']): ?><span class="badge bg-slate-100 text-slate-600">খসড়া</span><?php endif; ?><div class="text-xs text-slate-500"><?= e($l['product'] ?? 'পণ্যটা মুছে গেছে') ?></div></td>
        <td class="text-right num"><?= bn($l['views']) ?></td>
        <td class="text-right num"><?= bn($l['orders']) ?></td>
        <td class="text-right num"><?= (int) $l['views'] > 0 ? bn(round($l['orders'] * 100 / $l['views'], 1)) . '%' : '—' ?></td>
        <td class="text-right num"><?= bn($l['delivered']) ?></td>
        <td class="text-right num"><?= money($l['sales']) ?></td>
        <td class="text-right whitespace-nowrap">
          <?php if ($l['is_published'] && $base): ?><a class="btn btn-sm" target="_blank" rel="noopener" href="<?= e($live) ?>">খুলুন ↗</a><?php endif; ?>
          <form method="post" action="<?= e(url('store/landing/' . $l['id'] . '/copy')) ?>" class="inline"><?= csrf_field() ?><button class="btn btn-sm">কপি</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
