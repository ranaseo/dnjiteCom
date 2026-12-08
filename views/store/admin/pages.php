<?php include __DIR__ . '/_nav.php'; $pg = $edit ?? []; $showForm = $edit || $new; ?>
<?php if ($showForm): ?>
<form method="post" action="<?= e(url($pg ? 'store/pages/' . $pg['id'] : 'store/pages')) ?>" class="card card-b space-y-3 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold"><?= $pg ? 'পেজ এডিট' : 'নতুন পেজ' ?></h2>
  <div class="grid sm:grid-cols-3 gap-3">
    <div class="sm:col-span-2"><label class="label">শিরোনাম *</label><input name="title" class="input" required value="<?= e(old('title', $pg['title'] ?? '')) ?>"></div>
    <div><label class="label">লিংক</label><input name="slug" class="input font-mono" value="<?= e(old('slug', $pg['slug'] ?? '')) ?>" placeholder="নিজে হবে"></div>
  </div>
  <div><label class="label">লেখা</label><textarea name="body" rows="14" class="input"><?= e(old('body', $pg['body'] ?? '')) ?></textarea><p class="hint">ফাঁকা লাইন দিয়ে অনুচ্ছেদ আলাদা করুন।</p></div>
  <div class="flex items-center gap-4"><label class="flex items-center gap-2"><input type="checkbox" name="is_published" value="1" <?= (int) ($pg['is_published'] ?? 1) ? 'checked' : '' ?>> প্রকাশিত (ফুটারে দেখাবে)</label><label class="flex items-center gap-2 text-sm">ক্রম <input name="sort" type="number" class="input num w-20" value="<?= e($pg['sort'] ?? 0) ?>"></label></div>
  <div class="flex gap-2"><button class="btn btn-primary">সেভ</button><a href="<?= e(url('store/pages')) ?>" class="btn">বাতিল</a></div>
</form>
<?php else: ?>
<div class="flex gap-2">
  <a href="<?= e(url('store/pages', ['new' => 1])) ?>" class="btn btn-primary">+ নতুন পেজ</a>
  <form method="post" action="<?= e(url('store/pages/starter')) ?>"><?= csrf_field() ?><button class="btn">সাধারণ পেজগুলো একবারে যোগ করুন</button></form>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <tr><th>শিরোনাম</th><th>লিংক</th><th>অবস্থা</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e($r['title']) ?></td>
      <td class="text-xs font-mono text-slate-500">/page/<?= e($r['slug']) ?></td>
      <td><?= $r['is_published'] ? '<span class="badge bg-green-100 text-green-800">প্রকাশিত</span>' : '<span class="badge bg-slate-100 text-slate-600">খসড়া</span>' ?></td>
      <td class="text-right whitespace-nowrap">
        <a href="<?= e(url('store/pages', ['edit' => $r['id']])) ?>" class="btn btn-sm">এডিট</a>
        <form method="post" action="<?= e(url('store/pages/' . $r['id'] . '/delete')) ?>" class="inline" data-confirm="এই পেজ মুছবেন?"><?= csrf_field() ?><button class="btn btn-sm text-rose-700">মুছুন</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-slate-500 py-8">আমাদের সম্পর্কে, রিটার্ন নীতি, প্রাইভেসি পলিসি — এমন পেজ এখানে বানান</td></tr><?php endif; ?>
  </table>
</div>
<?php endif; ?>
