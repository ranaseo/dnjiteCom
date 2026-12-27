<?php foreach ($chats as $c): $new = (int) $c['unread']; ?>
<a href="<?= e(url('inbox/' . $c['id'])) ?>" <?= (int) $c['id'] === (int) $active ? 'aria-current="page"' : '' ?> class="block px-4 py-3 border-b border-slate-100 <?= (int) $c['id'] === (int) $active ? 'bg-emerald-50' : 'hover:bg-slate-50' ?>">
  <div class="flex items-baseline justify-between gap-2"><span class="truncate <?= $new ? 'font-semibold text-slate-900' : 'font-medium text-slate-800' ?>"><?= htmlspecialchars((string) ($c['name'] ?: $c['phone'] ?: $c['contact']), ENT_QUOTES, 'UTF-8') ?></span><span class="text-xs text-slate-500 whitespace-nowrap"><?= bn_date((string) $c['last_at'], true) ?></span></div>
  <div class="flex items-center justify-between gap-2"><span class="truncate text-sm <?= $new ? 'text-slate-900' : 'text-slate-600' ?>"><?php if ($c['last_dir'] === 'out'): ?>আপনি: <?php endif; ?><?= htmlspecialchars(App\Services\WhatsApp::preview($c), ENT_QUOTES, 'UTF-8') ?></span><?php if ($new): ?><span class="badge bg-emerald-700 text-white shrink-0"><?= bn($new) ?></span><?php endif; ?></div>
</a>
<?php endforeach; ?>
<?php if (!$chats): ?><p class="text-center text-sm text-slate-500 px-6 py-12">এখানে কোনো চ্যাট নেই</p><?php endif; ?>
