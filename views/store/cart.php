<h1 class="text-xl font-semibold text-slate-900 mb-4">আপনার কার্ট</h1>
<div data-cart-page class="space-y-3">
  <div class="card card-b text-center text-slate-500 py-10" data-cart-empty>কার্ট খালি। <a href="<?= e($link('/')) ?>" class="text-brand">কেনাকাটা করুন →</a></div>
  <div class="card divide-y divide-slate-100 hidden" data-cart-list></div>
  <div class="card card-b hidden flex items-center justify-between" data-cart-summary>
    <div>সাবটোটাল: <b data-cart-subtotal>৳০</b><div class="text-xs text-slate-500">ডেলিভারি চার্জ পরের ধাপে</div></div>
    <a href="<?= e($link('checkout')) ?>" class="btn btn-brand !px-6 !py-2.5">অর্ডার করুন →</a>
  </div>
</div>
