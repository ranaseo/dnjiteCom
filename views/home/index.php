<?php
use App\Services\Barcode;
use App\Services\Lang;

$en = Lang::isEnglish();
$pageTitle = 'DNJ IT eCom: ফেসবুক ও অনলাইন সেলারদের অর্ডার, কুরিয়ার আর লাভের হিসাব';
$desc = 'ফেসবুক, ওয়েবসাইট আর ফোনের অর্ডার এক প্যানেলে। ফ্রড চেক, Steadfast ও Pathao বুকিং, COD মেলানো আর রিটার্ন বাদে আসল লাভ।';
$waText = 'আসসালামু আলাইকুম, DNJ IT eCom-এর ডেমো দেখতে চাই।';
$wa = 'https://wa.me/8801303824359?text=' . rawurlencode($waText);
if ($en) {
    $samples = [$samples[1], $samples[0], $samples[2]]; // ইংরেজিতে আগে ইংরেজি মেসেজ
}
$label = [];
foreach ($samples as $i => $s) {
    $o = $s['order'];
    $label[] = [
        'name' => $o['name'], 'phone' => $o['phone'], 'address' => $o['address'],
        'product' => $o['product'], 'qty' => $o['qty'] ?: 1, 'cod' => money($o['amount'] ?: 0),
        'courier' => $i === 1 ? 'Pathao' : 'Steadfast', 'bars' => Barcode::svg('DEMO-10' . ($i + 1), 44, 1.5),
        'code' => 'DEMO-10' . ($i + 1),
    ];
}
$history = [
    ['017••••••42', 'নিরাপদ', 'সরাসরি কনফার্ম করুন', 'ok', '1111111110'],
    ['018••••••07', 'সাবধান', 'ফোন করে নিশ্চিত হয়ে নিন', 'mid', '1101101110'],
    ['019••••••65', 'ঝুঁকিপূর্ণ', 'অগ্রিম ছাড়া পাঠাবেন না', 'bad', '1000100000'],
];
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<link rel="canonical" href="<?= e(url('/')) ?>">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($pageTitle) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e(url('/')) ?>">
<meta property="og:image" content="<?= e(asset('home/og.png')) ?>">
<meta name="twitter:card" content="summary_large_image">
<?php include BASE_PATH . '/views/layouts/_app_head.php'; ?>
<link rel="preload" as="font" type="font/woff2" crossorigin href="<?= e(url('assets/fonts/anek-bangla-bengali-800-normal.woff2')) ?>">
<link rel="stylesheet" href="<?= e(asset('home.css')) ?>">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'SoftwareApplication', 'name' => 'DNJ IT eCom', 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'url' => url('/'), 'description' => $desc, 'publisher' => ['@type' => 'Organization', 'name' => 'DNJ IT', 'url' => 'https://dnjit.com']], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body>
<a class="skip" href="#main">মূল লেখায় যান</a>

<header class="top">
  <div class="wrap top-in">
    <a class="brand" href="<?= e(url('/')) ?>"><img src="<?= e(asset('app/logo-light.svg')) ?>" width="1741" height="355" alt="DNJ IT eCom"></a>
    <nav class="nav" aria-label="পাতার অংশ">
      <a href="#fraud">ফ্রড চেক</a><a href="#profit">লাভের হিসাব</a><?php if ($plans): ?><a href="#price">দাম</a><?php endif; ?><a href="#panel">প্যানেলে যা আছে</a>
    </nav>
    <form action="<?= e(url('lang')) ?>" method="post" class="lang" aria-label="ভাষা"><?= csrf_field() ?>
      <button name="lang" value="bn" <?= $en ? '' : 'aria-current="true"' ?>>বাংলা</button><button name="lang" value="en" <?= $en ? 'aria-current="true"' : '' ?>>English</button>
    </form>
    <a class="login" href="<?= e(url('login')) ?>">লগইন</a>
  </div>
</header>

<main id="main">
<section class="hero">
  <div class="wrap hero-in">
    <div class="hero-copy">
      <h1>ইনবক্সের মেসেজ থেকে কুরিয়ারের পার্সেল</h1>
      <p class="lead">কাস্টমারের মেসেজ পেস্ট করলেই অর্ডারের ফর্ম পূরণ হয়। তারপর ফ্রড চেক, কুরিয়ার বুকিং, COD মেলানো আর আসল লাভ, সব এক প্যানেলে।</p>
      <div class="cta">
        <a class="btn btn-tape" href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp-এ ডেমো চান</a>
        <a class="btn btn-line" href="<?= e(url($canRegister ? 'register' : 'login')) ?>"><?= $canRegister ? 'নতুন অ্যাকাউন্ট খুলুন' : 'লগইন করুন' ?></a>
      </div>
    </div>

    <div class="demo">
      <div class="inbox" role="radiogroup" aria-label="একটা মেসেজ বাছুন">
        <p class="demo-hint">একটা মেসেজে চাপুন, লেবেল বদলাবে</p>
        <?php foreach ($samples as $i => $s): ?>
        <button type="button" class="msg" role="radio" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>" data-i="<?= $i ?>"><?= nl2br(htmlspecialchars($s['text'], ENT_QUOTES, 'UTF-8')) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="slot"><div class="label" id="label" aria-live="polite">
        <div class="lb-top"><b data-f="courier"><?= $label[0]['courier'] ?></b><span>নমুনা লেবেল</span></div>
        <div class="lb-bar"><span data-h="bars"><?= $label[0]['bars'] ?></span><span class="lb-code" data-f="code"><?= $label[0]['code'] ?></span></div>
        <div class="lb-to">
          <span class="lb-k">প্রাপক</span>
          <strong data-f="name"><?= htmlspecialchars($label[0]['name']) ?></strong>
          <span class="lb-phone" data-f="phone"><?= htmlspecialchars($label[0]['phone']) ?></span>
          <span data-f="address"><?= htmlspecialchars($label[0]['address']) ?></span>
        </div>
        <div class="lb-from"><span class="lb-k">প্রেরক</span><span>আপনার দোকানের নাম</span></div>
        <div class="lb-bot">
          <div><span class="lb-k">পণ্য</span><span><span data-f="product"><?= htmlspecialchars((string) $label[0]['product']) ?></span> × <span data-f="qty"><?= bn($label[0]['qty']) ?></span></span></div>
          <div class="lb-cod"><span class="lb-k">COD আদায়</span><b data-f="cod"><?= $label[0]['cod'] ?></b></div>
        </div>
      </div></div>
    </div>
  </div>
</section>

<section class="fraud" id="fraud">
  <div class="wrap two">
    <div>
      <h2>পার্সেল ছাড়ার আগে দেখুন, এই নম্বর আগে কতবার নিয়েছে</h2>
      <p>ফোন নম্বর দিলেই Steadfast, Pathao আর আমাদের নিজের সেলারদের তথ্য থেকে ডেলিভারি আর রিটার্নের হিসাব আসে। সীমা কত হবে সেটা আপনি ঠিক করেন।</p>
    </div>
    <div class="people">
      <?php foreach ($history as [$ph, $lv, $tip, $cls, $h]): $ok = substr_count($h, '1'); ?>
      <div class="person <?= $cls ?>">
        <div class="p-id"><b><?= $ph ?></b><span><?= e($lv) ?></span></div>
        <div class="boxes" role="img" aria-label="<?= bn($ok) ?> ডেলিভারি, <?= bn(10 - $ok) ?> রিটার্ন"><?php foreach (str_split($h) as $x): ?><i class="<?= $x === '1' ? 'y' : 'n' ?>"></i><?php endforeach; ?></div>
        <p><?= e($tip) ?></p>
      </div>
      <?php endforeach; ?>
      <p class="key"><i class="y"></i> ডেলিভারি <i class="n"></i> রিটার্ন <span>নম্বরগুলো নমুনা</span></p>
    </div>
  </div>
</section>

<section class="profit" id="profit">
  <div class="wrap">
    <h2>রিটার্ন বাড়লে লাভ কত কমে, নিজের দাম বসিয়ে দেখুন</h2>
    <div class="calc" id="calc">
      <form class="inputs" onsubmit="return false">
        <label>বিক্রয়মূল্য <span class="tk"><input type="number" inputmode="numeric" min="0" name="price" value="1250"></span></label>
        <label>ক্রয়মূল্য <span class="tk"><input type="number" inputmode="numeric" min="0" name="cost" value="700"></span></label>
        <label>প্রতি অর্ডারে বিজ্ঞাপন খরচ <span class="tk"><input type="number" inputmode="numeric" min="0" name="ads" value="150"></span></label>
        <label>প্রতি রিটার্নে কুরিয়ার খরচ <span class="tk"><input type="number" inputmode="numeric" min="0" name="ret" value="130"></span></label>
        <label class="range">রিটার্ন হার <output id="rateOut"><?= bn(20) ?>%</output><input type="range" min="0" max="60" step="1" name="rate" value="20"></label>
      </form>
      <div class="hundred">
        <div class="grid100" id="grid" aria-hidden="true"><?= str_repeat('<i class="y"></i>', 80) . str_repeat('<i class="n"></i>', 20) ?></div>
        <p id="gridTxt"></p>
      </div>
      <div class="result" aria-live="polite">
        <span>১০০ অর্ডারে হাতে থাকে</span>
        <strong id="net"><?= money(26400) ?></strong>
        <p id="netTxt"></p>
      </div>
    </div>
    <p class="note">সহজ হিসাব: ডেলিভারি চার্জ কাস্টমার দেয় ধরে। প্যানেলে প্রতিটা অর্ডারের আসল চার্জ, বিজ্ঞাপন আর অন্য খরচ বাদ দিয়ে মাসের লাভ দেখায়।</p>
  </div>
</section>

<section class="panel" id="panel">
  <div class="wrap">
    <h2>প্যানেলে যা আছে</h2>
    <figure class="shot"><img src="<?= e(asset($en ? 'home/panel-en.webp' : 'home/panel-bn.webp')) ?>" width="1366" height="690" alt="DNJ IT eCom ড্যাশবোর্ড: আজকের অর্ডার, কুরিয়ারের পাওনা আর এই মাসের আসল লাভ" loading="lazy"><figcaption>ড্যাশবোর্ড, নমুনা তথ্য দিয়ে</figcaption></figure>
    <dl class="feats">
      <div><dt>অর্ডার</dt><dd>ফেসবুক, ফোন আর WooCommerce ওয়েবসাইটের অর্ডার এক তালিকায়। একই নম্বরে দুবার অর্ডার হলে সতর্ক করে। চেকআউটে নম্বর দিয়ে চলে গেলে সেটাও ধরা থাকে।</dd></div>
      <div><dt>কুরিয়ার</dt><dd>Steadfast ও Pathao-তে একসাথে অনেক পার্সেল বুক, লেবেল প্রিন্ট, আর ডেলিভারির অবস্থা নিজে থেকে আপডেট।</dd></div>
      <div><dt>টাকা</dt><dd>কুরিয়ারের পেমেন্ট শিট আপলোড করলে কোন পার্সেলের টাকা আসেনি বা কম এসেছে দেখিয়ে দেয়। ডলারের বিজ্ঞাপন খরচও টাকায় হিসাব হয়।</dd></div>
      <div><dt>নিজের অনলাইন স্টোর</dt><dd>নিজের ডোমেইনে দোকান, ক্যাশ অন ডেলিভারি চেকআউট, আর ভুয়া অর্ডার কমাতে bKash বা Nagad-এ অগ্রিম। ছয়টা ডিজাইন আর কুপন আছে।</dd></div>
      <div><dt>ল্যান্ডিং পেজ</dt><dd>বিজ্ঞাপনের জন্য এক পণ্যের বিক্রির পাতা, সাথেই অর্ডার ফর্ম। কোন পাতায় কতজন এসে কতজন অর্ডার করল দেখা যায়।</dd></div>
      <div><dt>বিজ্ঞাপনের হিসাব</dt><dd>Meta, TikTok আর Google-এ ডেলিভারি হওয়া বিক্রির খবর যায়, যাতে বিজ্ঞাপন আসল ক্রেতা খোঁজে।</dd></div>
      <div><dt>স্টক ও রিটার্ন</dt><dd>অর্ডারের সাথে স্টক কমে। ফেরত আসা পণ্য গুনে নিলে তবেই স্টকে যোগ হয়।</dd></div>
      <div><dt>টিম</dt><dd>মডারেটর, প্যাকার আর হিসাবরক্ষকের আলাদা অনুমতি। এক লগইনে একাধিক দোকান।</dd></div>
    </dl>
    <p class="soon">মেসেঞ্জার থেকে নিজে নিজে খসড়া অর্ডার আসার সুবিধাটা Meta-র অনুমোদন পেলে সব সেলারের জন্য চালু হবে। মেসেজ পেস্ট করে অর্ডার নেওয়া এখনই চলে।</p>
  </div>
</section>

<?php if ($plans): ?>
<section class="price" id="price">
  <div class="wrap">
    <h2>মাসে কত লাগে</h2>
    <p class="price-lead"><?php if ($trial > 0): ?>প্রথম <?= bn($trial) ?> দিন ফ্রি, আগে টাকা দিতে হয় না। <?php endif; ?>হোস্টিং আর SSL দামের মধ্যেই। নিজের ডোমেইন থাকলে যুক্ত করবেন, না থাকলে আমাদের ঠিকানাতেই দোকান চলবে।</p>
    <div class="tags n<?= count($plans) ?>">
      <?php foreach ($plans as $p): ?>
      <div class="tag">
        <h3><?= e($p['name']) ?></h3><p><?= e($p['tagline']) ?></p>
        <div class="tag-amt"><b><?= money($p['month']) ?></b> <span>প্রতি মাসে</span></div>
        <?php if ($p['year'] > 0): ?><p class="tag-year">বছরে একবারে দিলে <?= money($p['year']) ?></p><?php endif; ?>
        <ul>
          <?php foreach (App\Services\Plans::LIMITS as $l => $label): if ($p[$l] === 0) continue; ?><li><?= $p[$l] === null ? 'যত খুশি' : bn($p[$l]) . 'টা' ?> <?= e($label) ?></li><?php endforeach; ?>
          <?php foreach (App\Services\Plans::FEATURES as $f => $label): if (in_array($f, $p['features'], true)): ?><li><?= e($label) ?></li><?php endif; endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="price-foot">সব প্ল্যানে অর্ডার, কুরিয়ার বুকিং, COD মেলানো, অনলাইন স্টোর আর পিক্সেল আছে। অর্ডারের সংখ্যায় কোনো সীমা নেই, বিক্রি থেকে কমিশনও কাটা হয় না।</p>
    <?php if ($canRegister): ?><a class="btn btn-deep" href="<?= e(url('register')) ?>">নতুন অ্যাকাউন্ট খুলুন</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="end">
  <div class="wrap end-in">
    <h2>আপনার দোকানের একটা অর্ডার দিয়েই দেখে নিন</h2>
    <a class="btn btn-tape" href="<?= e($wa) ?>" target="_blank" rel="noopener">WhatsApp-এ ডেমো চান</a>
  </div>
</section>
</main>

<footer class="foot">
  <div class="wrap foot-in">
    <span>© <?= bn(date('Y')) ?> DNJ IT</span>
    <a href="mailto:dnjshopbd@gmail.com">dnjshopbd@gmail.com</a>
    <a href="<?= e(url('privacy')) ?>">প্রাইভেসি</a>
    <a href="<?= e(url('terms')) ?>">শর্তাবলি</a>
    <a href="<?= e(url('data-deletion')) ?>">তথ্য মোছার আবেদন</a>
  </div>
</footer>

<script>
(() => {
  const LABELS = <?= json_encode($label, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
  const en = document.documentElement.lang === 'en';
  const num = (v) => en ? String(v) : String(v).replace(/\d/g, (d) => '০১২৩৪৫৬৭৮৯'[d]);
  const tk = (n) => (n < 0 ? '−' : '') + '৳' + num(Math.abs(Math.round(n)).toLocaleString('en-US'));
  const label = document.getElementById('label');
  const msgs = [...document.querySelectorAll('.msg')];
  const pick = (i) => {
    msgs.forEach((m, k) => { m.setAttribute('aria-checked', k === i); m.tabIndex = k === i ? 0 : -1; });
    const d = LABELS[i];
    label.querySelectorAll('[data-f]').forEach((el) => { el.textContent = el.dataset.f === 'qty' ? num(d.qty) : (d[el.dataset.f] ?? ''); });
    label.querySelector('[data-h]').innerHTML = d.bars;
    label.classList.remove('print'); void label.offsetWidth; label.classList.add('print');
  };
  msgs.forEach((m, i) => {
    m.tabIndex = i ? -1 : 0;
    m.addEventListener('click', () => pick(i));
    m.addEventListener('keydown', (e) => {
      const step = { ArrowDown: 1, ArrowRight: 1, ArrowUp: -1, ArrowLeft: -1 }[e.key];
      if (!step) return;
      e.preventDefault();
      const n = (i + step + msgs.length) % msgs.length;
      pick(n); msgs[n].focus();
    });
  });

  const f = document.querySelector('.inputs').elements;
  const cells = [...document.querySelectorAll('#grid i')];
  const v = (k) => Math.max(0, parseFloat(f[k].value) || 0);
  const calc = () => {
    const r = v('rate'), del = 100 - r, margin = v('price') - v('cost');
    const net = del * margin - r * v('ret') - 100 * v('ads');
    const best = 100 * margin - 100 * v('ads');
    cells.forEach((c, i) => { c.className = i < del ? 'y' : 'n'; });
    document.getElementById('rateOut').textContent = num(r) + '%';
    document.getElementById('gridTxt').textContent = num(del) + 'টা ডেলিভারি, ' + num(r) + 'টা রিটার্ন';
    const out = document.getElementById('net');
    out.textContent = tk(net); out.classList.toggle('loss', net < 0);
    document.getElementById('netTxt').textContent = r ? 'রিটার্ন না হলে থাকত ' + tk(best) + '। রিটার্নেই গেল ' + tk(best - net) + '।' : 'একটাও রিটার্ন নেই, এটাই সর্বোচ্চ।';
  };
  document.querySelector('.inputs').addEventListener('input', calc);
  calc();
})();
</script>
<?= App\Core\View::partial('layouts/_install') ?>
</body>
</html>
