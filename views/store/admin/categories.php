<?php include __DIR__ . '/_nav.php'; $c = $edit ?? []; ?>
<div class="grid lg:grid-cols-3 gap-4">
  <div class="card lg:col-span-2 overflow-x-auto">
    <table class="tbl">
      <tr><th>ক্যাটাগরি</th><th>লিংক</th><th>পণ্য</th><th>ক্রম</th><th></th></tr>
      <?php foreach ($rows as $r): ?>
      <tr>
        <td class="flex items-center gap-2"><?php if ($r['image']): ?><img src="<?= e($r['image']) ?>" alt="" class="w-8 h-8 rounded object-cover"><?php endif; ?><?= e($r['name']) ?></td>
        <td class="text-xs font-mono text-slate-500">/c/<?= e($r['slug']) ?></td>
        <td class="num"><?= bn($r['products']) ?></td>
        <td class="num"><?= bn($r['sort']) ?></td>
        <td class="text-right whitespace-nowrap">
          <a href="<?= e(url('store/categories', ['edit' => $r['id']])) ?>" class="btn btn-sm">এডিট</a>
          <form method="post" action="<?= e(url('store/categories/' . $r['id'] . '/delete')) ?>" class="inline" data-confirm="এই ক্যাটাগরি মুছবেন? পণ্যগুলো থাকবে।"><?= csrf_field() ?><button class="btn btn-sm text-rose-700">মুছুন</button></form>
        </td>
      </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="5" class="text-center text-slate-500 py-8">এখনো কোনো ক্যাটাগরি নেই</td></tr><?php endif; ?>
    </table>
  </div>
  <form method="post" action="<?= e(url($c ? 'store/categories/' . $c['id'] : 'store/categories')) ?>" class="card card-b space-y-3 self-start">
    <?= csrf_field() ?><h2 class="font-semibold"><?= $c ? 'ক্যাটাগরি এডিট' : 'নতুন ক্যাটাগরি' ?></h2>
    <div><label class="label">নাম *</label><input name="name" class="input" required value="<?= e(old('name', $c['name'] ?? '')) ?>" placeholder="যেমন: শাড়ি"></div>
    <div><label class="label">লিংক (ঐচ্ছিক)</label><input name="slug" class="input font-mono" value="<?= e(old('slug', $c['slug'] ?? '')) ?>" placeholder="নাম থেকে নিজে হবে"></div>
    <div><label class="label">ছবি (ঐচ্ছিক)</label><?= App\Core\View::partial('store/admin/_image', ['name' => 'image', 'value' => (string) ($c['image'] ?? ''), 'folder' => 'categories']) ?></div>
    <div><label class="label">ক্রম (ছোট সংখ্যা আগে)</label><input name="sort" type="number" class="input num" value="<?= e(old('sort', $c['sort'] ?? 0)) ?>"></div>
    <div class="flex gap-2"><button class="btn btn-primary">সেভ</button><?php if ($c): ?><a href="<?= e(url('store/categories')) ?>" class="btn">বাতিল</a><?php endif; ?></div>
    <p class="hint">পণ্যের এডিট পেজ থেকে ক্যাটাগরি বাছাই করুন। শুধু প্রকাশিত পণ্য আছে এমন ক্যাটাগরিই স্টোরের মেনুতে দেখাবে।</p>
  </form>
</div>
