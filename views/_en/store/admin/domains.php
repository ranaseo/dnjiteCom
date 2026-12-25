<?php
use App\Services\DomainService;
include __DIR__ . '/_nav.php';
$badge = ['active' => 'bg-green-100 text-green-800', 'pending' => 'bg-amber-100 text-amber-800', 'manual' => 'bg-sky-100 text-sky-800', 'error' => 'bg-rose-100 text-rose-800'];
?>
<div class="card card-b">
  <div class="text-sm text-slate-500">Default address (always works)</div>
  <?php if ($defaultUrl): ?><a href="<?= e($defaultUrl) ?>" target="_blank" rel="noopener" class="font-semibold text-emerald-700 break-all"><?= te(preg_replace('#^https://#', '', $defaultUrl)) ?> ↗</a>
  <?php else: ?><div>First set the <a href="<?= e(url('store')) ?>" class="text-emerald-700">store link</a> .</div><?php endif; ?>
</div>

<form method="post" action="<?= e(url('store/domains')) ?>" class="card card-b space-y-2 max-w-2xl">
  <?= csrf_field() ?><h2 class="font-semibold">Connect your own domain</h2>
  <div class="flex gap-2"><input name="host" class="input font-mono" placeholder="www.myshop.com" required><button class="btn btn-primary shrink-0">Connect</button></div>
  <p class="hint">Buy the domain first (Namecheap, Hostinger, a Bangladeshi registrar, etc.). Using www is best, because then you only need a CNAME record. SSL (https) is free and turns on by itself.</p>
</form>

<?php foreach ($rows as $d): $dns = DomainService::dnsHelp($d['host']); ?>
<div class="card card-b space-y-3">
  <div class="flex flex-wrap items-center gap-2">
    <span class="font-semibold font-mono break-all"><?= te($d['host']) ?></span>
    <span class="badge <?= $badge[$d['status']] ?? '' ?>"><?= te(DomainService::STATUSES[$d['status']] ?? $d['status']) ?></span>
    <div class="ml-auto flex gap-2">
      <?php if ($d['status'] === 'active'): ?><a href="https://<?= e($d['host']) ?>" target="_blank" rel="noopener" class="btn btn-sm">Open ↗</a><?php endif; ?>
      <form method="post" action="<?= e(url('store/domains/' . $d['id'] . '/check')) ?>"><?= csrf_field() ?><button class="btn btn-sm">Check again</button></form>
      <form method="post" action="<?= e(url('store/domains/' . $d['id'] . '/delete')) ?>" data-confirm="Remove this domain?"><?= csrf_field() ?><button class="btn btn-sm text-rose-700">Remove</button></form>
    </div>
  </div>
  <?php if ($d['last_error']): ?><div class="text-sm text-rose-700"><?= te($d['last_error']) ?></div><?php endif; ?>
  <?php if ($d['status'] !== 'active'): ?>
  <div class="text-sm text-slate-600">Add this record in your domain's DNS settings:</div>
  <div class="overflow-x-auto"><table class="tbl"><tr><th>Type</th><th>Name / Host</th><th>Value / Points to</th><th>TTL</th></tr>
    <tr><td class="font-mono"><?= te($dns['type']) ?></td><td class="font-mono"><?= te($dns['name']) ?></td><td class="font-mono"><?= te($dns['value']) ?> <button type="button" class="text-xs text-emerald-700" data-copy="<?= e($dns['value']) ?>">Copy</button></td><td>Auto / 3600</td></tr>
  </table></div>
  <?php if ($dns['type'] === 'CNAME'): ?><p class="hint">To make the root domain (<?= te(preg_replace('/^www\./', '', $d['host'])) ?>) work too, forward it to www with "URL redirect/forwarding" at your registrar, or add an A record @ → 76.76.21.21 and connect that domain here as well.</p><?php endif; ?>
  <p class="hint">Delete any old A/CNAME record with the same name. DNS takes from a few minutes to a few hours to spread; then click "Check again".</p>
  <?php endif; ?>
</div>
<?php endforeach; ?>
