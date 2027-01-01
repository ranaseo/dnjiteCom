<?php
use App\Services\Barcode;
use App\Services\Lang;

$en = Lang::isEnglish();
$pageTitle = 'DNJ IT eCom: orders, couriers and real profit for Facebook and online sellers';
$desc = 'Orders from Facebook, your website and the phone in one panel. Fraud check, Steadfast and Pathao booking, COD matching, and real profit after returns.';
$waText = 'Hello, I would like to see a demo of DNJ IT eCom.';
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
    ['017••••••42', 'Safe', 'Confirm it straight away', 'ok', '1111111110'],
    ['018••••••07', 'Caution', 'Call first to be sure', 'mid', '1101101110'],
    ['019••••••65', 'Risky', 'Don\'t send without an advance', 'bad', '1000100000'],
];
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= te($pageTitle) ?></title>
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
<a class="skip" href="#main">Skip to content</a>

<header class="top">
  <div class="wrap top-in">
    <a class="brand" href="<?= e(url('/')) ?>"><img src="<?= e(asset('app/logo-light.svg')) ?>" width="1741" height="355" alt="DNJ IT eCom"></a>
    <nav class="nav" aria-label="Page sections">
      <a href="#fraud">Fraud check</a><a href="#profit">Profit calculator</a><?php if ($plans): ?><a href="#price">Price</a><?php endif; ?><a href="#panel">What's in the panel</a>
    </nav>
    <form action="<?= e(url('lang')) ?>" method="post" class="lang" aria-label="Language"><?= csrf_field() ?>
      <button name="lang" value="bn" <?= $en ? '' : 'aria-current="true"' ?>>বাংলা</button><button name="lang" value="en" <?= $en ? 'aria-current="true"' : '' ?>>English</button>
    </form>
    <a class="login" href="<?= e(url('login')) ?>">Log in</a>
  </div>
</header>

<main id="main">
<section class="hero">
  <div class="wrap hero-in">
    <div class="hero-copy">
      <h1>From an inbox message to a courier parcel</h1>
      <p class="lead">Paste a customer's message and the order form fills itself in. Then fraud check, courier booking, COD matching and real profit, all in one panel.</p>
      <div class="cta">
        <a class="btn btn-tape" href="<?= e($wa) ?>" target="_blank" rel="noopener">Ask for a demo on WhatsApp</a>
        <a class="btn btn-line" href="<?= e(url($canRegister ? 'register' : 'login')) ?>"><?= $canRegister ? 'Create an account' : 'Log in' ?></a>
      </div>
    </div>

    <div class="demo">
      <div class="inbox" role="radiogroup" aria-label="Choose a message">
        <p class="demo-hint">Tap a message to change the label</p>
        <?php foreach ($samples as $i => $s): ?>
        <button type="button" class="msg" role="radio" aria-checked="<?= $i === 0 ? 'true' : 'false' ?>" data-i="<?= $i ?>"><?= nl2br(htmlspecialchars($s['text'], ENT_QUOTES, 'UTF-8')) ?></button>
        <?php endforeach; ?>
      </div>

      <div class="slot"><div class="label" id="label" aria-live="polite">
        <div class="lb-top"><b data-f="courier"><?= $label[0]['courier'] ?></b><span>Sample label</span></div>
        <div class="lb-bar"><span data-h="bars"><?= $label[0]['bars'] ?></span><span class="lb-code" data-f="code"><?= $label[0]['code'] ?></span></div>
        <div class="lb-to">
          <span class="lb-k">Deliver to</span>
          <strong data-f="name"><?= htmlspecialchars($label[0]['name']) ?></strong>
          <span class="lb-phone" data-f="phone"><?= htmlspecialchars($label[0]['phone']) ?></span>
          <span data-f="address"><?= htmlspecialchars($label[0]['address']) ?></span>
        </div>
        <div class="lb-from"><span class="lb-k">From</span><span>Your shop name</span></div>
        <div class="lb-bot">
          <div><span class="lb-k">Item</span><span><span data-f="product"><?= htmlspecialchars((string) $label[0]['product']) ?></span> × <span data-f="qty"><?= bn($label[0]['qty']) ?></span></span></div>
          <div class="lb-cod"><span class="lb-k">Collect COD</span><b data-f="cod"><?= $label[0]['cod'] ?></b></div>
        </div>
      </div></div>
    </div>
  </div>
</section>

<section class="fraud" id="fraud">
  <div class="wrap two">
    <div>
      <h2>Before a parcel leaves, see how often this number accepts them</h2>
      <p>Enter a phone number to see deliveries and returns from Steadfast, Pathao and other sellers on our network. You decide where the limits are.</p>
    </div>
    <div class="people">
      <?php foreach ($history as [$ph, $lv, $tip, $cls, $h]): $ok = substr_count($h, '1'); ?>
      <div class="person <?= $cls ?>">
        <div class="p-id"><b><?= $ph ?></b><span><?= te($lv) ?></span></div>
        <div class="boxes" role="img" aria-label="<?= bn($ok) ?> delivered, <?= bn(10 - $ok) ?> returned"><?php foreach (str_split($h) as $x): ?><i class="<?= $x === '1' ? 'y' : 'n' ?>"></i><?php endforeach; ?></div>
        <p><?= te($tip) ?></p>
      </div>
      <?php endforeach; ?>
      <p class="key"><i class="y"></i> delivered <i class="n"></i> returned <span>Sample numbers</span></p>
    </div>
  </div>
</section>

<section class="profit" id="profit">
  <div class="wrap">
    <h2>See how much profit returns cost you, using your own prices</h2>
    <div class="calc" id="calc">
      <form class="inputs" onsubmit="return false">
        <label>Sale price <span class="tk"><input type="number" inputmode="numeric" min="0" name="price" value="1250"></span></label>
        <label>Cost price <span class="tk"><input type="number" inputmode="numeric" min="0" name="cost" value="700"></span></label>
        <label>Ad cost per order <span class="tk"><input type="number" inputmode="numeric" min="0" name="ads" value="150"></span></label>
        <label>Courier cost per return <span class="tk"><input type="number" inputmode="numeric" min="0" name="ret" value="130"></span></label>
        <label class="range">Return rate <output id="rateOut"><?= bn(20) ?>%</output><input type="range" min="0" max="60" step="1" name="rate" value="20"></label>
      </form>
      <div class="hundred">
        <div class="grid100" id="grid" aria-hidden="true"><?= str_repeat('<i class="y"></i>', 80) . str_repeat('<i class="n"></i>', 20) ?></div>
        <p id="gridTxt"></p>
      </div>
      <div class="result" aria-live="polite">
        <span>Left over from 100 orders</span>
        <strong id="net"><?= money(26400) ?></strong>
        <p id="netTxt"></p>
      </div>
    </div>
    <p class="note">A simple estimate that assumes customers pay the delivery charge. The panel shows each month's profit after the real charge for every order, ads and other expenses.</p>
  </div>
</section>

<section class="panel" id="panel">
  <div class="wrap">
    <h2>What's in the panel</h2>
    <figure class="shot"><img src="<?= e(asset($en ? 'home/panel-en.webp' : 'home/panel-bn.webp')) ?>" width="1366" height="690" alt="DNJ IT eCom dashboard showing today's orders, money owed by couriers and this month's real profit" loading="lazy"><figcaption>The dashboard, with sample data</figcaption></figure>
    <dl class="feats">
      <div><dt>Orders</dt><dd>Orders from Facebook, phone and your WooCommerce website in one list. It warns you when the same number orders twice, and keeps the number of anyone who leaves the checkout.</dd></div>
      <div><dt>Courier</dt><dd>Book many parcels at once with Steadfast and Pathao, print labels, and get delivery status updates automatically.</dd></div>
      <div><dt>Money</dt><dd>Upload the courier's payment sheet to see which parcels are unpaid or short. Ad spend in dollars is converted to taka too.</dd></div>
      <div><dt>Your own online store</dt><dd>A shop on your own domain with cash-on-delivery checkout, and bKash or Nagad advance payment to cut fake orders. Six designs and coupons included.</dd></div>
      <div><dt>Landing pages</dt><dd>One-product sales pages for your ads, with the order form on the page. See how many people visited each one and how many ordered.</dd></div>
      <div><dt>Ad tracking</dt><dd>Delivered sales are reported to Meta, TikTok and Google, so your ads look for real buyers.</dd></div>
      <div><dt>Stock & returns</dt><dd>Stock goes down with each order. Returned items go back into stock only after you count them.</dd></div>
      <div><dt>Team</dt><dd>Separate permissions for moderators, packers and accountants. Several shops under one login.</dd></div>
    </dl>
    <p class="soon">Draft orders straight from Messenger will open to all sellers once Meta approves it. Pasting a message to create an order works today.</p>
  </div>
</section>

<?php if ($plans): ?>
<section class="price" id="price">
  <div class="wrap">
    <h2>What it costs per month</h2>
    <p class="price-lead"><?php if ($trial > 0): ?>The first <?= bn($trial) ?> days are free, with nothing to pay up front. <?php endif; ?>Hosting and SSL are included. Connect your own domain if you have one; if not, your shop runs on our address.</p>
    <div class="tags n<?= count($plans) ?>">
      <?php foreach ($plans as $p): ?>
      <div class="tag">
        <h3><?= te($p['name']) ?></h3><p><?= te($p['tagline']) ?></p>
        <div class="tag-amt"><b><?= money($p['month']) ?></b> <span>per month</span></div>
        <?php if ($p['year'] > 0): ?><p class="tag-year">Paid yearly: <?= money($p['year']) ?></p><?php endif; ?>
        <ul>
          <?php foreach (App\Services\Plans::LIMITS as $l => $label): if ($p[$l] === 0) continue; ?><li><?= $p[$l] === null ? 'Unlimited' : bn($p[$l]) . '' ?> <?= te($label) ?></li><?php endforeach; ?>
          <?php foreach (App\Services\Plans::FEATURES as $f => $label): if (in_array($f, $p['features'], true)): ?><li><?= te($label) ?></li><?php endif; endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="price-foot">Every plan has orders, courier booking, COD matching, the online store and pixels. There is no limit on orders and no commission on sales.</p>
    <?php if ($canRegister): ?><a class="btn btn-deep" href="<?= e(url('register')) ?>">Create an account</a><?php endif; ?>
  </div>
</section>
<?php endif; ?>

<section class="end">
  <div class="wrap end-in">
    <h2>Try it with one order from your own shop</h2>
    <a class="btn btn-tape" href="<?= e($wa) ?>" target="_blank" rel="noopener">Ask for a demo on WhatsApp</a>
  </div>
</section>
</main>

<footer class="foot">
  <div class="wrap foot-in">
    <span>© <?= bn(date('Y')) ?> DNJ IT</span>
    <a href="mailto:dnjshopbd@gmail.com">dnjshopbd@gmail.com</a>
    <a href="<?= e(url('privacy')) ?>">Privacy</a>
    <a href="<?= e(url('terms')) ?>">Terms</a>
    <a href="<?= e(url('data-deletion')) ?>">Request data deletion</a>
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
    document.getElementById('gridTxt').textContent = num(del) + ' delivered, ' + num(r) + ' returned';
    const out = document.getElementById('net');
    out.textContent = tk(net); out.classList.toggle('loss', net < 0);
    document.getElementById('netTxt').textContent = r ? 'With no returns you would keep ' + tk(best) + '. Returns cost you ' + tk(best - net) + '।' : 'No returns at all. This is the maximum.';
  };
  document.querySelector('.inputs').addEventListener('input', calc);
  calc();
})();
</script>
<?= App\Core\View::partial('layouts/_install') ?>
</body>
</html>
