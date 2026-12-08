<?php
use App\Services\DomainService;
include __DIR__ . '/_nav.php';
$badge = ['active' => 'bg-green-100 text-green-800', 'pending' => 'bg-amber-100 text-amber-800', 'manual' => 'bg-sky-100 text-sky-800', 'error' => 'bg-rose-100 text-rose-800'];
?>
<div class="card card-b">
  <div class="text-sm text-slate-500">ডিফল্ট ঠিকানা (সবসময় কাজ করবে)</div>
  <?php if ($defaultUrl): ?><a href="<?= e($defaultUrl) ?>" target="_blank" rel="noopener" class="font-semibold text-emerald-700 break-all"><?= e(preg_replace('#^https://#', '', $defaultUrl)) ?> ↗</a>
  <?php else: ?><div>আগে <a href="<?= e(url('store')) ?>" class="text-emerald-700">স্টোরের লিংক</a> ঠিক করুন।</div><?php endif; ?>
</div>

<form method="post" action="<?= e(url('store/domains')) ?>" class="card card-b space-y-2 max-w-2xl">
  <?= csrf_field() ?><h2 class="font-semibold">নিজের ডোমেইন যুক্ত করুন</h2>
  <div class="flex gap-2"><input name="host" class="input font-mono" placeholder="www.myshop.com" required><button class="btn btn-primary shrink-0">যুক্ত করুন</button></div>
  <p class="hint">ডোমেইন আগে কিনে রাখুন (Namecheap, Hostinger, বাংলাদেশি রেজিস্ট্রার ইত্যাদি)। www সহ দেওয়াই ভালো — তাহলে CNAME রেকর্ড দিলেই হয়। SSL (https) ফ্রি, নিজে থেকে চালু হবে।</p>
</form>

<?php foreach ($rows as $d): $dns = DomainService::dnsHelp($d['host']); ?>
<div class="card card-b space-y-3">
  <div class="flex flex-wrap items-center gap-2">
    <span class="font-semibold font-mono break-all"><?= e($d['host']) ?></span>
    <span class="badge <?= $badge[$d['status']] ?? '' ?>"><?= e(DomainService::STATUSES[$d['status']] ?? $d['status']) ?></span>
    <div class="ml-auto flex gap-2">
      <?php if ($d['status'] === 'active'): ?><a href="https://<?= e($d['host']) ?>" target="_blank" rel="noopener" class="btn btn-sm">খুলুন ↗</a><?php endif; ?>
      <form method="post" action="<?= e(url('store/domains/' . $d['id'] . '/check')) ?>"><?= csrf_field() ?><button class="btn btn-sm">আবার যাচাই</button></form>
      <form method="post" action="<?= e(url('store/domains/' . $d['id'] . '/delete')) ?>" data-confirm="এই ডোমেইন সরাবেন?"><?= csrf_field() ?><button class="btn btn-sm text-rose-700">সরান</button></form>
    </div>
  </div>
  <?php if ($d['last_error']): ?><div class="text-sm text-rose-700"><?= e($d['last_error']) ?></div><?php endif; ?>
  <?php if ($d['status'] !== 'active'): ?>
  <div class="text-sm text-slate-600">ডোমেইনের DNS সেটিংসে এই রেকর্ডটা বসান:</div>
  <div class="overflow-x-auto"><table class="tbl"><tr><th>Type</th><th>Name / Host</th><th>Value / Points to</th><th>TTL</th></tr>
    <tr><td class="font-mono"><?= e($dns['type']) ?></td><td class="font-mono"><?= e($dns['name']) ?></td><td class="font-mono"><?= e($dns['value']) ?> <button type="button" class="text-xs text-emerald-700" data-copy="<?= e($dns['value']) ?>">কপি</button></td><td>Auto / 3600</td></tr>
  </table></div>
  <?php if ($dns['type'] === 'CNAME'): ?><p class="hint">মূল ডোমেইন (<?= e(preg_replace('/^www\./', '', $d['host'])) ?>) খুললেও যেন আসে, সেজন্য রেজিস্ট্রারে "URL redirect/forwarding" দিয়ে www-তে পাঠিয়ে দিন, অথবা A রেকর্ড @ → 76.76.21.21 বসিয়ে সেটাও এখানে যুক্ত করুন।</p><?php endif; ?>
  <p class="hint">আগের কোনো A/CNAME রেকর্ড একই নামে থাকলে মুছে দিন। DNS ছড়াতে কয়েক মিনিট থেকে কয়েক ঘণ্টা লাগে — তারপর "আবার যাচাই" চাপুন।</p>
  <?php endif; ?>
</div>
<?php endforeach; ?>
