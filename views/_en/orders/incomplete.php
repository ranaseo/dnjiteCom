<?php
use App\Services\IncompleteService;
$icon = '<svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.4-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3z"/></svg>';
?>
<div>
  <h1 class="text-xl font-semibold text-slate-900">Incomplete orders</h1>
  <p class="text-sm text-slate-500">These people entered a phone number at your website checkout but left without ordering. Many will order if you call them.</p>
</div>

<?php if (!$hasSnippet): ?>
<div class="card card-b bg-amber-50 border-amber-200 text-sm text-amber-900">
  No incomplete orders are coming from a website yet. <b>Settings → Website connection</b>has a small script next to your store. Add it to your website and the list will appear here.
  <?php if (can('settings.manage')): ?><a href="<?= e(url('settings', ['tab' => 'integrations'])) ?>" class="underline ml-1">Go there →</a><?php endif; ?>
</div>
<?php endif; ?>

<?php if ((int) $won['c'] > 0): ?>
<div class="card card-b text-sm">Orders won back after contact in the last 30 days: <b><?= bn($won['c']) ?></b>, total <b><?= money($won['t']) ?></b></div>
<?php endif; ?>

<div class="flex gap-1 overflow-x-auto bg-slate-100 rounded-xl p-1">
  <?php foreach (IncompleteService::STATUSES as $k => $label): ?>
    <a href="<?= e(url('incomplete-orders', ['status' => $k])) ?>" class="tab <?= $status === $k ? 'tab-on' : '' ?>"><?= te($label) ?> <span class="text-xs text-slate-400"><?= bn($counts[$k] ?? 0) ?></span></a>
  <?php endforeach; ?>
</div>

<?php if ($status === 'open' && $typing > 0): ?>
<p class="text-sm text-slate-600">At checkout right now: <b><?= bn($typing) ?></b>। <?= bn($delay) ?> minutes without an order and they appear here.</p>
<?php endif; ?>

<div class="card divide-y divide-slate-100">
  <?php if (!$rows): ?><div class="text-center text-slate-500 py-10">Nothing here</div><?php endif; ?>
  <?php foreach ($rows as $r): $items = json_decode((string) $r['items'], true) ?: []; $h = $history[$r['phone']] ?? null; $m = (int) floor((time() - strtotime((string) $r['updated_at'])) / 60); $open = $r['status'] === 'open'; ?>
  <div class="p-4 grid gap-3 md:grid-cols-[minmax(0,4fr)_minmax(0,5fr)_auto] md:gap-6" data-row>
    <div class="min-w-0">
      <div class="flex items-baseline gap-2 flex-wrap"><span class="font-semibold text-slate-900"><?php if ($r['name']): ?><?= te($r['name']) ?><?php else: ?>No name given<?php endif; ?></span>
        <span class="text-xs text-slate-500"><?php if ($m < 60): ?><?= bn($m) ?> min ago<?php elseif ($m < 1440): ?><?= bn(intdiv($m, 60)) ?> h ago<?php else: ?><?= bn_date((string) $r['updated_at'], true) ?><?php endif; ?></span></div>
      <div class="font-mono"><?= te($r['phone']) ?></div>
      <?php if ($r['address']): ?><div class="text-sm text-slate-600"><?= te($r['address']) ?></div><?php endif; ?>
      <div class="text-xs text-slate-500 mt-1"><?php if ($h): ?><?= bn($h['orders']) ?> orders, <?= bn($h['delivered']) ?> delivered<?php else: ?>New customer<?php endif; ?></div>
    </div>
    <div class="min-w-0 text-sm">
      <?php foreach ($items as $i): ?><div><b class="font-medium text-slate-900"><?= te($i['name']) ?></b> × <?= bn($i['qty']) ?><?php if (($i['options'] ?? '') !== ''): ?><span class="block text-slate-600"><?= te($i['options']) ?></span><?php endif; ?></div><?php endforeach; ?>
      <?php if (!$items): ?><div class="text-slate-500">Product not known</div><?php endif; ?>
      <?php if ($r['details']): ?><div class="text-slate-600 mt-0.5"><?= te($r['details']) ?></div><?php endif; ?>
      <?php if ((float) $r['total'] > 0): ?><div class="font-semibold num mt-1"><?= money($r['total']) ?></div><?php endif; ?>
    </div>
    <div class="md:w-64">
      <?php if ($open): ?>
      <div class="grid grid-cols-2 gap-2">
        <a href="tel:<?= e($r['phone']) ?>" class="btn btn-primary !py-3 md:!py-2" data-contact="<?= e(url('incomplete-orders/' . $r['id'] . '/contact')) ?>" data-how="call">Call</a>
        <a href="<?= e($r['wa']) ?>" target="_blank" rel="noopener" class="btn !py-3 md:!py-2 !text-green-800 !border-green-700" data-contact="<?= e(url('incomplete-orders/' . $r['id'] . '/contact')) ?>" data-how="whatsapp"><?= $icon ?> WhatsApp</a>
        <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/convert')) ?>"><?= csrf_field() ?><button class="btn w-full">Create order</button></form>
        <form method="post" action="<?= e(url('incomplete-orders/' . $r['id'] . '/dismiss')) ?>"><?= csrf_field() ?><button class="btn w-full">Dismiss</button></form>
      </div>
      <p class="text-xs text-amber-800 mt-2 <?= $r['contacted_at'] ? '' : 'hidden' ?>" data-contacted><?php if ($r['contacted_at']): ?><?= $r['contact_how'] === 'whatsapp' ? 'WhatsApp opened' : 'Called' ?>: <?= bn_date((string) $r['contacted_at'], true) ?><?php if ($r['contacted_name']): ?>, <?= te($r['contacted_name']) ?><?php endif; ?><?php if ((int) $r['contacts'] > 1): ?> (<?= bn($r['contacts']) ?> times)<?php endif; ?><?php endif; ?></p>
      <?php elseif ($r['status'] === 'converted' && $r['order_id']): ?>
        <a href="<?= e(url('orders/' . $r['order_id'])) ?>" class="text-sm">View order →</a>
      <?php endif; ?>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<p class="hint">When the same number orders later (on the website or in the panel), it changes to "Ordered" here by itself.</p>

<?php if (can('settings.manage')): ?>
<details class="card"><summary class="card-b cursor-pointer font-medium">Change the message and timing</summary>
  <form method="post" action="<?= e(url('incomplete-orders/settings')) ?>" class="card-b pt-0 space-y-3 max-w-2xl"><?= csrf_field() ?>
    <div><label class="label" for="ic-msg">Ready WhatsApp message</label><textarea id="ic-msg" name="incomplete_message" rows="5" maxlength="1000" class="input"><?= e($template) ?></textarea>
      <p class="hint">Filled in for you: <code>{name}</code> <code>{shop}</code> <code>{product}</code> <code>{link}</code>. Save it empty to bring back the original message.</p></div>
    <div><label class="label" for="ic-del">Minutes before it appears in the list</label><input id="ic-del" name="incomplete_delay" type="number" min="5" max="240" class="input num max-w-32" value="<?= (int) $delay ?>"></div>
    <button class="btn btn-primary">Save</button>
  </form>
</details>
<?php endif; ?>
