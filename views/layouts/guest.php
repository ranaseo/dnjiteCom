<!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'DNJ IT eCom') ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<?php include BASE_PATH . '/views/layouts/_app_head.php'; ?>
</head>
<body class="min-h-screen bg-gradient-to-br from-emerald-950 via-emerald-900 to-slate-900">
<div class="min-h-screen grid lg:grid-cols-2">
  <section class="hidden lg:flex flex-col justify-center px-14 text-emerald-50">
    <img src="<?= e(asset('app/logo-light.svg')) ?>" width="1741" height="355" alt="DNJ IT eCom" class="h-14 w-auto self-start mb-10">
    <h1 class="text-4xl font-semibold leading-tight text-white">অর্ডার থেকে টাকা হাতে পাওয়া পর্যন্ত,<br>সব এক জায়গায়</h1>
    <ul class="mt-8 space-y-3 text-emerald-100/90">
      <li>✓ সব চ্যানেলের অর্ডার এক তালিকায়, মেসেজ পেস্ট করলেই ফর্ম পূরণ</li>
      <li>✓ ফোন নম্বর দিয়ে ফ্রড চেক — Steadfast, Pathao ও নিজস্ব ডেটা</li>
      <li>✓ একসাথে কুরিয়ার বুকিং ও লেবেল প্রিন্ট</li>
      <li>✓ COD মিলানো আর আসল লাভের হিসাব</li>
    </ul>
  </section>
  <main class="flex items-center justify-center p-6">
    <div class="w-full max-w-md">
      <div class="flex items-center justify-end mb-4"><img src="<?= e(asset('app/logo-light.svg')) ?>" width="1741" height="355" alt="DNJ IT eCom" class="h-9 w-auto mr-auto lg:hidden"><form action="<?= e(url('lang')) ?>" method="post" class="inline-flex rounded-lg border border-emerald-700 bg-emerald-950/40 p-0.5 text-xs shrink-0" aria-label="ভাষা"><?= csrf_field() ?>
        <?php foreach (['bn' => 'বাংলা', 'en' => 'English'] as $lc => $ln): $lon = App\Services\Lang::current() === $lc; ?><button name="lang" value="<?= $lc ?>" <?= $lon ? 'aria-current="true"' : '' ?> class="px-2 py-1 rounded-md cursor-pointer <?= $lon ? 'bg-white text-emerald-900 font-semibold' : 'text-emerald-100 hover:text-white' ?>"><?= $ln ?></button><?php endforeach; ?>
      </form></div>
      <?php foreach (flashes() as $f): ?>
        <div class="mb-4 rounded-lg px-4 py-3 text-sm border <?= $f['type'] === 'error' ? 'bg-rose-50 border-rose-200 text-rose-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800' ?>"><?= e($f['message']) ?></div>
      <?php endforeach; ?>
      <?= $content ?>
      <p class="text-center text-xs text-emerald-200/60 mt-6">© <?= bn(date('Y')) ?> DNJ IT</p>
    </div>
  </main>
</div>
<?= App\Core\View::partial('layouts/_install') ?>
</body>
</html>
