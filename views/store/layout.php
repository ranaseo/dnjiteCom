<?php
/** @var array $b @var array $s @var callable $link */
$brand = preg_match('/^#[0-9a-fA-F]{6}$/', $s['store_color']) ? $s['store_color'] : '#047857';
$wa = preg_replace('/\D+/', '', $s['store_whatsapp']);
if ($wa !== '' && str_starts_with($wa, '0')) { $wa = '88' . $wa; }
$metaDescription = $metaDescription ?? $s['store_tagline'];
?><!doctype html>
<html lang="bn">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? $b['name']) ?></title>
<?php if ($metaDescription): ?><meta name="description" content="<?= e($metaDescription) ?>"><?php endif; ?>
<?php if (!empty($canonical)): ?><link rel="canonical" href="<?= e($canonical) ?>"><?php endif; ?>
<meta property="og:title" content="<?= e($title ?? $b['name']) ?>">
<meta property="og:site_name" content="<?= e($b['name']) ?>">
<?php if (!empty($ogImage) || $s['store_logo']): ?><meta property="og:image" content="<?= e($ogImage ?? '' ?: $s['store_logo']) ?>"><?php endif; ?>
<?php if ($preview): ?><meta name="robots" content="noindex"><?php endif; ?>
<link rel="icon" href="<?= e($s['store_favicon'] ?: ($s['store_logo'] ?: 'data:,')) ?>">
<link rel="stylesheet" href="<?= e(asset('app.css')) ?>">
<style>:root{--brand:<?= e($brand) ?>}.bg-brand{background:var(--brand)}.text-brand{color:var(--brand)}.border-brand{border-color:var(--brand)}.btn-brand{background:var(--brand);color:#fff;border-color:var(--brand)}.btn-brand:hover{filter:brightness(.92);color:#fff}</style>
<?php if ($tracking['meta']): ?>
<script>!function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');fbq('init','<?= e($tracking['meta']) ?>');fbq('track','PageView');</script>
<?php endif; ?>
<?php if ($tracking['ga4']): ?>
<script async src="https://www.googletagmanager.com/gtag/js?id=<?= e($tracking['ga4']) ?>"></script>
<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date());gtag('config','<?= e($tracking['ga4']) ?>');</script>
<?php endif; ?>
<?php if ($tracking['tiktok']): ?>
<script>!function(w,d,t){w.TiktokAnalyticsObject=t;var ttq=w[t]=w[t]||[];ttq.methods=["page","track","identify","instances","debug","on","off","once","ready","alias","group","enableCookie","disableCookie"],ttq.setAndDefer=function(t,e){t[e]=function(){t.push([e].concat(Array.prototype.slice.call(arguments,0)))}};for(var i=0;i<ttq.methods.length;i++)ttq.setAndDefer(ttq,ttq.methods[i]);ttq.instance=function(t){for(var e=ttq._i[t]||[],n=0;n<ttq.methods.length;n++)ttq.setAndDefer(e,ttq.methods[n]);return e},ttq.load=function(e,n){var i="https://analytics.tiktok.com/i18n/pixel/events.js";ttq._i=ttq._i||{},ttq._i[e]=[],ttq._i[e]._u=i,ttq._t=ttq._t||{},ttq._t[e]=+new Date,ttq._o=ttq._o||{},ttq._o[e]=n||{};var o=d.createElement("script");o.type="text/javascript",o.async=!0,o.src=i+"?sdkid="+e+"&lib="+t;var a=d.getElementsByTagName("script")[0];a.parentNode.insertBefore(o,a)};ttq.load('<?= e($tracking['tiktok']) ?>');ttq.page();}(window,document,'ttq');</script>
<?php endif; ?>
</head>
<body class="min-h-screen bg-slate-50 flex flex-col" data-cart-key="<?= e($cartKey) ?>" data-base="<?= e($base) ?>">
<?php if ($preview): ?><div class="bg-amber-100 text-amber-900 text-xs text-center py-1">প্রিভিউ — গ্রাহকদের ঠিকানা: <?= e(App\Services\StoreService::baseUrl($b)) ?></div><?php endif; ?>
<?php if ($s['store_announcement']): ?><div class="bg-brand text-white text-sm text-center px-4 py-2"><?= e($s['store_announcement']) ?></div><?php endif; ?>
<header class="bg-white border-b border-slate-200 sticky top-0 z-30">
  <div class="max-w-6xl mx-auto px-4 h-16 flex items-center gap-4">
    <a href="<?= e($link('/')) ?>" class="flex items-center gap-2 shrink-0 text-slate-900">
      <?php if ($s['store_logo']): ?><img src="<?= e($s['store_logo']) ?>" alt="<?= e($b['name']) ?>" class="h-10 w-auto max-w-40 object-contain"><?php else: ?><span class="text-xl font-bold text-brand"><?= e($b['name']) ?></span><?php endif; ?>
    </a>
    <form action="<?= e($link('search')) ?>" class="flex-1 hidden sm:flex">
      <input name="q" value="<?= e($q ?? '') ?>" class="input !rounded-r-none" placeholder="পণ্য খুঁজুন…">
      <button class="btn btn-brand !rounded-l-none" aria-label="খুঁজুন">খুঁজুন</button>
    </form>
    <div class="ml-auto flex items-center gap-1">
      <a href="<?= e($link('track')) ?>" class="btn !border-0 text-sm hidden sm:inline-flex">অর্ডার ট্র্যাক</a>
      <a href="<?= e($link('cart')) ?>" class="btn relative" aria-label="কার্ট">
        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M3 4h2l2.4 11h11.2L21 7H6.2M9 20a1 1 0 100-2 1 1 0 000 2zm9 0a1 1 0 100-2 1 1 0 000 2z"/></svg>
        কার্ট <span data-cart-count class="badge bg-brand text-white">০</span>
      </a>
    </div>
  </div>
  <form action="<?= e($link('search')) ?>" class="sm:hidden px-4 pb-3 flex"><input name="q" value="<?= e($q ?? '') ?>" class="input !rounded-r-none" placeholder="পণ্য খুঁজুন…"><button class="btn btn-brand !rounded-l-none">খুঁজুন</button></form>
  <?php if ($categories): ?>
  <nav class="border-t border-slate-100 overflow-x-auto"><div class="max-w-6xl mx-auto px-4 flex gap-1 py-2 text-sm whitespace-nowrap">
    <a href="<?= e($link('/')) ?>" class="px-3 py-1 rounded-full hover:bg-slate-100 text-slate-700">সব</a>
    <?php foreach ($categories as $c): ?><a href="<?= e($link('c/' . rawurlencode($c['slug']))) ?>" class="px-3 py-1 rounded-full <?= ($activeCat ?? null) == $c['id'] ? 'bg-brand text-white' : 'hover:bg-slate-100 text-slate-700' ?>"><?= e($c['name']) ?></a><?php endforeach; ?>
  </div></nav>
  <?php endif; ?>
</header>

<main class="flex-1 w-full max-w-6xl mx-auto px-4 py-6"><?= $content ?></main>

<footer class="bg-white border-t border-slate-200 mt-8">
  <div class="max-w-6xl mx-auto px-4 py-8 grid sm:grid-cols-3 gap-6 text-sm text-slate-600">
    <div>
      <div class="font-semibold text-slate-900 mb-2"><?= e($b['name']) ?></div>
      <?php if ($s['store_tagline']): ?><p><?= e($s['store_tagline']) ?></p><?php endif; ?>
      <?php if ($s['store_footer_text']): ?><p class="mt-2"><?= nl2br(e($s['store_footer_text'])) ?></p><?php endif; ?>
    </div>
    <div class="space-y-1">
      <div class="font-semibold text-slate-900 mb-2">যোগাযোগ</div>
      <?php if ($s['store_phone']): ?><div>📞 <a href="tel:<?= e($s['store_phone']) ?>"><?= e($s['store_phone']) ?></a></div><?php endif; ?>
      <?php if ($s['store_email']): ?><div>✉️ <a href="mailto:<?= e($s['store_email']) ?>"><?= e($s['store_email']) ?></a></div><?php endif; ?>
      <?php if ($s['store_address']): ?><div>📍 <?= e($s['store_address']) ?></div><?php endif; ?>
      <div class="flex gap-3 pt-2">
        <?php foreach (['store_facebook' => 'Facebook', 'store_instagram' => 'Instagram', 'store_youtube' => 'YouTube', 'store_tiktok' => 'TikTok'] as $k => $label): if (!preg_match('#^https?://#', $s[$k])) continue; ?>
          <a href="<?= e($s[$k]) ?>" target="_blank" rel="noopener" class="text-brand"><?= e($label) ?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="space-y-1">
      <div class="font-semibold text-slate-900 mb-2">তথ্য</div>
      <a href="<?= e($link('track')) ?>" class="block">অর্ডার ট্র্যাক করুন</a>
      <?php foreach ($footerPages as $pg): ?><a href="<?= e($link('page/' . rawurlencode($pg['slug']))) ?>" class="block"><?= e($pg['title']) ?></a><?php endforeach; ?>
    </div>
  </div>
  <div class="text-center text-xs text-slate-400 pb-6">© <?= bn(date('Y')) ?> <?= e($b['name']) ?></div>
</footer>
<?php $faq = App\Services\StoreService::chatFaq($s); $chatOn = $s['store_chat_on'] === '1'; ?>
<?php if ($chatOn): $msgr = $s['store_chat_messenger']; $tel = preg_replace('/[^\d+]/', '', $s['store_phone']); ?>
<div class="fixed bottom-5 right-5 z-40 flex flex-col items-end gap-3" data-chat>
  <div class="hidden w-80 max-w-[calc(100vw-2.5rem)] rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden" data-chat-panel role="dialog" aria-label="চ্যাট">
    <div class="bg-brand text-white px-4 py-3 flex items-center justify-between"><div class="font-semibold"><?= e($s['store_chat_title'] ?: 'কীভাবে সাহায্য করতে পারি?') ?></div><button type="button" class="text-white/80 text-xl leading-none" data-chat-close aria-label="বন্ধ">×</button></div>
    <div class="p-3 space-y-2 max-h-72 overflow-y-auto text-sm" data-chat-log>
      <div class="bg-slate-100 rounded-xl rounded-tl-sm px-3 py-2 w-fit max-w-[85%]">আসসালামু আলাইকুম! নিচের কোনো প্রশ্ন বাছুন বা সরাসরি যোগাযোগ করুন।</div>
    </div>
    <?php if ($faq): ?><div class="px-3 pb-2 flex flex-wrap gap-1.5" data-chat-qs><?php foreach ($faq as $i => $f): ?><button type="button" class="text-xs border border-brand text-brand rounded-full px-2.5 py-1" data-chat-q="<?= $i ?>"><?= e($f['q']) ?></button><?php endforeach; ?></div><script type="application/json" data-chat-faq><?= json_encode($faq, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script><?php endif; ?>
    <div class="border-t border-slate-100 p-3 grid gap-2">
      <?php if ($wa !== ''): ?><a class="btn w-full !bg-green-600 !text-white !border-green-600" target="_blank" rel="noopener" href="https://wa.me/<?= e($wa) ?><?= $s['store_chat_message'] ? '?text=' . rawurlencode($s['store_chat_message']) : '' ?>">WhatsApp-এ কথা বলুন</a><?php endif; ?>
      <?php if ($msgr !== ''): ?><a class="btn w-full !bg-sky-600 !text-white !border-sky-600" target="_blank" rel="noopener" href="https://m.me/<?= e(rawurlencode($msgr)) ?>">Messenger-এ লিখুন</a><?php endif; ?>
      <?php if ($s['store_chat_call'] === '1' && $tel !== ''): ?><a class="btn w-full" href="tel:<?= e($tel) ?>">📞 কল করুন <?= e($s['store_phone']) ?></a><?php endif; ?>
    </div>
  </div>
  <button type="button" class="h-14 px-5 rounded-full bg-brand text-white shadow-lg flex items-center gap-2 font-medium" data-chat-toggle aria-expanded="false">
    <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path d="M8 10h8M8 14h5M21 12a9 9 0 01-13.3 7.9L3 21l1.1-4.7A9 9 0 1121 12z"/></svg> চ্যাট করুন
  </button>
</div>
<?php elseif ($wa !== ''): ?>
<a href="https://wa.me/<?= e($wa) ?>" target="_blank" rel="noopener" class="fixed bottom-5 right-5 z-40 w-14 h-14 rounded-full bg-green-600 text-white grid place-items-center shadow-lg" aria-label="WhatsApp">
  <svg class="w-7 h-7" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2a10 10 0 00-8.6 15.1L2 22l5-1.3A10 10 0 1012 2zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.2-.5.1-1 .2-3.4-.7-2.8-1.1-4.6-4-4.7-4.2-.1-.2-1.1-1.5-1.1-2.9s.7-2 1-2.3c.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.8 1.3 1.7 2.1 1.2 1 2.1 1.3 2.4 1.5.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3z"/></svg>
</a>
<?php endif; ?>
<script src="<?= e(asset('store.js')) ?>" defer></script>
</body>
</html>
