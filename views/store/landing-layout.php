<?php
/** @var array $b @var array $s @var array $lp @var callable $link — বিজ্ঞাপনের পাতা: মেনু/কার্ট নেই, এক কাজ: অর্ডার */
$brand = preg_match('/^#[0-9a-fA-F]{6}$/', (string) $lp['color']) ? $lp['color'] : (preg_match('/^#[0-9a-fA-F]{6}$/', $s['store_color']) ? $s['store_color'] : '#047857');
[$r, $g, $bl] = sscanf($brand, '#%2x%2x%2x');
$on = (0.299 * $r + 0.587 * $g + 0.114 * $bl) > 140 ? '#111111' : '#ffffff'; // হালকা রঙে কালো লেখা
$tel = preg_replace('/[^\d+]/', '', $s['store_phone']);
$wa = preg_replace('/\D+/', '', $s['store_whatsapp']);
if ($wa !== '' && str_starts_with($wa, '0')) { $wa = '88' . $wa; }
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<?php if ($metaDescription): ?><meta name="description" content="<?= e($metaDescription) ?>"><?php endif; ?>
<link rel="canonical" href="<?= e($canonical) ?>">
<meta property="og:title" content="<?= e($lp['headline']) ?>">
<meta property="og:site_name" content="<?= e($b['name']) ?>">
<?php if ($ogImage): ?><meta property="og:image" content="<?= e($ogImage) ?>"><?php endif; ?>
<?php if ($preview || $draft): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="icon" href="<?= e($s['store_favicon'] ?: ($s['store_logo'] ?: 'data:,')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<link rel="stylesheet" href="<?= e(asset('landing.css')) ?>">
<style>:root{--brand:<?= e($brand) ?>;--on:<?= $on ?>}</style>
<?php include __DIR__ . '/_tracking.php'; ?>
</head>
<body class="lp lp-<?= e($lp['style']) ?>" data-cart-key="<?= e($cartKey) ?>" data-base="<?= e($base) ?>">
<?php if ($draft): ?><div class="lp-draft">খসড়া: শুধু আপনি দেখছেন, অর্ডার জমা হবে না</div><?php endif; ?>
<?php if ($lp['notice']): ?><div class="lp-notice"><?= e($lp['notice']) ?></div><?php endif; ?>
<header class="lp-top lp-wrap">
  <?php if ($s['store_logo']): ?><img src="<?= e($s['store_logo']) ?>" alt="<?= e($b['name']) ?>"><?php else: ?><b><?= e($b['name']) ?></b><?php endif; ?>
  <?php if ($tel !== ''): ?><a href="tel:<?= e($tel) ?>">কল <?= e($s['store_phone']) ?></a><?php endif; ?>
</header>
<main><?= $content ?></main>
<footer class="lp-foot"><div class="lp-wrap">
  <b><?= e($b['name']) ?></b>
  <?php if ($s['store_address']): ?><span><?= e($s['store_address']) ?></span><?php endif; ?>
  <nav><?php if ($wa !== ''): ?><a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?><?php foreach ($footerPages as $pg): ?><a href="<?= e($link('page/' . rawurlencode($pg['slug']))) ?>"><?= e($pg['title']) ?></a><?php endforeach; ?></nav>
</div></footer>
<script src="<?= e(asset('store.js')) ?>" defer></script>
</body>
</html>
