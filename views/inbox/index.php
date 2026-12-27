<?php use App\Services\OrderStatus; $raw = fn($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8'); ?>
<?php if (!$connected && !$chats && !$chat): ?>
<h1 class="text-xl font-semibold text-slate-900">WhatsApp ইনবক্স</h1>
<div class="card card-b max-w-2xl space-y-3">
  <h2 class="font-semibold">এখনো কোনো নম্বর যুক্ত হয়নি</h2>
  <p class="text-slate-700">দোকানের WhatsApp নম্বর যুক্ত করলে গ্রাহকের সব মেসেজ এখানে আসবে। টিমের সবাই এক জায়গা থেকে উত্তর দিতে পারবে, চ্যাট থেকেই অর্ডার বানানো যাবে।</p>
  <?php if (can('settings.manage')): ?><a class="btn btn-primary" href="<?= e(url('inbox/setup')) ?>">নম্বর যুক্ত করুন</a><?php else: ?><p class="text-sm text-slate-600">মালিককে নম্বর যুক্ত করতে বলুন।</p><?php endif; ?>
</div>
<?php else: ?>
<div class="card overflow-hidden grid lg:grid-cols-[20rem_minmax(0,1fr)] h-[calc(100dvh-10.5rem)] lg:h-[calc(100dvh-7rem)]" data-inbox data-poll="<?= e(url('inbox/poll', array_filter(['q' => $q, 'show' => $show]))) ?>" data-chat="<?= $chat ? (int) $chat['id'] : 0 ?>">
  <section class="<?= $chat ? 'hidden lg:flex' : 'flex' ?> flex-col min-h-0 lg:border-r border-slate-200" aria-label="চ্যাটের তালিকা">
    <div class="p-3 space-y-2 border-b border-slate-200">
      <div class="flex items-center justify-between gap-2"><h1 class="font-semibold text-lg text-slate-900">WhatsApp ইনবক্স</h1><?php if (can('settings.manage')): ?><a class="btn btn-sm" href="<?= e(url('inbox/setup')) ?>">নম্বর</a><?php endif; ?></div>
      <form action="<?= e(url('inbox')) ?>"><input name="q" class="input" value="<?= $raw($q) ?>" placeholder="নাম, নম্বর বা মেসেজ খুঁজুন" aria-label="নাম, নম্বর বা মেসেজ খুঁজুন"><?php if ($show): ?><input type="hidden" name="show" value="unread"><?php endif; ?></form>
      <div class="flex gap-1 bg-slate-100 rounded-lg p-1"><a class="tab flex-1 text-center <?= $show ? '' : 'tab-on' ?>" href="<?= e(url('inbox')) ?>">সব</a><a class="tab flex-1 text-center <?= $show ? 'tab-on' : '' ?>" href="<?= e(url('inbox', ['show' => 'unread'])) ?>">না পড়া</a></div>
    </div>
    <div class="flex-1 overflow-y-auto" data-inbox-list><?php $active = $chat['id'] ?? 0; include __DIR__ . '/_list.php'; ?></div>
  </section>
  <section class="<?= $chat ? 'flex' : 'hidden lg:flex' ?> flex-col min-h-0 min-w-0" aria-label="কথোপকথন">
  <?php if (!$chat): ?>
    <div class="m-auto text-center text-slate-600 px-6"><p class="font-medium text-slate-900">একটা চ্যাট বাছাই করুন</p><p class="text-sm mt-1">বাঁ পাশ থেকে গ্রাহকের নামে চাপুন।</p></div>
  <?php else: ?>
    <header class="flex flex-wrap items-center gap-2 px-3 py-2.5 border-b border-slate-200">
      <a href="<?= e(url('inbox')) ?>" class="btn btn-sm lg:hidden">← সব চ্যাট</a>
      <div class="min-w-0 mr-auto"><h2 class="font-semibold truncate"><?= $raw($chat['name'] ?: ($chat['phone'] ?: 'গ্রাহক')) ?></h2><div class="text-sm text-slate-600 num"><?= $raw($chat['phone'] ?: (ctype_digit((string) $chat['contact']) ? '+' . $chat['contact'] : '')) ?><?php if (!ctype_digit((string) $chat['contact'])): ?>নম্বর লুকানো<?php endif; ?></div></div>
      <?php if ($chat['phone']): ?><a class="btn btn-sm" href="tel:<?= $raw($chat['phone']) ?>">কল</a><?php endif; ?>
      <form method="post" action="<?= e(url('inbox/' . $chat['id'] . '/order')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-primary">অর্ডার বানান</button></form>
      <?php if ($orders): ?><div class="w-full flex flex-wrap gap-1.5 text-sm"><?php foreach ($orders as $o): ?><a class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 px-2 py-0.5" href="<?= e(url('orders/' . $o['id'])) ?>"><?= $raw($o['invoice']) ?> <?= status_badge($o['status']) ?></a><?php endforeach; ?></div><?php endif; ?>
    </header>
    <div class="flex-1 overflow-y-auto bg-slate-50 p-3 space-y-2" data-inbox-msgs data-last="<?= $msgs ? (int) end($msgs)['id'] : 0 ?>" role="log" aria-label="মেসেজ">
      <?php foreach ($msgs as $m) { include __DIR__ . '/_bubble.php'; } ?>
    </div>
    <div class="border-t border-slate-200 p-3">
      <p class="text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-3 py-2 <?= $canReply ? 'hidden' : '' ?>" data-inbox-closed>গ্রাহকের শেষ মেসেজের ২৪ ঘণ্টা পেরিয়ে গেছে। WhatsApp-এর নিয়মে এখন এখান থেকে লেখা যাবে না, গ্রাহক আবার লিখলে পারবেন। দরকার হলে কল করুন।</p>
      <form method="post" enctype="multipart/form-data" action="<?= e(url('inbox/' . $chat['id'] . '/send')) ?>" class="space-y-2 <?= $canReply ? '' : 'hidden' ?>" data-inbox-send><?= csrf_field() ?>
        <?php if ($ready): ?><div class="flex gap-1.5 overflow-x-auto pb-1" role="group" aria-label="রেডি লেখা"><?php foreach ($ready as $rd): ?><button type="button" class="btn btn-sm whitespace-nowrap shrink-0" data-ready="<?= $raw($rd['text']) ?>"><?= $raw($rd['label']) ?></button><?php endforeach; ?></div><?php endif; ?>
        <div class="flex items-end gap-2">
          <label class="btn cursor-pointer shrink-0">ছবি<input type="file" name="image" accept="image/jpeg,image/png" class="sr-only"></label>
          <textarea name="text" rows="1" maxlength="4000" class="input flex-1 min-w-0 max-h-40" placeholder="উত্তর লিখুন" aria-label="উত্তর লিখুন"></textarea>
          <button class="btn btn-primary shrink-0">পাঠান</button>
        </div>
        <p class="text-sm" role="status" data-inbox-status></p>
      </form>
    </div>
  <?php endif; ?>
  </section>
</div>
<?php endif; ?>
