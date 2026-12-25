<div class="card p-7 space-y-4">
  <h1 class="text-xl font-semibold text-slate-900">Setup is almost done</h1>
  <p class="text-sm text-slate-600">To start the panel, add these Environment Variables in Vercel:<br><b>Project → Settings → Environment Variables</b>, then <b>Deployments → Redeploy</b>।</p>
  <?php foreach ($missing as $name => $value): ?>
    <div class="rounded-lg border border-slate-200 p-3 text-sm space-y-1">
      <div class="font-mono font-semibold"><?= te($name) ?></div>
      <?php if ($name === 'DATABASE_URL'): ?>
        <p class="text-slate-600">Vercel → Storage → Neon (PostgreSQL): install it and connect it to this project. The value is added automatically.</p>
      <?php else: ?>
        <p class="text-slate-600"><?= $name === 'APP_KEY' ? 'Encryption key. Set it once and never change it. Keep a copy somewhere safe.' : 'Secret text that protects the cron job.' ?> Copy this value:</p>
        <div class="font-mono text-xs break-all bg-slate-50 border rounded px-2 py-1.5 select-all"><?= te($value) ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <p class="text-xs text-slate-500">Refreshing the page creates a new value. Any one of them works.</p>
</div>
