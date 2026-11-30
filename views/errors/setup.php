<div class="card p-7 space-y-4">
  <h1 class="text-xl font-semibold text-slate-900">সেটআপ প্রায় শেষ</h1>
  <p class="text-sm text-slate-600">প্যানেল চালু করতে Vercel-এ নিচের Environment Variable গুলো যোগ করুন:<br><b>Project → Settings → Environment Variables</b>, তারপর <b>Deployments → Redeploy</b>।</p>
  <?php foreach ($missing as $name => $value): ?>
    <div class="rounded-lg border border-slate-200 p-3 text-sm space-y-1">
      <div class="font-mono font-semibold"><?= e($name) ?></div>
      <?php if ($name === 'DATABASE_URL'): ?>
        <p class="text-slate-600">Vercel → Storage → Neon (PostgreSQL) Install করে এই প্রজেক্টের সাথে Connect করুন — নিজে থেকে বসে যাবে।</p>
      <?php else: ?>
        <p class="text-slate-600"><?= $name === 'APP_KEY' ? 'এনক্রিপশন কী — একবার বসিয়ে আর কখনো বদলাবেন না, কোথাও লিখে রাখুন।' : 'Cron সুরক্ষার গোপন লেখা।' ?> এই মানটা কপি করুন:</p>
        <div class="font-mono text-xs break-all bg-slate-50 border rounded px-2 py-1.5 select-all"><?= e($value) ?></div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  <p class="text-xs text-slate-500">পেজ রিফ্রেশ করলে নতুন মান তৈরি হবে — যেকোনো একটা ব্যবহার করলেই চলবে।</p>
</div>
