<?php
use App\Services\Landing;
include __DIR__ . '/_co_setup.php';
$cfg['landing'] = ['id' => (string) $p['id'], 'name' => $p['name'], 'packs' => array_map(fn($k) => ['label' => $k['label'], 'qty' => $k['qty'], 'price' => $k['price']], $packs)];
$points = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $lp['points']) ?: [])));
$reviews = Landing::list($lp['reviews']);
$faqs = Landing::list($lp['faq']);
$embed = Landing::embed($lp['video_url']);
$tall = str_contains((string) $lp['video_url'], '/shorts/') || str_contains((string) $lp['video_url'], '/reel');
$btn = $lp['button'] ?: 'অর্ডার করুন';
$sel = (int) ($old['pack'] ?? 0);
$main = $packs[$sel] ?? $packs[0];
$body = trim((string) ($lp['body'] ?: $p['description']));
$price = fn(array $k) => '<b>' . money($k['price']) . '</b>' . ($k['was'] > 0 ? ' <s>' . money($k['was']) . '</s>' : '');
?>
<section class="lp-hero"><div class="lp-wrap">
  <div class="lp-media">
    <?php if ($embed): ?><div class="lp-video <?= $tall ? 'is-tall' : '' ?>"><iframe src="<?= e($embed) ?>" title="<?= e($p['name']) ?>" allow="accelerometer; encrypted-media; gyroscope; picture-in-picture" allowfullscreen loading="lazy"></iframe></div>
    <?php elseif ($images): ?><img src="<?= e($images[0]) ?>" alt="<?= e($p['name']) ?>" fetchpriority="high"><?php endif; ?>
  </div>
  <div class="lp-pitch">
    <h1><?= e($lp['headline']) ?></h1>
    <?php if ($lp['subhead']): ?><p class="lp-sub"><?= nl2br(e($lp['subhead'])) ?></p><?php endif; ?>
    <p class="lp-price"><?= $price($packs[0]) ?></p>
    <?php if ($soldOut): ?><p class="lp-sold">এই মুহূর্তে স্টক শেষ</p><?php else: ?><a href="#order" class="lp-btn"><?= e($btn) ?></a><?php endif; ?>
    <?php if ($s['store_checkout_note']): ?><p class="lp-note"><?= e($s['store_checkout_note']) ?></p><?php endif; ?>
  </div>
</div></section>

<?php if ($points): ?>
<section class="lp-sec"><div class="lp-wrap"><ul class="lp-points"><?php foreach ($points as $pt): ?><li><?= e($pt) ?></li><?php endforeach; ?></ul></div></section>
<?php endif; ?>

<?php $gallery = $embed ? $images : array_slice($images, 1); if ($gallery): ?>
<section class="lp-sec"><div class="lp-wrap lp-gallery n<?= min(4, count($gallery)) ?>"><?php foreach ($gallery as $im): ?><img src="<?= e($im) ?>" alt="<?= e($p['name']) ?>" loading="lazy"><?php endforeach; ?></div></section>
<?php endif; ?>

<?php if ($body !== ''): ?><section class="lp-sec"><div class="lp-wrap lp-body"><?= nl2br(e($body)) ?></div></section><?php endif; ?>

<?php if ($reviews): ?>
<section class="lp-sec"><div class="lp-wrap"><h2>যারা নিয়েছেন তারা যা বলছেন</h2>
  <div class="lp-reviews"><?php foreach ($reviews as $rv): ?><figure><?php if (preg_match('#^(https?://|/)#', $rv['image'] ?? '')): ?><img src="<?= e($rv['image']) ?>" alt="গ্রাহকের পাঠানো ছবি" loading="lazy"><?php endif; ?><?php if (($rv['text'] ?? '') !== ''): ?><blockquote><?= e($rv['text']) ?></blockquote><?php endif; ?><?php if (($rv['name'] ?? '') !== ''): ?><figcaption><?= e($rv['name']) ?></figcaption><?php endif; ?></figure><?php endforeach; ?></div>
</div></section>
<?php endif; ?>

<?php if ($faqs): ?>
<section class="lp-sec"><div class="lp-wrap lp-faq"><h2>যা জানতে চান</h2><?php foreach ($faqs as $f): ?><details><summary><?= e($f['q']) ?></summary><p><?= nl2br(e($f['a'])) ?></p></details><?php endforeach; ?></div></section>
<?php endif; ?>

<section class="lp-order" id="order"><div class="lp-wrap">
  <?php if ($soldOut): ?>
    <h2>এই মুহূর্তে স্টক শেষ</h2><p>আবার এলে জানতে আমাদের ফোন বা মেসেজ করুন।</p>
  <?php else: ?>
  <h2>অর্ডার করতে নিচের ঘরগুলো পূরণ করুন</h2>
  <form method="post" action="<?= e($link('checkout')) ?>#order" data-checkout data-collect="<?= e($collectUrl) ?>" class="lp-form">
    <?php include __DIR__ . '/_co_hidden.php'; ?>
    <input type="hidden" name="lp" value="<?= (int) $lp['id'] ?>">
    <?php if ($errors): ?><div class="lp-errors" role="alert"><?php foreach ($errors as $er): ?><div><?= e($er) ?></div><?php endforeach; ?></div><?php endif; ?>
    <fieldset class="lp-packs <?= count($packs) === 1 ? 'is-one' : '' ?>"><legend class="label">কয়টা নেবেন</legend>
      <?php foreach ($packs as $i => $k): ?><label><input type="radio" name="pack" value="<?= $i ?>" <?= $i === $sel ? 'checked' : '' ?>><span><?= e($k['label']) ?></span><span class="lp-pk"><?= $price($k) ?></span></label><?php endforeach; ?>
    </fieldset>
    <div class="space-y-3"><?php include __DIR__ . '/_co_fields.php'; ?></div>
    <div class="lp-sum">
      <div class="lp-item" data-co-items></div>
      <div><span>দাম</span><span data-co-subtotal><?= money($main['price']) ?></span></div>
      <div><span>ডেলিভারি</span><span data-co-delivery>—</span></div>
      <div class="lp-total"><span>মোট</span><span data-co-total><?= money($main['price']) ?></span></div>
      <div class="hidden" data-co-adv-row><span>এখন অগ্রিম</span><span data-co-adv></span></div>
    </div>
    <button class="lp-btn" data-co-submit <?= $draft ? 'disabled' : '' ?>><?= e($btn) ?></button>
    <?php if ($s['store_return_policy']): ?><details class="lp-policy"><summary>রিটার্ন নীতি</summary><p><?= nl2br(e($s['store_return_policy'])) ?></p></details><?php endif; ?>
  </form>
  <?php endif; ?>
</div></section>
<?php if (!$soldOut): ?><div class="lp-bar" data-lp-bar><span><?= $price($packs[0]) ?></span><a href="#order" class="lp-btn"><?= e($btn) ?></a></div><?php endif; ?>
<script>window.__viewItem=<?= json_encode(['id' => (string) $p['id'], 'name' => $p['name'], 'price' => (float) $packs[0]['price']], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;
(function(){var b=document.querySelector('[data-lp-bar]'),o=document.getElementById('order');if(b&&o&&'IntersectionObserver'in window)new IntersectionObserver(function(e){b.classList.toggle('is-off',e[0].isIntersecting)}).observe(o)})();</script>
