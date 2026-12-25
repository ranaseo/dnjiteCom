<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= te($title ?? 'DNJ IT eCom') ?></title>
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
</head>
<body class="bg-slate-50 text-slate-800">
<header class="bg-white border-b border-slate-200">
  <div class="max-w-3xl mx-auto px-5 py-4 flex items-center gap-3">
    <div class="w-9 h-9 rounded-lg bg-emerald-600 text-white grid place-items-center font-bold">D</div>
    <div class="font-semibold">DNJ IT eCom</div>
    <nav class="ml-auto flex gap-4 text-sm text-slate-600">
      <a href="<?= e(url('privacy')) ?>" class="hover:text-emerald-700">Privacy</a>
      <a href="<?= e(url('terms')) ?>" class="hover:text-emerald-700">Terms</a>
      <a href="<?= e(url('data-deletion')) ?>" class="hover:text-emerald-700">Data deletion</a>
    </nav>
  </div>
</header>
<main class="max-w-3xl mx-auto px-5 py-10 legal leading-relaxed [&_h1]:text-3xl [&_h1]:font-semibold [&_h1]:mb-2 [&_h2]:text-xl [&_h2]:font-semibold [&_h2]:mt-8 [&_h2]:mb-2 [&_p]:my-3 [&_ul]:list-disc [&_ul]:pl-6 [&_ul]:my-3 [&_li]:my-1 [&_a]:text-emerald-700 [&_a]:underline">
<?= $content ?>
</main>
<footer class="max-w-3xl mx-auto px-5 pb-10 text-sm text-slate-500">© <?= date('Y') ?> DNJ IT · Contact: <a class="underline" href="mailto:dnjshopbd@gmail.com">dnjshopbd@gmail.com</a></footer>
</body>
</html>
