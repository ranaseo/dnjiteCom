<?php
/** @var App\Core\Router $r */

use App\Controllers\AccountingController;
use App\Controllers\AuthController;
use App\Controllers\CodController;
use App\Controllers\CollectController;
use App\Controllers\CourierController;
use App\Controllers\CronController;
use App\Controllers\CustomerController;
use App\Controllers\DashboardController;
use App\Controllers\ExpenseController;
use App\Controllers\IncompleteController;
use App\Controllers\OrderController;
use App\Controllers\ProductController;
use App\Controllers\ReportController;
use App\Controllers\ReturnController;
use App\Controllers\SettingsController;
use App\Controllers\StoreAdminController;
use App\Controllers\UserController;
use App\Controllers\WebhookController;
use App\Core\Response;

// স্বাস্থ্য পরীক্ষা (আপটাইম মনিটরের জন্য)
$r->get('/health', fn() => Response::json(['ok' => true, 'time' => now()]));

// Vercel Cron — CRON_SECRET দিয়ে সুরক্ষিত
$r->get('/cron/courier-sync', [CronController::class, 'courierSync']);

// webhook — লগইন বা CSRF নেই, কিন্তু প্রতিটার নিজস্ব গোপন টোকেন/সিগনেচার যাচাই হয়
$r->post('/webhook/steadfast/{token}', [WebhookController::class, 'steadfast']);
$r->post('/webhook/pathao/{token}', [WebhookController::class, 'pathao']);
$r->post('/webhook/woocommerce/{token}', [WebhookController::class, 'woocommerce']);
$r->post('/webhook/autocall/{token}', [App\Controllers\AutoCallController::class, 'webhook']);
$r->get('/webhook/messenger/{token}', [App\Controllers\MessengerController::class, 'verify']);
$r->post('/webhook/messenger/{token}', [App\Controllers\MessengerController::class, 'receive']);
$r->get('/webhook/whatsapp/{token}', [App\Controllers\InboxController::class, 'verify']);
$r->post('/webhook/whatsapp/{token}', [App\Controllers\InboxController::class, 'receive']);
// প্রকাশ্য আইনি পাতা (Meta অ্যাপের জন্য দরকার)
$r->get('/privacy', [App\Controllers\LegalController::class, 'privacy']);
$r->get('/terms', [App\Controllers\LegalController::class, 'terms']);
$r->get('/data-deletion', [App\Controllers\LegalController::class, 'dataDeletion']);
// ওয়েবসাইটের ব্রাউজার থেকে অসম্পূর্ণ চেকআউট (প্রকাশ্য কী দিয়ে, শুধু তালিকায় লেখে)
$r->post('/collect/{key}', [CollectController::class, 'checkout']);
$r->get('/collect/{file}', [CollectController::class, 'script']);

$r->group(['csrf'], function ($r) {
    // লগইন থাকলে ড্যাশবোর্ড, নইলে হোমপেজ
    $r->get('/', [App\Controllers\HomeController::class, 'index']);
    $r->get('/login', [AuthController::class, 'showLogin'], ['guest']);
    $r->post('/login', [AuthController::class, 'login'], ['guest']);
    $r->get('/register', [AuthController::class, 'showRegister'], ['guest']);
    $r->post('/register', [AuthController::class, 'register'], ['guest']);
    $r->post('/logout', [AuthController::class, 'logout']);
    $r->post('/lang', [App\Controllers\LangController::class, 'set']);
});

$r->group(['auth', 'csrf'], function ($r) {
    $r->get('/business/select', [AuthController::class, 'selectBusiness']);
    $r->post('/business/select', [AuthController::class, 'switchBusiness']);
    $r->post('/business/create', [AuthController::class, 'createBusiness']);

    // ফোনের নোটিফিকেশন (নিজের ফোনের জন্য, তাই আলাদা অনুমতি লাগে না)
    $r->get('/notice/key', [App\Controllers\NoticeController::class, 'key']);
    $r->post('/notice/subscribe', [App\Controllers\NoticeController::class, 'subscribe']);
    $r->post('/notice/unsubscribe', [App\Controllers\NoticeController::class, 'unsubscribe']);
    $r->get('/notice/order/{id}', [App\Controllers\NoticeController::class, 'order'], ['perm:orders.view']);

    // অর্ডার
    $r->get('/orders', [OrderController::class, 'index'], ['perm:orders.view']);
    $r->get('/orders/create', [OrderController::class, 'create'], ['perm:orders.edit']);
    $r->post('/orders', [OrderController::class, 'store'], ['perm:orders.edit']);
    $r->post('/orders/parse', [OrderController::class, 'parse'], ['perm:orders.edit']);
    $r->post('/orders/bulk-status', [OrderController::class, 'bulkStatus'], ['perm:orders.confirm']);
    $r->get('/orders/{id}', [OrderController::class, 'show'], ['perm:orders.view']);
    $r->get('/orders/{id}/edit', [OrderController::class, 'edit'], ['perm:orders.edit']);
    $r->post('/orders/{id}', [OrderController::class, 'update'], ['perm:orders.edit']);
    $r->post('/orders/{id}/status', [OrderController::class, 'status'], ['perm:orders.confirm']);
    $r->post('/orders/{id}/advance', [OrderController::class, 'advance'], ['perm:orders.confirm']);
    $r->get('/incomplete-orders', [IncompleteController::class, 'index'], ['perm:orders.edit']);
    $r->post('/incomplete-orders/{id}/convert', [IncompleteController::class, 'convert'], ['perm:orders.edit']);
    $r->post('/incomplete-orders/{id}/contact', [IncompleteController::class, 'contact'], ['perm:orders.edit']);
    $r->post('/incomplete-orders/settings', [IncompleteController::class, 'settings'], ['perm:settings.manage']);
    $r->post('/incomplete-orders/{id}/dismiss', [IncompleteController::class, 'dismiss'], ['perm:orders.edit']);
    $r->get('/returns', [ReturnController::class, 'index'], ['perm:orders.view']);
    $r->post('/returns/{id}/receive', [ReturnController::class, 'receive'], ['perm:products.manage']);

    // ফ্রড চেক ও গ্রাহক
    $r->get('/fraud', [CustomerController::class, 'fraud'], ['perm:fraud.check']);
    $r->get('/api/fraud', [CustomerController::class, 'fraudJson'], ['perm:fraud.check']);
    $r->get('/customers', [CustomerController::class, 'index'], ['perm:orders.view']);
    $r->get('/customers/{id}', [CustomerController::class, 'show'], ['perm:orders.view']);
    $r->post('/customers/{id}/block', [CustomerController::class, 'block'], ['perm:customers.block']);

    // পণ্য ও স্টক
    $r->get('/products', [ProductController::class, 'index'], ['perm:orders.view']);
    $r->get('/products/create', [ProductController::class, 'create'], ['perm:products.manage']);
    $r->post('/products', [ProductController::class, 'store'], ['perm:products.manage']);
    $r->get('/products/{id}/edit', [ProductController::class, 'edit'], ['perm:products.manage']);
    $r->post('/products/{id}', [ProductController::class, 'update'], ['perm:products.manage']);
    $r->post('/products/{id}/stock', [ProductController::class, 'adjust'], ['perm:products.manage']);
    $r->get('/api/products', [ProductController::class, 'search'], ['perm:orders.view']);

    // কুরিয়ার
    $r->get('/courier', [CourierController::class, 'index'], ['perm:courier.book']);
    $r->post('/courier/book', [CourierController::class, 'book'], ['perm:courier.book']);
    $r->post('/courier/sync', [CourierController::class, 'sync'], ['perm:orders.view']);
    $r->get('/shipments', [CourierController::class, 'shipments'], ['perm:orders.view']);
    $r->get('/labels', [CourierController::class, 'labels'], ['perm:labels.print']);
    $r->get('/api/pathao/locations', [CourierController::class, 'pathaoLocations'], ['perm:orders.edit']);

    // COD ও হিসাব
    $r->get('/cod', [CodController::class, 'index'], ['perm:cod.manage']);
    $r->get('/cod/import', [CodController::class, 'importForm'], ['perm:cod.manage']);
    $r->post('/cod/import', [CodController::class, 'import'], ['perm:cod.manage']);
    $r->get('/cod/{id}', [CodController::class, 'show'], ['perm:cod.manage']);
    $r->get('/expenses', [ExpenseController::class, 'index'], ['perm:expenses.manage']);
    $r->post('/expenses', [ExpenseController::class, 'store'], ['perm:expenses.manage']);
    $r->post('/expenses/{id}/delete', [ExpenseController::class, 'destroy'], ['perm:expenses.manage']);
    $r->get('/accounting', [AccountingController::class, 'index'], ['perm:reports.profit']);
    $r->post('/accounting/facebook', [AccountingController::class, 'facebook'], ['perm:settings.manage']);
    $r->post('/accounting/facebook/sync', [AccountingController::class, 'facebookSync'], ['perm:reports.profit']);
    $r->post('/accounting/settings', [AccountingController::class, 'saveSettings'], ['perm:settings.manage']);
    $r->post('/accounting/rates/{id}/delete', [AccountingController::class, 'deleteRate'], ['perm:settings.manage']);
    $r->post('/accounting/ad-spends', [AccountingController::class, 'addSpend'], ['perm:expenses.manage']);
    $r->post('/accounting/ad-spends/{id}/delete', [AccountingController::class, 'deleteSpend'], ['perm:expenses.manage']);
    $r->get('/reports/profit', [ReportController::class, 'profit'], ['perm:reports.profit']);
    $r->get('/activity', [ReportController::class, 'activity'], ['perm:settings.manage']);

    // মেসেঞ্জার থেকে খসড়া অর্ডার
    $r->get('/messenger', [App\Controllers\MessengerController::class, 'index'], ['perm:orders.edit']);
    $r->get('/messenger/{id}', [App\Controllers\MessengerController::class, 'thread'], ['perm:orders.edit']);
    $r->post('/messenger/{id}/convert', [App\Controllers\MessengerController::class, 'convert'], ['perm:orders.edit']);
    $r->post('/messenger/{id}/dismiss', [App\Controllers\MessengerController::class, 'dismiss'], ['perm:orders.edit']);

    // অনলাইন স্টোর
    $r->get('/store', [StoreAdminController::class, 'index'], ['perm:settings.manage']);
    $r->post('/store/settings/{section}', [StoreAdminController::class, 'save'], ['perm:settings.manage']);
    $r->post('/store/upload', [StoreAdminController::class, 'upload'], ['perm:products.manage']);
    $r->get('/store/categories', [StoreAdminController::class, 'categories'], ['perm:products.manage']);
    $r->post('/store/categories', [StoreAdminController::class, 'saveCategory'], ['perm:products.manage']);
    $r->post('/store/categories/{id}', [StoreAdminController::class, 'saveCategory'], ['perm:products.manage']);
    $r->post('/store/categories/{id}/delete', [StoreAdminController::class, 'deleteCategory'], ['perm:products.manage']);
    $r->get('/store/pages', [StoreAdminController::class, 'pages'], ['perm:settings.manage']);
    $r->post('/store/pages', [StoreAdminController::class, 'savePage'], ['perm:settings.manage']);
    $r->post('/store/pages/starter', [StoreAdminController::class, 'starterPages'], ['perm:settings.manage']);
    $r->post('/store/pages/{id}', [StoreAdminController::class, 'savePage'], ['perm:settings.manage']);
    $r->post('/store/pages/{id}/delete', [StoreAdminController::class, 'deletePage'], ['perm:settings.manage']);
    $r->get('/store/domains', [StoreAdminController::class, 'domains'], ['perm:settings.manage']);
    $r->post('/store/domains', [StoreAdminController::class, 'addDomain'], ['perm:settings.manage']);
    $r->post('/store/domains/{id}/check', [StoreAdminController::class, 'checkDomain'], ['perm:settings.manage']);
    $r->post('/store/domains/{id}/delete', [StoreAdminController::class, 'deleteDomain'], ['perm:settings.manage']);

    // প্ল্যাটফর্ম অ্যাডমিন (Auth::isPlatformAdmin কন্ট্রোলারে যাচাই হয়)
    $r->get('/admin/shops', [App\Controllers\AdminController::class, 'shops']);
    $r->post('/admin/shops/{id}/approve', [App\Controllers\AdminController::class, 'approve']);
    $r->post('/admin/shops/{id}/reject', [App\Controllers\AdminController::class, 'reject']);

    $r->post('/admin/shops/{id}/suspend', [App\Controllers\AdminController::class, 'suspend']);
    $r->post('/admin/shops/{id}/resume', [App\Controllers\AdminController::class, 'resume']);
    $r->post('/admin/shops/{id}/plan', [App\Controllers\AdminController::class, 'setPlan']);
    $r->post('/admin/payments/{id}', [App\Controllers\AdminController::class, 'payment']);
    $r->post('/admin/domains/{id}/active', [App\Controllers\AdminController::class, 'domainActive']);
    $r->get('/admin/plans', [App\Controllers\AdminController::class, 'plans']);
    $r->post('/admin/plans', [App\Controllers\AdminController::class, 'savePlans']);

    // সেলারের প্ল্যান ও বিল
    $r->get('/billing', [App\Controllers\BillingController::class, 'index'], ['perm:settings.manage']);
    $r->post('/billing/pay', [App\Controllers\BillingController::class, 'pay'], ['perm:settings.manage']);

    // ল্যান্ডিং পেজ ও কুপন
    $r->get('/store/landing', [App\Controllers\LandingController::class, 'index'], ['perm:settings.manage']);
    $r->get('/store/landing/new', [App\Controllers\LandingController::class, 'create'], ['perm:settings.manage']);
    $r->post('/store/landing', [App\Controllers\LandingController::class, 'save'], ['perm:settings.manage']);
    $r->get('/store/landing/{id}', [App\Controllers\LandingController::class, 'edit'], ['perm:settings.manage']);
    $r->post('/store/landing/{id}', [App\Controllers\LandingController::class, 'save'], ['perm:settings.manage']);
    $r->post('/store/landing/{id}/copy', [App\Controllers\LandingController::class, 'copy'], ['perm:settings.manage']);
    $r->post('/store/landing/{id}/delete', [App\Controllers\LandingController::class, 'delete'], ['perm:settings.manage']);
    $r->get('/store/coupons', [App\Controllers\CouponController::class, 'index'], ['perm:settings.manage']);
    $r->post('/store/coupons', [App\Controllers\CouponController::class, 'save'], ['perm:settings.manage']);
    $r->post('/store/coupons/{id}', [App\Controllers\CouponController::class, 'save'], ['perm:settings.manage']);
    $r->post('/store/coupons/{id}/delete', [App\Controllers\CouponController::class, 'delete'], ['perm:settings.manage']);

    // সেটিংস ও টিম
    $r->get('/inbox', [App\Controllers\InboxController::class, 'index'], ['perm:orders.edit']);
    $r->get('/inbox/poll', [App\Controllers\InboxController::class, 'poll'], ['perm:orders.edit']);
    $r->get('/inbox/setup', [App\Controllers\InboxController::class, 'setup'], ['perm:settings.manage']);
    $r->post('/inbox/setup', [App\Controllers\InboxController::class, 'connect'], ['perm:settings.manage']);
    $r->get('/inbox/media/{id}', [App\Controllers\InboxController::class, 'media'], ['perm:orders.edit']);
    $r->get('/inbox/{id}', [App\Controllers\InboxController::class, 'thread'], ['perm:orders.edit']);
    $r->post('/inbox/{id}/send', [App\Controllers\InboxController::class, 'send'], ['perm:orders.edit']);
    $r->post('/inbox/{id}/order', [App\Controllers\InboxController::class, 'order'], ['perm:orders.edit']);
    $r->get('/auto-call', [App\Controllers\AutoCallController::class, 'index'], ['perm:settings.manage']);
    $r->post('/auto-call', [App\Controllers\AutoCallController::class, 'save'], ['perm:settings.manage']);
    $r->post('/auto-call/connect', [App\Controllers\AutoCallController::class, 'connect'], ['perm:settings.manage']);
    $r->post('/auto-call/voice/{slot}', [App\Controllers\AutoCallController::class, 'voice'], ['perm:settings.manage']);
    $r->post('/auto-call/test', [App\Controllers\AutoCallController::class, 'test'], ['perm:settings.manage']);
    $r->post('/orders/{id}/message', [OrderController::class, 'message'], ['perm:orders.confirm']);
    $r->post('/orders/{id}/call', [App\Controllers\AutoCallController::class, 'order'], ['perm:orders.confirm']);
    $r->get('/settings', [SettingsController::class, 'index'], ['perm:settings.manage']);
    $r->post('/settings/{section}', [SettingsController::class, 'save'], ['perm:settings.manage']);
    $r->post('/settings/test/{courier}', [SettingsController::class, 'test'], ['perm:settings.manage']);
    $r->post('/integrations', [SettingsController::class, 'addIntegration'], ['perm:settings.manage']);
    $r->post('/integrations/{id}/delete', [SettingsController::class, 'deleteIntegration'], ['perm:settings.manage']);
    $r->post('/integrations/{id}/api-keys', [SettingsController::class, 'wooKeys'], ['perm:settings.manage']);
    $r->post('/integrations/{id}/import', [SettingsController::class, 'wooImport'], ['perm:settings.manage']);
    $r->post('/gsheet/backfill', [SettingsController::class, 'gsheetBackfill'], ['perm:settings.manage']);
    $r->get('/users', [UserController::class, 'index'], ['perm:users.manage']);
    $r->post('/users', [UserController::class, 'store'], ['perm:users.manage']);
    $r->post('/users/{id}/role', [UserController::class, 'role'], ['perm:users.manage']);
    $r->post('/users/{id}/remove', [UserController::class, 'remove'], ['perm:users.manage']);
    $r->post('/permissions', [UserController::class, 'permissions'], ['perm:users.manage']);
    $r->get('/profile', [UserController::class, 'profile']);
    $r->post('/profile', [UserController::class, 'updateProfile']);
});
