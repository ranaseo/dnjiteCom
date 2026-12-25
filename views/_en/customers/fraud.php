<?php use App\Services\FraudService; ?>
<h1 class="text-xl font-semibold text-slate-900">Fraud check</h1>
<form class="card card-b flex flex-wrap gap-3 items-end">
  <div class="flex-1 min-w-56"><label class="label" for="phone">Customer's mobile number</label><input id="phone" name="phone" class="input num text-lg" inputmode="tel" value="<?= e($phone ?? ($_GET['phone'] ?? '')) ?>" placeholder="01XXXXXXXXX" autofocus></div>
  <button class="btn btn-primary !py-2.5">Check</button>
  <?php if ($result): ?><a href="<?= e(url('fraud', ['phone' => $phone, 'refresh' => 1])) ?>" class="btn !py-2.5">↻ Fetch again</a><?php endif; ?>
</form>

<?php if ($result): [$lvLabel, $lvClass, $lvAdvice] = FraudService::LEVELS[$result['level']]; ?>
  <div class="grid lg:grid-cols-3 gap-4">
    <div class="card card-b lg:col-span-1 flex flex-col items-center text-center gap-3">
      <?php $rate = $result['rate']; $deg = $rate === null ? 0 : $rate * 3.6; $col = ['safe' => '#16a34a', 'caution' => '#d97706', 'risky' => '#e11d48', 'new' => '#0284c7'][$result['level']]; ?>
      <div class="w-40 h-40 rounded-full grid place-items-center" style="background: conic-gradient(<?= $col ?> <?= $deg ?>deg, #e2e8f0 0)">
        <div class="w-32 h-32 rounded-full bg-white grid place-items-center">
          <div><div class="text-3xl font-bold num" style="color: <?= $col ?>"><?= $rate === null ? '—' : bn($rate) . '%' ?></div><div class="text-xs text-slate-500">Successful deliveries</div></div>
        </div>
      </div>
      <span class="badge ring-1 text-sm px-3 py-1 <?= $lvClass ?>"><?= te($lvLabel) ?></span>
      <p class="text-sm text-slate-600"><?= te($lvAdvice) ?></p>
      <div class="text-sm num">Total <?= bn($result['total']) ?> · Delivered <?= bn($result['delivered']) ?> · Returned <?= bn($result['returned']) ?></div>
      <?php if ($result['blocked_by']): ?><p class="text-sm text-rose-700 font-medium"><?= bn($result['blocked_by']) ?> shop(s) have blocked this number</p><?php endif; ?>
      <?php if ($result['cancelled_here'] ?? 0): ?><p class="text-xs text-slate-500">In your shop, <?= bn($result['cancelled_here']) ?> order(s) were cancelled</p><?php endif; ?>
    </div>
    <div class="card lg:col-span-2">
      <div class="card-h"><h2>By source</h2><span class="text-xs text-slate-500">Courier data is cached for 24 hours</span></div>
      <table class="tbl">
        <thead><tr><th>Source</th><th class="text-right">Total</th><th class="text-right">Delivered</th><th class="text-right">Returned/cancelled</th><th class="text-right">Success</th></tr></thead>
        <tbody>
        <?php foreach ($result['sources'] as $key => $s): ?>
          <tr>
            <td class="font-medium"><?= te($s['label']) ?>
              <?php if (!empty($s['extra']['level'])): ?><div class="text-xs text-slate-500">Steadfast level: <?= te(is_scalar($s['extra']['level']) ? $s['extra']['level'] : '') ?><?= isset($s['extra']['total_reports']) ? ' · Reports ' . bn((int) $s['extra']['total_reports']) : '' ?></div><?php endif; ?>
            </td>
            <td class="text-right num"><?= bn($s['total']) ?></td>
            <td class="text-right num text-green-700"><?= bn($s['delivered']) ?></td>
            <td class="text-right num text-rose-700"><?= bn($s['returned']) ?></td>
            <td class="text-right num"><?= $s['total'] ? bn((int) round($s['delivered'] * 100 / $s['total'])) . '%' : '—' ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php if ($result['errors']): ?>
        <div class="px-4 py-3 text-xs text-amber-800 bg-amber-50 border-t border-amber-100"><?php foreach ($result['errors'] as $er): ?><div>⚠ <?= te($er) ?></div><?php endforeach; ?></div>
      <?php endif; ?>
      <?php if (count($result['sources']) === 1): ?>
        <p class="px-4 py-3 text-xs text-slate-500 border-t border-slate-100">Add your Steadfast or Pathao API key in Settings to see courier data here too.</p>
      <?php endif; ?>
      <?php if ($customer): ?>
        <div class="px-4 py-3 border-t border-slate-100 text-sm flex flex-wrap items-center gap-2">
          Your customer: <a href="<?= e(url('customers/' . $customer['id'])) ?>" class="font-medium"><?= te($customer['name']) ?></a>
          <?php if ((int) $customer['is_blocked'] === 1): ?><span class="badge bg-rose-600 text-white">Blocked</span><?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
