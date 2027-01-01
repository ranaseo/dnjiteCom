<?php
/** "এখন যা করবেন" (App\Services\Todo)। গ্রাহকের তথ্যে htmlspecialchars, যাতে ইংরেজি প্যানেলে অনুবাদ না হয়। */
$h = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
$T = $todo['tasks'];
$ago = function (?string $at): string {
    $m = max(0, (int) floor((time() - strtotime((string) $at)) / 60));
    if ($m < 60) { return bn(max(1, $m)) . ' min ago'; }
    if ($m < 1440) { return bn(intdiv($m, 60)) . ' h ago'; }
    return bn(intdiv($m, 1440)) . ' days ago';
};
$phoneIcon = '<svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="M22 16.9v3a2 2 0 01-2.2 2 19.8 19.8 0 01-8.6-3 19.5 19.5 0 01-6-6 19.8 19.8 0 01-3.1-8.7A2 2 0 014.1 2h3a2 2 0 012 1.7c.1 1 .4 1.9.7 2.8a2 2 0 01-.5 2.1L8.1 9.9a16 16 0 006 6l1.3-1.3a2 2 0 012.1-.4c.9.3 1.8.6 2.8.7a2 2 0 011.7 2z"/></svg>';
$waIcon = '<svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm0 18.2a8.2 8.2 0 01-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1112 20.2zm4.5-6.1c-.2-.1-1.500-.7-1.700-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.700 6.700 0 01-3.300-2.900c-.3-.4.300-.4.700-1.300.1-.2 0-.300 0-.4l-.8-1.800c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 00-.7.300c-.2.300-.9.9-.9 2.200s1 2.500 1.100 2.700c.1.2 1.900 2.900 4.600 4 1.700.7 2.400.8 3.200.7.5-.1 1.500-.6 1.700-1.200.2-.6.2-1.100.2-1.200-.1-.1-.3-.2-.5-.300z"/></svg>';
// কাজের মাথা: কয়টা, কী কাজ, কত টাকা, বোতাম
$head = function (string $key, string $title, string $sub, string $href, string $btn, bool $main = false, string $note = '') use ($T) { $x = $T[$key]; ?>
  <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
    <div class="min-w-0 flex-1 basis-44"><h3 class="font-semibold text-slate-900"><?= bn($x['count']) ?> <?= $title ?></h3><p class="text-sm text-slate-600"><?= $sub ?></p></div>
    <?php if ($x['money'] > 0): ?><div class="text-right"><div class="font-semibold num text-slate-900"><?= money(round($x['money'])) ?></div><?php if ($note !== ''): ?><div class="text-xs text-slate-600"><?= $note ?></div><?php endif; ?></div><?php endif; ?>
    <?php if ($main || !$x['rows'] || $x['count'] > count($x['rows'])): ?><a href="<?= e($href) ?>" class="btn <?= $main ? 'btn-primary' : '' ?> min-w-32"><?= $btn ?></a><?php endif; ?>
  </div>
<?php };
// এক অর্ডারের সারি: কে, কত টাকা, কতক্ষণ, তারপর কল / WhatsApp / বাড়তি বোতাম
$row = function (array $o, string $when, string $extra = '', string $mark = '') use ($h, $phoneIcon, $waIcon) { $m = $o['msg']; ?>
  <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" data-msg="<?= $h(json_encode(['phone' => $m['phone'], 'tpl' => $m['tpl'], 'vars' => $m['vars']], JSON_UNESCAPED_UNICODE)) ?>" data-msg-url="<?= e(url('orders/' . $o['id'] . '/message')) ?>">
    <div class="min-w-0 flex-1 basis-52"><a href="<?= e(url('orders/' . $o['id'])) ?>" class="font-medium"><?= $h($o['recipient_name']) ?></a> <?= $mark ?>
      <div class="text-xs text-slate-600"><span class="num"><?= $h($o['invoice']) ?></span>, <?= $when ?><span class="text-emerald-800 empty:hidden" data-msg-last><?php if ($m['last']): ?> · <?= te(App\Services\OrderMessage::howLabel((string) $m['last']['status'])) ?>: <?= bn_date((string) $m['last']['created_at'], true) ?><?php endif; ?></span></div></div>
    <div class="num text-sm font-medium"><?= money($o['total']) ?></div>
    <div class="flex flex-wrap gap-1.5 w-full sm:w-auto"><a href="tel:<?= $h($m['phone']) ?>" class="btn btn-sm !py-2 flex-1 sm:flex-none" data-msg-call><?= $phoneIcon ?> Call</a><a href="<?= $h($m['wa']) ?>" target="_blank" rel="noopener" class="btn btn-sm !py-2 !text-green-800 !border-green-700" data-msg-direct aria-label="WhatsApp" title="WhatsApp"><?= $waIcon ?></a><?= $extra ?></div>
  </li>
<?php };
$ask = 'Cancel this order?';
$to = fn(array $o, string $status, string $label, string $cls) => '<form method="post" action="' . te(url('orders/' . $o['id'] . '/status')) . '" class="flex-1 sm:flex-none">' . csrf_field() . '<input type="hidden" name="from" value="todo"><input type="hidden" name="status" value="' . $status . '"><button class="btn btn-sm !py-2 w-full ' . $cls . '"' . ($status === 'cancelled' ? ' data-confirm="' . $ask . '"' : '') . '>' . $label . '</button></form>';
$check = 'Verify';
$list = 'mt-2 divide-y divide-slate-100 border-t border-slate-100';
?>
<section class="card" aria-labelledby="todoTitle">
<?php if (!$T): ?>
  <div class="px-4 py-10 text-center">
    <svg class="w-12 h-12 mx-auto text-emerald-700" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="9.500"/><path d="M7.500 12.500l3 3 6-6.500"/></svg>
    <h2 id="todoTitle" class="mt-3 text-xl font-semibold text-slate-900">Nothing needs you right now</h2>
    <p class="mt-1 text-sm text-slate-600"><?php if ($todo['done']['confirmed'] || $todo['done']['booked']): ?>Today <?= bn($todo['done']['confirmed']) ?> orders confirmed today, <?= bn($todo['done']['booked']) ?> sent to the courier.<?php else: ?>New orders will show up here.<?php endif; ?></p>
  </div>
<?php else: ?>
  <div class="card-h">
    <div class="min-w-0"><h2 id="todoTitle" class="!text-lg">Do these now</h2><p class="text-sm text-slate-600"><?= bn($todo['jobs']) ?> kinds of work left<?php if ($todo['done']['confirmed'] || $todo['done']['booked']): ?>. Today <?= bn($todo['done']['confirmed']) ?> confirmed, <?= bn($todo['done']['booked']) ?> sent to the courier<?php endif; ?></p></div>
    <?php if ($todo['stuck'] > 0): ?><div class="text-right shrink-0"><div class="text-xs text-slate-600">Money waiting</div><div class="text-xl font-semibold num text-slate-900"><?= money(round($todo['stuck'])) ?></div></div><?php endif; ?>
  </div>
  <div class="divide-y divide-slate-200">
  <?php foreach ($T as $key => $x): ?>
    <div class="px-4 py-3.5">
    <?php switch ($key): case 'advance': ?>
      <?php $head($key, 'advance payments to check', 'See if the money reached your bKash or Nagad, then verify', count($x['rows']) === 1 ? url('orders/' . $x['rows'][0]['id']) : url('orders', ['status' => 'new']), 'Check', true, 'Advance'); ?>
      <?php if ($x['count'] > 1): ?><ul class="<?= $list ?>"><?php foreach ($x['rows'] as $o) { $row($o, $ago($o['created_at']), '<a class="btn btn-sm btn-primary !py-2 flex-1 sm:flex-none" href="' . te(url('orders/' . $o['id'])) . '">' . $check . '</a>'); } ?></ul><?php endif; ?>
    <?php break; case 'confirm': ?>
      <?php $head($key, 'new orders to confirm', 'Call to check. If they don\'t pick up, press "No answer" and we\'ll remind you tomorrow', url('orders', ['status' => 'new']), 'See all'); ?>
      <ul class="<?= $list ?>"><?php foreach ($x['rows'] as $o) {
          $mark = $o['risk'] ? '<span class="badge ' . ($o['risk'] === 'risky' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') . '">' . ($o['risk'] === 'risky' ? 'Risky' : 'Caution') . '</span>' : '';
          $row($o, $ago($o['created_at']), $to($o, 'confirmed', 'Confirm', $o['risk'] === 'risky' ? '' : 'btn-primary') . $to($o, 'hold', 'No answer', ''), $mark);
      } ?></ul>
    <?php break; case 'ship': ?>
      <?php $head($key, 'orders to send to the courier', 'Already confirmed, only the booking is left', url('courier', ['all' => 1]), 'Send to courier', true); ?>
    <?php break; case 'hold': ?>
      <?php $head($key, 'orders on hold to call again', 'No one has contacted them today', url('orders', ['status' => 'hold']), 'See all'); ?>
      <ul class="<?= $list ?>"><?php foreach ($x['rows'] as $o) { $row($o, $ago($o['created_at']), $to($o, 'confirmed', 'Confirm', 'btn-primary') . $to($o, 'cancelled', 'Cancel', '')); } ?></ul>
    <?php break; case 'incomplete': ?>
      <?php $head($key, 'unfinished orders to call', 'They left a number but did not finish the order', url('incomplete-orders'), 'See all', false, 'could be won'); ?>
      <ul class="<?= $list ?>"><?php foreach ($x['rows'] as $i): ?>
        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5" data-row>
          <div class="min-w-0 flex-1 basis-52"><span class="font-medium"><?php if ($i['name']): ?><?= $h($i['name']) ?><?php else: ?>No name given<?php endif; ?></span><div class="text-xs text-slate-600"><span class="num"><?= $h($i['phone']) ?></span>, <?= $ago($i['created_at']) ?> <span class="text-emerald-800 hidden" data-contacted></span></div></div>
          <?php if ($i['total'] > 0): ?><div class="num text-sm font-medium"><?= money($i['total']) ?></div><?php endif; ?>
          <div class="flex gap-1.5 w-full sm:w-auto"><a href="tel:<?= $h($i['phone']) ?>" class="btn btn-sm btn-primary !py-2 flex-1 sm:flex-none" data-contact="<?= e(url('incomplete-orders/' . $i['id'] . '/contact')) ?>" data-how="call"><?= $phoneIcon ?> Call</a>
            <form method="post" action="<?= e(url('incomplete-orders/' . $i['id'] . '/convert')) ?>" class="flex-1 sm:flex-none"><?= csrf_field() ?><button class="btn btn-sm !py-2 w-full">Take order</button></form></div>
        </li><?php endforeach; ?></ul>
    <?php break; case 'messenger': ?>
      <?php $head($key, 'Messenger orders to review', 'Name and number are filled in from the inbox, just check and save', url('messenger'), 'Take order', false, 'could be won'); ?>
    <?php break; case 'whatsapp': ?>
      <?php $head($key, 'WhatsApp chats to answer', 'Customer messages are unread', url('inbox'), 'Reply', true); ?>
    <?php break; case 'stock': ?>
      <?php $head($key, 'products to restock', 'Running out, or not enough for waiting orders', url('products'), 'See products', false, 'held in orders'); ?>
      <ul class="<?= $list ?>"><?php foreach ($x['rows'] as $p): ?>
        <li class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2.5">
          <div class="min-w-0 flex-1 basis-52"><a href="<?= e(url('products/' . $p['id'] . '/edit')) ?>" class="font-medium"><?= $h($p['name']) ?></a><div class="text-xs text-slate-600">In stock <?= bn($p['stock']) ?><?php if ($p['orders'] > 0): ?>, <?= bn($p['orders']) ?> orders need <?= bn($p['need']) ?><?php endif; ?></div></div>
          <?php if ($p['money'] > 0): ?><div class="num text-sm font-medium"><?= money($p['money']) ?></div><?php endif; ?>
          <form method="post" action="<?= e(url('products/' . $p['id'] . '/stock')) ?>" class="flex gap-1.5 w-full sm:w-auto"><?= csrf_field() ?><input type="hidden" name="from" value="todo"><input type="hidden" name="reason" value="purchase"><input name="qty" type="number" min="1" max="100000" required inputmode="numeric" class="input !py-1.5 flex-1 sm:!w-24 sm:flex-none" placeholder="Quantity" aria-label="<?= $h($p['name']) ?>: how many arrived"><button class="btn btn-sm !py-2">Add stock</button></form>
        </li><?php endforeach; ?></ul>
    <?php break; case 'parcel': ?>
      <?php $head($key, 'parcels are stuck, follow up', 'On hold at the courier, or not delivered in 5 days', url('shipments'), 'See all', false, 'COD'); ?>
      <ul class="<?= $list ?>"><?php foreach ($x['rows'] as $o) { $row($o, te(ucfirst((string) $o['courier'])) . ', ' . $ago($o['booked_at']), '', $o['ship_status'] === 'hold' ? '<span class="badge bg-amber-100 text-amber-800">On hold:</span>' : ''); } ?></ul>
    <?php break; case 'cod': ?>
      <?php $head($key, 'parcels the courier has not paid for', bn($x['days']) . ' days overdue, talk to the courier', url('cod'), 'Match COD', true, 'Owed'); ?>
    <?php break; case 'returns': ?>
      <?php $head($key, 'returned parcels to receive', 'Due back for over 3 days. Mark them when they arrive', url('returns'), 'Receive', false, 'Product price'); ?>
    <?php break; case 'old': ?>
      <?php $head($key, 'old orders still marked "New"', 'Over 3 days old. If they were sent or cancelled, set the right status', url('orders', ['status' => 'new', 'to' => $x['to']]), 'Tidy up'); ?>
    <?php endswitch; ?>
    </div>
  <?php endforeach; ?>
  </div>
<?php endif; ?>
</section>
<?php if (can('orders.confirm')): ?><?= App\Core\View::partial('orders/_message', ['msgTpls' => $msgTpls, 'smsReady' => $smsReady]) ?><?php endif; ?>
