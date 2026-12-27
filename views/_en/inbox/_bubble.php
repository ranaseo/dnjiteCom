<?php
$out = $m['direction'] === 'out';
$src = $m['media_id'] ? url('inbox/media/' . $m['id']) : '';
$label = App\Services\WhatsApp::TYPE_LABELS[$m['type']] ?? '';
?>
<div class="<?= $out ? 'ml-auto bg-emerald-100 rounded-tr-sm' : 'bg-white border border-slate-200 rounded-tl-sm' ?> rounded-2xl px-3 py-2 w-fit max-w-[85%] text-slate-900" data-mid="<?= (int) $m['id'] ?>">
<?php if ($src !== '' && in_array($m['type'], ['image', 'sticker'], true)): ?><a href="<?= e($src) ?>" target="_blank" rel="noopener"><img src="<?= e($src) ?>" alt="<?= te($label) ?>" loading="lazy" class="rounded-lg max-h-64 w-auto <?= $m['type'] === 'sticker' ? 'max-w-32' : '' ?>"></a>
<?php elseif ($src !== '' && $m['type'] === 'audio'): ?><audio controls preload="none" src="<?= e($src) ?>" class="w-64 max-w-full" aria-label="<?= te($label) ?>"></audio>
<?php elseif ($src !== '' && $m['type'] === 'video'): ?><video controls preload="none" src="<?= e($src) ?>" class="rounded-lg max-h-64 max-w-full" aria-label="<?= te($label) ?>"></video>
<?php elseif ($src !== ''): ?><a href="<?= e($src) ?>" class="font-medium text-emerald-800 underline"><?= te($label) ?></a>
<?php elseif ($m['type'] !== 'text'): ?><span class="text-sm text-slate-600"><?= te($label) ?></span><?php endif; ?>
<?php if ((string) $m['text'] !== ''): ?><div class="whitespace-pre-line break-words"><?= preg_replace('#(https?://[^\s<]+)#', '<a href="$1" target="_blank" rel="noopener noreferrer nofollow" class="underline break-all">$1</a>', htmlspecialchars((string) $m['text'], ENT_QUOTES, 'UTF-8')) ?></div><?php endif; ?>
<div class="text-xs text-slate-600 mt-0.5 <?= $out ? 'text-right' : '' ?>"><?= bn_date((string) $m['created_at'], true) ?><?php if ($out): ?> <span data-tick><?php include __DIR__ . '/_tick.php'; ?></span><?php endif; ?></div>
</div>
