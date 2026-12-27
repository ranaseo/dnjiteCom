# DNJ IT eCom — অর্ডার ম্যানেজমেন্ট প্যানেল (MVP)

অনলাইন সেলারদের জন্য বাংলা প্যানেল: অর্ডার নেওয়া → ফ্রড চেক → কুরিয়ার বুকিং → লেবেল প্রিন্ট → COD মিলানো → আসল লাভের হিসাব।
একই লগইনে একাধিক দোকান (DNJ Shop, OwnCare BD, Lubab…) আলাদা আলাদা চালানো যায়।

## কী কী আছে

| মডিউল | কাজ |
|---|---|
| অর্ডার | সব চ্যানেলের অর্ডার এক তালিকায়, স্ট্যাটাস ট্যাব, খোঁজা, বাল্ক কনফার্ম/হোল্ড/বাতিল, ডুপ্লিকেট সতর্কতা |
| মেসেজ পেস্ট | গ্রাহকের মেসেজ পেস্ট করলে নাম, ফোন, ঠিকানা, জেলা, পণ্য, পরিমাণ নিজে থেকে বসে (বাংলা/ইংরেজি/Banglish) |
| ফ্রড চেক | Steadfast (`/fraud_check/score`) ও Pathao-র অফিসিয়াল API + সব দোকানের নিজস্ব ডেটা; ২৪ ঘণ্টা ক্যাশ; ব্লক লিস্ট |
| কুরিয়ার | Steadfast (বাল্ক ৫০০ পর্যন্ত) ও Pathao বুকিং, A4/স্টিকার লেবেল ও বারকোড, webhook ও cron দিয়ে স্ট্যাটাস আপডেট |
| COD | কুরিয়ারের পেমেন্ট CSV আপলোড করে পার্সেল ধরে মেলানো, গরমিল/অজানা/ডুপ্লিকেট ধরা, বকেয়া তালিকা |
| লাভ-ক্ষতি | বিক্রি − ক্রয়মূল্য − কুরিয়ার চার্জ − রিটার্ন চার্জ − খরচ; পণ্য ও জেলাভিত্তিক রিটার্ন |
| স্টক | বুক হলে কমে, রিটার্নে ফেরত, লো-স্টক সতর্কতা, স্টক ইতিহাস |
| টিম | মালিক, ম্যানেজার, মডারেটর, প্যাকার, হিসাবরক্ষক; কোন রোল কী পারবে মালিক ঠিক করে দেন |
| ওয়েবসাইটে ফেরত | নিজেদের বানানো সাইট (যেমন Just Decor) Secret দিয়ে সই করা `shop.connect` ওয়েবহুকে `status_url` জানালে অর্ডারের অবস্থা, কুরিয়ার আর ট্র্যাকিং কোড সেখানে যায় (`X-DNJIT-Signature` সইসহ) |
| WooCommerce | webhook দিয়ে ওয়েবসাইটের অর্ডার নিজে থেকে আসে (সিগনেচার যাচাইসহ), SKU মিললে স্টকের সাথে জোড়া |
| অটো কল | নতুন অর্ডারে গ্রাহককে নিজে থেকে কল (AwajDigital); ১ চাপলে কনফার্ম, ২ চাপলে বাতিল; না ধরলে আবার কল |
| WhatsApp ইনবক্স | WhatsApp Cloud API দিয়ে মেসেজ আসা, উত্তর, ছবি, চ্যাট থেকে অর্ডার; প্রতি দোকানের নিজের নম্বর |
| SMS | যেকোনো বাংলাদেশি SMS গেটওয়ের URL বসিয়ে কনফার্ম/শিপড SMS |

> **Vercel-এ বসাতে:** [DEPLOY-VERCEL.md](DEPLOY-VERCEL.md) দেখুন (Neon PostgreSQL, কোনো সার্ভার কনসোল লাগে না)।

## দরকার

- PHP 8.2 বা নতুন (pdo_sqlite বা pdo_mysql, curl, mbstring, sodium) — সাধারণ cPanel হোস্টিংয়ে থাকে
- কোনো Composer প্যাকেজ লাগে না
- ডেটাবেস: SQLite (শুরুর জন্য যথেষ্ট), PostgreSQL (Vercel/Neon) বা MySQL 8 — `DATABASE_URL` দিলে সেটাই ব্যবহার হয়

## দ্রুত চালু (নিজের কম্পিউটারে)

```bash
cp .env.example .env
php bin/console key:generate
php bin/console migrate
php bin/console demo          # ঐচ্ছিক: ডেমো ডেটা, লগইন 01700000000 / demo1234
php -S 127.0.0.1:8000 -t public public/index.php
```

ব্রাউজারে http://127.0.0.1:8000 খুলুন। ডেমো না চালালে `/register` থেকে প্রথম অ্যাকাউন্ট (মালিক) খুলুন।

## সার্ভারে বসানো

### cPanel (shared hosting)
1. সব ফাইল আপলোড করুন, যেমন `/home/USER/dnjit-ecom`।
2. সাবডোমেইন (যেমন `app.dnjit.com`) বানিয়ে **Document Root** দিন `dnjit-ecom/public`।
   Document Root বদলানো না গেলে মূল ফোল্ডারের `.htaccess` নিজে থেকে `public/`-এ পাঠাবে।
3. cPanel Terminal বা SSH-এ:
   ```bash
   cd ~/dnjit-ecom
   cp .env.example .env      # APP_URL=https://app.dnjit.com বসান
   php bin/console key:generate
   php bin/console migrate
   ```
4. MySQL চাইলে cPanel-এ ডেটাবেস বানিয়ে `.env`-এ `DB_DRIVER=mysql` ও বাকি তথ্য দিন, তারপর আবার `migrate`।
5. **Cron Jobs**-এ প্রতি ৩০ মিনিটে:
   ```
   */30 * * * * php /home/USER/dnjit-ecom/bin/console courier:sync >> /home/USER/dnjit-ecom/storage/logs/cron.log 2>&1
   ```
6. `storage/` ফোল্ডারে লেখার অনুমতি থাকতে হবে (755/775)।

### VPS (Nginx)
```nginx
server {
    server_name app.dnjit.com;
    root /var/www/dnjit-ecom/public;
    index index.php;
    location / { try_files $uri /index.php?$query_string; }
    location ~ \.php$ { include fastcgi_params; fastcgi_pass unix:/run/php/php8.3-fpm.sock; fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name; }
    location ~* \.(css|js|woff2)$ { expires 30d; }
}
```
HTTPS-এর জন্য `certbot --nginx`। Cloudflare ব্যবহার করলে SSL মোড "Full (strict)" দিন।

## প্রথম সেটআপ (প্যানেলের ভেতরে)

1. **সেটিংস → সাধারণ**: ব্যবসার নাম/ফোন (লেবেলে ছাপা হবে), ইনভয়েসের শুরু, ডিফল্ট ডেলিভারি ও রিটার্ন চার্জ।
2. **সেটিংস → কুরিয়ার**:
   - Steadfast: মার্চেন্ট প্যানেলের API Key ও Secret Key → "সংযোগ পরীক্ষা" (ব্যালেন্স দেখাবে)। ভুল কী দিয়ে বারবার চেষ্টা করলে Steadfast ১ ঘণ্টা লক করে।
   - Pathao: Client ID/Secret, মার্চেন্ট ইমেইল/পাসওয়ার্ড → "সংযোগ পরীক্ষা ও স্টোর আনুন" → Store ID বাছাই।
   - Webhook URL দুটো কুরিয়ারের প্যানেলে বসান (স্ট্যাটাস সাথে সাথে আপডেট হবে; না দিলেও cron দিয়ে আসবে)।
3. **পণ্য ও স্টক**: পণ্য, ক্রয়মূল্য, SKU যোগ করুন (ক্রয়মূল্য ছাড়া লাভের হিসাব ঠিক হবে না)।
4. **টিম ও অনুমতি**: মডারেটর/প্যাকারদের মোবাইল নম্বর দিয়ে যোগ করুন।
5. **সেটিংস → ওয়েবসাইট সংযোগ**: WooCommerce স্টোর যোগ করে Delivery URL ও Secret WooCommerce → Settings → Advanced → Webhooks-এ বসান (Topic: Order created)।
6. একই মালিকের আরেকটা দোকান: `php bin/console business:add 01XXXXXXXXX "OwnCare BD"` — উপরের ড্রপডাউন থেকে দোকান বদলানো যাবে।

## টেস্ট

```bash
php tests/run.php
```
আলাদা in-memory ডেটাবেসে ৭৮টা টেস্ট চলে: পার্সার, Steadfast/Pathao বুকিং (নকল API দিয়ে), webhook যাচাই ও ডুপ্লিকেট, ফ্রড স্কোর, WooCommerce সিগনেচার, COD মিলানো, লাভের হিসাব, অনুমতি, এক দোকানের ডেটা অন্য দোকান থেকে আলাদা থাকা।

## CSS বদলালে

ডিজাইন Tailwind CSS v4 দিয়ে বানানো, তৈরি করা ফাইল `public/assets/app.css`-এ আছে। ক্লাস বদলালে:
```bash
npm install && npm run build
```

## ফোল্ডার

```
app/Core          রাউটার, ডেটাবেস, লগইন, CSRF, এনক্রিপশন, HTTP ক্লায়েন্ট
app/Controllers   পেজের কাজ
app/Services      ব্যবসার নিয়ম: অর্ডার, ফ্রড, কুরিয়ার ড্রাইভার, স্টক, COD, লাভ, SMS, WooCommerce
app/routes.php    সব URL ও কোনটায় কী অনুমতি লাগে
database/         স্কিমা ও ডেমো ডেটা
views/            বাংলা পেজ (PHP টেমপ্লেট)
public/           ওয়েব রুট: index.php, CSS, JS, ফন্ট (Noto Sans Bengali, OFL লাইসেন্স)
storage/          SQLite ডেটাবেস, লগ, ক্যাশ — বাইরে থেকে খোলা যায় না
bin/console       কমান্ড: migrate, key:generate, courier:sync, user:create, business:add, demo
api/index.php     Vercel-এর PHP ফাংশন (vercel.json দেখুন)
```

## নতুন কুরিয়ার যোগ করা

`app/Services/Couriers/CourierDriver.php` ইন্টারফেস মেনে একটা ক্লাস লিখুন (`book`, `status`, `customerHistory`, `trackingUrl`),
`Couriers::ALL` ও `Couriers::make`-এ নাম যোগ করুন, `StatusMap`-এ স্ট্যাটাস ম্যাপ দিন। RedX-এর Open API ও Paperfly পরের ধাপে।

## নিরাপত্তা

- কুরিয়ার/SMS কী ডেটাবেসে sodium দিয়ে এনক্রিপ্ট করা থাকে (`APP_KEY` দিয়ে) — `.env` ও `APP_KEY`-এর ব্যাকআপ রাখুন।
- সব ফর্মে CSRF টোকেন, পাসওয়ার্ড bcrypt, লগইনে ১৫ মিনিটে ৮ বার ভুল হলে আটকায়।
- প্রতিটা কোয়েরি `business_id` দিয়ে আলাদা — এক দোকান অন্য দোকানের অর্ডার দেখতে পারে না।
- ফ্রড নেটওয়ার্কে অন্য দোকান শুধু সংখ্যা (ডেলিভারড/রিটার্ন/ব্লক) দেখে, কারো নাম-ঠিকানা নয়।
- Webhook: Steadfast-এ Bearer টোকেন, Pathao-তে সিগনেচার, WooCommerce-এ HMAC-SHA256 যাচাই।

## জানা সীমাবদ্ধতা (MVP)

- আসল Steadfast/Pathao অ্যাকাউন্টে এখনো লাইভ টেস্ট হয়নি — নকল উত্তর দিয়ে টেস্ট করা। প্রথমে Pathao sandbox আর Steadfast-এ ১–২টা আসল পার্সেল দিয়ে পরীক্ষা করুন।
- Pathao-র `user/success` (ফ্রড) উত্তরের গঠন সরকারিভাবে ডকুমেন্টেড নয়; কোড কয়েকটা সম্ভাব্য ফিল্ড থেকে সংখ্যা খোঁজে।
- SQLite ও PostgreSQL-এ পুরো টেস্ট চলেছে (`TEST_DATABASE_URL=postgres://... php tests/run.php`); MySQL-এর কোড লেখা আছে কিন্তু এখনো MySQL সার্ভারে চালিয়ে দেখা হয়নি।
- অটো কনফার্মেশন কল, ইনবক্স, AI, POS, Android অ্যাপ, SaaS বিলিং — প্ল্যান অনুযায়ী পরের ধাপে।
