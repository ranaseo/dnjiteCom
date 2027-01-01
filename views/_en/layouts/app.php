<?php
use App\Core\Auth;
use App\Core\DB;

$user = auth();
$biz = business();
$myBusinesses = Auth::businesses();
$newCount = (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND status = 'new'", [$biz['id']]);
$confirmedCount = (int) DB::value("SELECT COUNT(*) FROM orders WHERE business_id = ? AND status = 'confirmed'", [$biz['id']]);
$messengerCount = (int) DB::value("SELECT COUNT(*) FROM messenger_drafts WHERE business_id = ? AND status = 'pending'", [$biz['id']]);
$incompleteCount = App\Services\IncompleteService::waiting((int) $biz['id']);
$returnCount = (int) DB::value("SELECT COUNT(*) FROM returns WHERE business_id = ? AND status = 'pending'", [$biz['id']]);
$nav = [
    ['/', 'Dashboard', 'M3 12l9-9 9 9M5 10v10h5v-6h4v6h5V10', null],
    ['/orders', 'Orders', 'M4 6h16M4 12h16M4 18h10', 'orders.view', $newCount],
    ['/orders/create', 'New order', 'M12 5v14M5 12h14', 'orders.edit'],
    ['/messenger', 'Messenger orders', 'M12 3C7 3 3 6.6 3 11.1c0 2.4 1.2 4.6 3.1 6.1V21l3.1-1.7c.9.3 1.8.4 2.8.4 5 0 9-3.6 9-8.1S17 3 12 3zM7.5 13l3-3.2 2 2 3-3.3-3 5.5-2-2z', 'orders.edit', $messengerCount],
    ['/incomplete-orders', 'Incomplete orders', 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2M12 12v3M12 18h.01', 'orders.edit', $incompleteCount],
    ['/inbox', 'WhatsApp inbox', 'M21 11.5a8.4 8.4 0 01-12.3 7.4L3 21l2.1-5.7A8.4 8.4 0 1121 11.5zM8.5 10h7M8.5 13.5h4', 'orders.edit', App\Services\WhatsApp::unread((int) $biz['id'])],
    ['/auto-call', 'Auto call', 'M14.05 6A5 5 0 0118 10M14.05 2A9 9 0 0122 10M22 16.9v3a2 2 0 01-2.2 2 19.8 19.8 0 01-8.6-3 19.5 19.5 0 01-6-6 19.8 19.8 0 01-3.1-8.7A2 2 0 014.1 2h3a2 2 0 012 1.7c.1 1 .4 1.9.7 2.8a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.3-1.3a2 2 0 012.1-.4c.9.3 1.8.6 2.8.7a2 2 0 011.7 2z', 'settings.manage'],
    ['/fraud', 'Fraud check', 'M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', 'fraud.check'],
    ['/courier', 'Courier booking', 'M3 7h11v10H3zM14 10h4l3 3v4h-7M7 20a2 2 0 100-4 2 2 0 000 4zM17 20a2 2 0 100-4 2 2 0 000 4z', 'courier.book', $confirmedCount],
    ['/returns', 'Returns', 'M9 14L4 9l5-5M4 9h11a5 5 0 010 10h-3', 'orders.view', $returnCount],
    ['/shipments', 'Parcel tracking', 'M12 21s-7-6.2-7-11a7 7 0 1114 0c0 4.8-7 11-7 11zM12 12a2 2 0 100-4 2 2 0 000 4z', 'orders.view'],
    ['/cod', 'COD accounts', 'M3 7h18v10H3zM12 15a3 3 0 100-6 3 3 0 000 6z', 'cod.manage'],
    ['/products', 'Products & stock', 'M21 8l-9-5-9 5 9 5 9-5zM3 8v8l9 5 9-5V8', 'orders.view'],
    ['/store', 'Online store', 'M3 9l1.5-5h15L21 9M3 9h18M3 9a3 3 0 006 0 3 3 0 006 0 3 3 0 006 0M5 12v8h14v-8M10 20v-5h4v5', 'settings.manage'],
    ['/customers', 'Customers', 'M16 11a4 4 0 10-8 0 4 4 0 008 0zM4 21a8 8 0 0116 0', 'orders.view'],
    ['/expenses', 'Expenses', 'M12 3v18M17 7H9.5a3 3 0 000 6h5a3 3 0 010 6H6', 'expenses.manage'],
    ['/accounting', 'Marketing & accounting', 'M3 11l18-5v12L3 14v-3zM11.6 16.8a3 3 0 11-5.8-1.6', 'reports.profit'],
    ['/reports/profit', 'Profit & loss', 'M4 20V10M10 20V4M16 20v-7M22 20H2', 'reports.profit'],
    ['/users', 'Team & permissions', 'M17 20v-2a4 4 0 00-4-4H7a4 4 0 00-4 4v2M10 10a4 4 0 100-8 4 4 0 000 8zM21 20v-2a4 4 0 00-3-3.9M16 2.1a4 4 0 010 7.8', 'users.manage'],
    ['/settings', 'Settings', 'M12 15a3 3 0 100-6 3 3 0 000 6zM19.4 15a1.7 1.7 0 00.3 1.8l.1.1a2 2 0 11-2.8 2.8l-.1-.1a1.7 1.7 0 00-1.8-.3 1.7 1.7 0 00-1 1.5V21a2 2 0 11-4 0v-.1a1.7 1.7 0 00-1.1-1.5 1.7 1.7 0 00-1.8.3l-.1.1a2 2 0 11-2.8-2.8l.1-.1a1.7 1.7 0 00.3-1.8 1.7 1.7 0 00-1.5-1H3a2 2 0 110-4h.1a1.7 1.7 0 001.5-1.1 1.7 1.7 0 00-.3-1.8l-.1-.1a2 2 0 112.8-2.8l.1.1a1.7 1.7 0 001.8.3H9a1.7 1.7 0 001-1.5V3a2 2 0 114 0v.1a1.7 1.7 0 001 1.5 1.7 1.7 0 001.8-.3l.1-.1a2 2 0 112.8 2.8l-.1.1a1.7 1.7 0 00-.3 1.8V9a1.7 1.7 0 001.5 1H21a2 2 0 110 4h-.1a1.7 1.7 0 00-1.5 1z', 'settings.manage'],
];
$planState = App\Services\Plans::state($biz);
if ($planState['status'] !== 'free') {
    $nav[] = ['/billing', 'Plan & billing', 'M3 6h18v12H3zM3 10h18M7 15h4', 'settings.manage'];
}
if (Auth::isPlatformAdmin()) {
    $nav[] = ['/admin', 'Shops & billing', 'M12 12a4 4 0 100-8 4 4 0 000 8zM4 21a8 8 0 0111-7.4M16 19l2 2 4-4', null, (int) DB::value("SELECT (SELECT COUNT(*) FROM businesses WHERE status = 'pending') + (SELECT COUNT(*) FROM plan_payments WHERE status = 'pending')")];
}
$reviewer = Auth::isReviewer();
if ($reviewer) {
    $nav = array_values(array_filter($nav, fn($i) => $i[0] === '/messenger'));
    $nav[0][4] = 0;
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
<title><?= te($title ?? 'Panel') ?> · <?= te($biz['name'] ?? 'DNJ IT eCom') ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php include BASE_PATH . '/views/layouts/_app_head.php'; ?>
</head>
<body class="min-h-screen">
<div class="flex min-h-screen">
  <aside id="sidebar" class="no-print fixed inset-y-0 left-0 z-40 w-64 -translate-x-full bg-white border-r border-slate-200 transition-transform lg:translate-x-0 lg:static lg:shrink-0 flex flex-col">
    <div class="h-16 flex items-center px-5 border-b border-slate-100">
      <a href="<?= e(url('/')) ?>"><img src="<?= e(asset('app/logo.svg')) ?>" width="1741" height="355" alt="DNJ IT eCom" class="h-10 w-auto"></a>
    </div>
    <nav class="flex-1 overflow-y-auto p-3 space-y-0.5">
      <?php foreach ($nav as $item): [$href, $label, $icon, $perm] = $item; $badge = $item[4] ?? 0; ?>
        <?php if ($perm === null || can($perm)): ?>
          <?php $p = request_path(); $on = $href === '/' ? $p === '/' : ($href === '/orders' ? (str_starts_with($p, '/orders') && $p !== '/orders/create') : str_starts_with($p, $href)); ?>
          <a href="<?= e(url($href === '/admin' ? '/admin/shops' : $href)) ?>" class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm <?= $on ? 'bg-emerald-50 text-emerald-800 font-semibold' : 'text-slate-600 hover:bg-slate-100' ?>">
            <svg class="w-5 h-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24"><path d="<?= $icon ?>"/></svg>
            <span class="flex-1"><?= te($label) ?></span>
            <?php if ($badge): ?><span class="badge bg-emerald-700 text-white"><?= bn($badge) ?></span><?php endif; ?>
          </a>
        <?php endif; ?>
      <?php endforeach; ?>
    </nav>
    <?php if (can('orders.view')): ?><div class="px-3 pt-3 border-t border-slate-100" data-push-row hidden><button type="button" class="btn w-full" data-push aria-pressed="false"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 9a6 6 0 10-12 0c0 6-2.5 7-2.5 7h17S18 15 18 9zM10 20a2.2 2.2 0 004 0"/></svg> <span data-push-off>Turn on notifications</span><span data-push-on hidden>Notifications are on</span></button></div><?php endif; ?>
    <div class="p-3" data-install hidden><button type="button" class="btn w-full"><svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v11m0 0l-4-4m4 4l4-4M5 20h14"/></svg> Install the app on your phone</button></div>
    <div class="p-3 border-t border-slate-100 text-xs text-slate-400">Version 0.1 (MVP)</div>
  </aside>
  <div id="backdrop" class="no-print fixed inset-0 z-30 bg-slate-900/40 hidden lg:hidden"></div>

  <div class="flex-1 min-w-0 flex flex-col">
    <header class="no-print h-16 bg-white border-b border-slate-200 flex items-center gap-3 px-4 lg:px-6 sticky top-0 z-20">
      <button id="menuBtn" class="lg:hidden btn btn-sm" aria-label="Menu">☰</button>
      <form action="<?= e(url('business/select')) ?>" method="post" class="flex items-center gap-2 min-w-0 shrink">
        <?= csrf_field() ?>
        <?php if (count($myBusinesses) > 1): ?>
          <select name="business_id" class="input !w-auto max-w-full !py-1.5 font-semibold" onchange="this.form.submit()" aria-label="Switch shop">
            <?php foreach ($myBusinesses as $mb): ?>
              <option value="<?= (int) $mb['id'] ?>" <?= (int) $mb['id'] === (int) $biz['id'] ? 'selected' : '' ?>><?= te($mb['name']) ?></option>
            <?php endforeach; ?>
          </select>
        <?php else: ?>
          <span class="font-semibold truncate"><?= te($biz['name']) ?></span>
        <?php endif; ?>
      </form>
      <?php if (!$reviewer): ?><form action="<?= e(url('orders')) ?>" class="hidden md:block flex-1 max-w-md ml-auto">
        <input name="q" class="input !py-1.5" placeholder="Search invoice, name, phone or consignment…" value="<?= e($_GET['q'] ?? '') ?>">
      </form><?php endif; ?>
      <div class="ml-auto <?= $reviewer ? '' : 'md:ml-0' ?> flex items-center gap-2">
        <form action="<?= e(url('lang')) ?>" method="post" class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs shrink-0" aria-label="Language"><?= csrf_field() ?>
        <?php foreach (['bn' => 'বাংলা', 'en' => 'English'] as $lc => $ln): $lon = App\Services\Lang::current() === $lc; ?><button name="lang" value="<?= $lc ?>" <?= $lon ? 'aria-current="true"' : '' ?> class="px-2 py-1 rounded-md cursor-pointer <?= $lon ? 'bg-white text-emerald-800 shadow-sm font-semibold' : 'text-slate-500 hover:text-slate-800' ?>"><span class="sm:hidden"><?= $lc === 'bn' ? 'বাং' : 'EN' ?></span><span class="hidden sm:inline"><?= $ln ?></span></button><?php endforeach; ?>
      </form>
        <a href="<?= e(url($reviewer ? 'messenger' : 'profile')) ?>" class="text-sm text-slate-600 hidden sm:block"><?= te($user['name']) ?> <span class="text-slate-400">· <?= te(App\Services\Permissions::ROLES[$biz['role']] ?? $biz['role']) ?></span></a>
        <form action="<?= e(url('logout')) ?>" method="post"><?= csrf_field() ?><button class="btn btn-sm">Log out</button></form>
      </div>
    </header>

    <main class="flex-1 p-4 <?= $reviewer ? '' : 'pb-24' ?> lg:p-6 space-y-4">
      <?php if (in_array($planState['status'], ['grace', 'expired'], true) || ($planState['status'] !== 'free' && $planState['days'] !== null && $planState['days'] <= 5)): $over = $planState['days'] <= 0; ?>
        <div class="no-print rounded-lg px-4 py-3 text-sm border flex flex-wrap items-center gap-x-3 gap-y-2 <?= $over ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-amber-50 border-amber-200 text-amber-900' ?>" role="status">
          <span><?php if ($over): ?>Your plan has expired.<?php else: ?>Days left on your plan: <?= bn($planState['days']) ?> .<?php endif; ?></span>
          <?php if (can('settings.manage')): ?><a href="<?= e(url('billing')) ?>" class="font-semibold underline">Renew</a><?php endif; ?>
        </div>
      <?php endif; ?>
      <?php foreach (flashes() as $f): ?>
        <div class="no-print rounded-lg px-4 py-3 text-sm border <?= $f['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>" role="status"><?= te($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
    </main>
  </div>
</div>
<?php if (!$reviewer): // ফোনে বুড়ো আঙুলের নাগালে রোজকার কাজ ?>
<nav class="no-print lg:hidden fixed inset-x-0 bottom-0 z-20 bg-white border-t border-slate-200 flex pb-[env(safe-area-inset-bottom)]" aria-label="Quick menu">
  <?php $now = request_path(); foreach ([
      ['/', 'Home', $nav[0][2], null, 0],
      ['/orders', 'Orders', $nav[1][2], 'orders.view', $newCount],
      ['/orders/create', 'New', $nav[2][2], 'orders.edit', 0],
      ['/incomplete-orders', 'Unfinished', $nav[4][2], $nav[4][3], $incompleteCount],
  ] as [$bh, $bl, $bi, $bp, $bn]): if ($bp !== null && !can($bp)) continue; $bon = $now === $bh; ?>
  <a href="<?= e(url($bh)) ?>" class="relative flex-1 min-w-0 flex flex-col items-center gap-0.5 py-2 text-xs <?= $bon ? 'text-emerald-800 font-semibold' : 'text-slate-600' ?>" <?= $bon ? 'aria-current="page"' : '' ?>>
    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $bi ?>"/></svg>
    <span><?= te($bl) ?></span>
    <?php if ($bn): ?><span class="absolute top-1 left-1/2 ml-1.5 badge bg-emerald-700 text-white"><?= bn($bn) ?></span><?php endif; ?>
  </a>
  <?php endforeach; ?>
  <button type="button" data-menu class="flex-1 min-w-0 flex flex-col items-center gap-0.5 py-2 text-xs text-slate-600 cursor-pointer">
    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg><span>Menu</span>
  </button>
</nav>
<?php endif; ?>
<script src="<?= e(asset(App\Services\Lang::isEnglish() ? 'app.en.js' : 'app.js')) ?>"></script>
<?php if (!empty($biz) && can('orders.view')): ?><?= App\Core\View::partial('layouts/_push') ?><?php endif; ?>
<?= App\Core\View::partial('layouts/_install') ?>
</body>
</html>
