<?php include __DIR__ . '/_nav.php'; $pg = $edit ?? []; $showForm = $edit || $new; ?>
<?php if ($showForm): ?>
<form method="post" action="<?= e(url($pg ? 'store/pages/' . $pg['id'] : 'store/pages')) ?>" class="card card-b space-y-3 max-w-3xl">
  <?= csrf_field() ?><h2 class="font-semibold"><?= $pg ? 'Edit page' : 'New page' ?></h2>
  <div class="grid sm:grid-cols-3 gap-3">
    <div class="sm:col-span-2"><label class="label">Title *</label><input name="title" class="input" required value="<?= e(old('title', $pg['title'] ?? '')) ?>"></div>
    <div><label class="label">Link</label><input name="slug" class="input font-mono" value="<?= e(old('slug', $pg['slug'] ?? '')) ?>" placeholder="Set automatically"></div>
  </div>
  <div><label class="label">Text</label><textarea name="body" rows="14" class="input"><?= e(old('body', $pg['body'] ?? '')) ?></textarea><p class="hint">Separate paragraphs with a blank line.</p></div>
  <div class="flex items-center gap-4"><label class="flex items-center gap-2"><input type="checkbox" name="is_published" value="1" <?= (int) ($pg['is_published'] ?? 1) ? 'checked' : '' ?>> Published (shown in the footer)</label><label class="flex items-center gap-2 text-sm">Order <input name="sort" type="number" class="input num w-20" value="<?= e($pg['sort'] ?? 0) ?>"></label></div>
  <div class="flex gap-2"><button class="btn btn-primary">Save</button><a href="<?= e(url('store/pages')) ?>" class="btn">Cancelled</a></div>
</form>
<?php else: ?>
<div class="flex gap-2">
  <a href="<?= e(url('store/pages', ['new' => 1])) ?>" class="btn btn-primary">+ New page</a>
  <form method="post" action="<?= e(url('store/pages/starter')) ?>"><?= csrf_field() ?><button class="btn">Add the common pages in one go</button></form>
</div>
<div class="card overflow-x-auto">
  <table class="tbl">
    <tr><th>Title</th><th>Link</th><th>Status</th><th></th></tr>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= te($r['title']) ?></td>
      <td class="text-xs font-mono text-slate-500">/page/<?= te($r['slug']) ?></td>
      <td><?= $r['is_published'] ? '<span class="badge bg-green-100 text-green-800">Published</span>' : '<span class="badge bg-slate-100 text-slate-600">Drafts</span>' ?></td>
      <td class="text-right whitespace-nowrap">
        <a href="<?= e(url('store/pages', ['edit' => $r['id']])) ?>" class="btn btn-sm">Edit</a>
        <form method="post" action="<?= e(url('store/pages/' . $r['id'] . '/delete')) ?>" class="inline" data-confirm="Delete this page?"><?= csrf_field() ?><button class="btn btn-sm text-rose-700">Delete</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="4" class="text-center text-slate-500 py-8">Create pages here such as About us, Return policy and Privacy policy</td></tr><?php endif; ?>
  </table>
</div>
<?php endif; ?>
