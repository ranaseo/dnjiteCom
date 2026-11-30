# Vercel-এ DNJ IT eCom বসানো (app.dnjit.com)

Vercel Pro প্ল্যান লাগবে। Hobby প্ল্যানে ব্যবসার কাজে ব্যবহার করা যায় না, আর cron দিনে একবারের বেশি চলে না।
এখানে কোনো সার্ভার কনসোল লাগে না — ডেটাবেসের টেবিল প্রথম ভিজিটে নিজে থেকে তৈরি হয়।

## ১. কোড GitHub-এ
প্রাইভেট রিপো `dnjit-ecom`-এ পুরো কোড থাকবে। প্রতিবার GitHub-এ নতুন কোড গেলে Vercel নিজে থেকে নতুন সংস্করণ চালু করবে।

## ২. Vercel-এ প্রজেক্ট
1. vercel.com → **Add New → Project** → GitHub থেকে `dnjit-ecom` → **Import**।
2. Framework Preset: **Other**। Build/Output সেটিংস যেমন আছে রেখে দিন (`vercel.json` সব ঠিক করে দেয়)।
3. **Deploy** চাপুন। প্রথমবার "সেটআপ প্রায় শেষ" পেজ দেখাবে — এটাই স্বাভাবিক।

## ৩. ডেটাবেস (Neon PostgreSQL)
1. প্রজেক্টে **Storage → Create Database / Marketplace → Neon → Install**।
2. অঞ্চল (Region) হিসেবে **Singapore** বাছুন — বাংলাদেশের সবচেয়ে কাছে।
3. এই প্রজেক্টের সাথে **Connect** করুন। `DATABASE_URL` নিজে থেকে বসে যাবে।

## ৪. Environment Variables
**Project → Settings → Environment Variables** — Production-এ যোগ করুন:

| নাম | মান |
|---|---|
| `APP_KEY` | সেটআপ পেজে দেখানো `base64:...` মান। **একবার বসিয়ে আর বদলাবেন না, কোথাও লিখে রাখুন** — হারালে কুরিয়ার কী আবার দিতে হবে। |
| `CRON_SECRET` | সেটআপ পেজে দেখানো মান (যেকোনো লম্বা গোপন লেখা) |
| `APP_URL` | `https://app.dnjit.com` |

তারপর **Deployments → সর্বশেষটা → ⋯ → Redeploy**।

ফাংশনের অঞ্চলও Singapore রাখা ভালো: **Settings → Functions → Function Region → Singapore (sin1)** — ডেটাবেসের কাছে থাকলে পেজ দ্রুত খোলে।

## ৫. ডোমেইন
1. **Settings → Domains → Add** → `app.dnjit.com`।
2. Vercel যে DNS রেকর্ড দেখাবে (সাধারণত `CNAME app → cname.vercel-dns.com` ধরনের) সেটা dnjit.com-এর DNS প্যানেলে যোগ করুন।
3. Cloudflare ব্যবহার করলে প্রথমে রেকর্ডটা **DNS only (ধূসর মেঘ)** রাখুন, SSL চালু হলে চাইলে Proxy করতে পারেন।

## ৬. প্রথম লগইন
1. `https://app.dnjit.com/register` → আপনার নাম, দোকান (DNJ Shop), মোবাইল, পাসওয়ার্ড। প্রথম অ্যাকাউন্টই মালিক; এরপর রেজিস্ট্রেশন বন্ধ হয়ে যায়।
2. **সেটিংস → সাধারণ → আরেকটা দোকান খুলুন**: OwnCare BD, Lubab।
3. প্রতিটা দোকানে আলাদা করে **সেটিংস → কুরিয়ার**-এ API কী দিন → "সংযোগ পরীক্ষা"।
4. কুরিয়ারের প্যানেলে webhook URL বসান (সেটিংসে দেখানো আছে)।

## Cron
`vercel.json`-এ প্রতি ৩০ মিনিটে `/cron/courier-sync` চালানো আছে — Vercel নিজে চালায়, `CRON_SECRET` দিয়ে সুরক্ষিত।
চলছে কি না: **Settings → Cron Jobs**।

## কিছু না চললে
- **Deployments → সর্বশেষ → Logs / Runtime Logs** দেখুন — PHP-র সব এরর সেখানে আসে।
- "সেটআপ প্রায় শেষ" বারবার দেখালে: Environment Variable Production-এ দেওয়া হয়েছে কি না দেখে Redeploy করুন।

## প্রযুক্তিগত নোট
- PHP চলে কমিউনিটি runtime `vercel-php@0.7.3` (PHP 8.3) দিয়ে — `api/index.php` সব রিকোয়েস্ট নেয়, CSS/JS/ফন্ট `public/` থেকে সরাসরি।
- Vercel-এ (`VERCEL` env থাকলে) সেশন ডেটাবেসে থাকে, লগ Vercel Logs-এ যায়, স্কিমা বদলালে প্রথম রিকোয়েস্টে মাইগ্রেশন চলে (PostgreSQL advisory lock দিয়ে একবারই)।
- একই কোড cPanel/VPS-এও চলে (README দেখুন) — হোস্টিং বদলাতে চাইলে ডেটাবেস এক্সপোর্ট করে নিলেই হবে।
