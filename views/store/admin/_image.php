<?php
/** ছবির ঘর: URL লেখা যায় বা আপলোড করা যায়. @var string $name @var string $value @var string $folder */
$id = 'img_' . preg_replace('/\W/', '_', $name) . '_' . substr(md5((string) mt_rand()), 0, 5);
?>
<div class="flex gap-2 items-center" data-image-field>
  <img src="<?= e($value ?: 'data:,') ?>" alt="" class="w-12 h-12 rounded-lg object-cover bg-slate-100 border border-slate-200 <?= $value ? '' : 'invisible' ?>" data-image-preview>
  <input name="<?= e($name) ?>" id="<?= e($id) ?>" class="input flex-1" value="<?= e($value) ?>" placeholder="https://… বা আপলোড করুন" data-image-input>
  <label class="btn shrink-0 cursor-pointer">আপলোড<input type="file" accept="image/jpeg,image/png,image/webp,image/gif" class="hidden" data-upload="<?= e($folder) ?>"></label>
</div>
