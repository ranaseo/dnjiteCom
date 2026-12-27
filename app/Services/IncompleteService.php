<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;

/**
 * অসম্পূর্ণ অর্ডার: ওয়েবসাইটের চেকআউটে ফোন নম্বর দিয়ে অর্ডার না করে চলে যাওয়া গ্রাহক।
 * ওয়েবসাইটে বসানো ছোট একটা স্ক্রিপ্ট ঘরগুলো পূরণের সাথে সাথে এখানে পাঠায়।
 * একই নম্বরে পরে আসল অর্ডার এলে নিজে থেকে "অর্ডার হয়েছে" হয়ে যায়।
 */
final class IncompleteService
{
    public const STATUSES = ['open' => 'ফলো-আপ বাকি', 'converted' => 'অর্ডার হয়েছে', 'dismissed' => 'বাদ'];

    public const DEFAULT_MESSAGE = "আসসালামু আলাইকুম {name}, {shop} থেকে বলছি।\nআপনি {product} অর্ডার করতে গিয়ে শেষ করতে পারেননি। কোনো সমস্যা হয়েছিল কি?\nচাইলে এই মেসেজেই জানান, আমরা অর্ডারটা নিয়ে নেব।\n{link}";

    /** শেষবার লেখার এত মিনিট পরে তালিকায় আসে, যাতে লিখতে লিখতেই কেউ কল না পায় */
    public static function delay(int $bid): int
    {
        return max(5, min(240, (int) Settings::get($bid, 'incomplete_delay', '15')));
    }

    public static function cutoff(int $bid): string
    {
        return date('Y-m-d H:i:s', time() - self::delay($bid) * 60);
    }

    /** মেনুর সংখ্যা: যাদের এখনো যোগাযোগ করা হয়নি */
    public static function waiting(int $bid): int
    {
        return (int) DB::value("SELECT COUNT(*) FROM incomplete_orders WHERE business_id = ? AND status = 'open' AND contacted_at IS NULL AND updated_at <= ?", [$bid, self::cutoff($bid)]);
    }

    /** কল বা WhatsApp চাপলে মনে রাখা */
    public static function contacted(int $bid, int $id, string $how, ?int $userId): bool
    {
        return DB::run("UPDATE incomplete_orders SET contacted_at = ?, contacted_by = ?, contact_how = ?, contacts = contacts + 1 WHERE id = ? AND business_id = ? AND status = 'open'", [now(), $userId, $how === 'whatsapp' ? 'whatsapp' : 'call', $id, $bid])->rowCount() === 1;
    }

    /** গ্রাহকের পাঠানো লেখার লিংক অকেজো করা: নইলে কেউ অন্যের নম্বর আর নিজের লিংক দিয়ে সেলারকে দিয়ে স্প্যাম পাঠাতে পারত */
    private static function plain(string $s): string
    {
        $s = preg_replace('#https?://|www\.#iu', ' ', $s) ?? '';
        $s = preg_replace('/(?<=[\p{L}\p{N}_-])\.(?=\p{L})/u', ' ', $s) ?? ''; // "x.com" → "x com", তাই আর লিংক হয় না
        return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
    }

    /** ফেরার লিংক: শুধু দোকানের নিজের ঠিকানা */
    public static function link(array $row, array $business, array $siteHosts): string
    {
        $url = strtok((string) $row['page_url'], '?#') ?: '';
        $base = $business['store_slug'] && (int) $business['store_enabled'] ? StoreService::baseUrl($business) : '';
        if ($base !== '' && ($url === $base || str_starts_with($url, $base . '/'))) {
            return $url;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        return str_starts_with($url, 'https://') && in_array(preg_replace('/^www\./', '', $host), $siteHosts, true) ? $url : '';
    }

    public static function message(array $row, string $shop, string $template, string $link): string
    {
        $items = json_decode((string) $row['items'], true) ?: [];
        $names = array_filter(array_map(function ($i) {
            $n = self::plain((string) $i['name']);
            $o = self::plain((string) ($i['options'] ?? ''));
            return $n === '' ? '' : $n . ($o !== '' ? " ($o)" : '') . ((int) $i['qty'] > 1 ? ' ' . bn_always((int) $i['qty']) . 'টা' : '');
        }, array_slice($items, 0, 3)));
        $product = $names ? implode(', ', $names) . (count($items) > 3 ? ' ইত্যাদি' : '') : 'আমাদের ওয়েবসাইটে';
        $text = strtr($template, ['{name}' => mb_substr(self::plain((string) $row['name']), 0, 60), '{shop}' => $shop, '{product}' => $product, '{link}' => $link]);
        // নাম বা লিংক না থাকলে ফাঁকা জায়গা আর লাইন গুছিয়ে নেওয়া
        return trim(preg_replace(['/ +([,।])/u', '/ {2,}/', "/\n{3,}/"], ['$1', ' ', "\n\n"], $text) ?? $text);
    }

    /** @return array{ok:bool,id?:int,error?:string} */
    public static function record(array $integration, array $in, ?string $ip): array
    {
        $bid = (int) $integration['business_id'];
        $session = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($in['session'] ?? '')) ?? '';
        if (strlen($session) < 8) {
            return ['ok' => false, 'error' => 'session'];
        }
        $session = substr($session, 0, 64);
        $phone = Phone::normalize((string) ($in['phone'] ?? ''));
        if (!$phone) {
            return ['ok' => false, 'error' => 'phone']; // সম্পূর্ণ নম্বর না পেলে রাখি না
        }
        $items = [];
        foreach (array_slice(is_array($in['items'] ?? null) ? $in['items'] : [], 0, 30) as $i) {
            if (!is_array($i)) {
                continue;
            }
            $items[] = [
                'name' => mb_substr(trim((string) ($i['name'] ?? '')), 0, 150),
                'qty' => max(1, min(999, (int) ($i['qty'] ?? 1))),
                'price' => max(0, round((float) ($i['price'] ?? 0), 2)),
                'sku' => mb_substr(trim((string) ($i['sku'] ?? '')), 0, 60),
                'pid' => max(0, (int) ($i['pid'] ?? 0)),
                'options' => mb_substr(trim((string) ($i['options'] ?? '')), 0, 200),
            ];
        }
        $details = [];
        foreach (array_slice(is_array($in['details'] ?? null) ? $in['details'] : [], 0, 12) as $d) {
            if (is_array($d) && is_string($d['value'] ?? null) && trim($d['value']) !== '') {
                $details[] = (trim((string) ($d['label'] ?? '')) !== '' ? mb_substr(trim((string) $d['label']), 0, 60) . ': ' : '') . mb_substr(trim($d['value']), 0, 150);
            }
        }
        $data = [
            'integration_id' => $integration['id'],
            'phone' => $phone,
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 150) ?: null,
            'address' => mb_substr(trim((string) ($in['address'] ?? '')), 0, 500) ?: null,
            'items' => $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null,
            'details' => $details ? mb_substr(implode(' · ', $details), 0, 500) : null,
            'total' => max(0, min(10000000, round((float) ($in['total'] ?? 0), 2))),
            'page_url' => mb_substr((string) ($in['url'] ?? ''), 0, 250) ?: null,
            'ip' => $ip ? substr($ip, 0, 45) : null,
            'updated_at' => now(),
        ];
        $existing = DB::one('SELECT id, status FROM incomplete_orders WHERE business_id = ? AND session_key = ?', [$bid, $session]);
        if ($existing) {
            if ($existing['status'] !== 'open') {
                return ['ok' => true, 'id' => (int) $existing['id']];
            }
            DB::update('incomplete_orders', $data, ['id' => $existing['id']]);
            return ['ok' => true, 'id' => (int) $existing['id']];
        }
        // একই নম্বরে গত ১ ঘণ্টায় আসল অর্ডার হয়ে থাকলে এটা অসম্পূর্ণ নয়
        if (DB::value('SELECT id FROM orders WHERE business_id = ? AND recipient_phone = ? AND created_at >= ?', [$bid, $phone, date('Y-m-d H:i:s', time() - 3600)])) {
            return ['ok' => true];
        }
        // অন্য ব্রাউজার/ট্যাব থেকে একই নম্বর: নতুন সারি নয়, আগেরটাই হালনাগাদ (একজন = একটা কল)
        $same = DB::value("SELECT id FROM incomplete_orders WHERE business_id = ? AND phone = ? AND status = 'open' AND created_at >= ? ORDER BY id DESC LIMIT 1", [$bid, $phone, date('Y-m-d H:i:s', time() - 7 * 86400)]);
        if ($same) {
            DB::update('incomplete_orders', $data + ['session_key' => $session], ['id' => $same]);
            return ['ok' => true, 'id' => (int) $same];
        }
        try {
            $id = DB::insert('incomplete_orders', $data + ['business_id' => $bid, 'session_key' => $session, 'status' => 'open', 'created_at' => now()]);
        } catch (\PDOException $e) {
            if (str_starts_with((string) $e->getCode(), '23')) {
                return ['ok' => true];
            }
            throw $e;
        }
        return ['ok' => true, 'id' => $id];
    }

    /** নতুন অর্ডার এলে একই নম্বরের খোলা অসম্পূর্ণগুলো "অর্ডার হয়েছে" */
    public static function markConverted(array $order): void
    {
        DB::run(
            "UPDATE incomplete_orders SET status = 'converted', order_id = ?, updated_at = ? WHERE business_id = ? AND phone = ? AND status = 'open' AND created_at >= ?",
            [$order['id'], now(), $order['business_id'], $order['recipient_phone'], date('Y-m-d H:i:s', time() - 7 * 86400)]
        );
    }

    public static function dismiss(int $businessId, int $id): void
    {
        DB::run("UPDATE incomplete_orders SET status = 'dismissed', updated_at = ? WHERE id = ? AND business_id = ? AND status = 'open'", [now(), $id, $businessId]);
    }

    /** ওয়েবসাইটে বসানোর জাভাস্ক্রিপ্ট (WooCommerce ক্লাসিক চেকআউট ও CartFlows-এর একই ঘরের নাম) */
    public static function snippet(string $publicKey): string
    {
        // ফাইলটা আমাদের সার্ভার থেকে আসে, তাই পরে উন্নতি হলে ওয়েবসাইটে আর হাত দিতে হয় না
        return '<script src="' . e(url('collect/' . $publicKey . '.js')) . '" defer></script>';
    }

    public static function script(string $publicKey): string
    {
        $endpoint = url('collect/' . $publicKey);
        $js = <<<'JS'
(function(){if(window.__dnjit_ic)return;window.__dnjit_ic=1;var E="__ENDPOINT__";if(!document.querySelector('form.checkout,form.woocommerce-checkout'))return;
var k="dnjit_ic",s=sessionStorage.getItem(k);if(!s){s=Date.now().toString(36)+Math.random().toString(36).slice(2,10);sessionStorage.setItem(k,s);}
function v(n){var e=document.querySelector('[name="'+n+'"]');return e?(e.value||"").trim():"";}
function txt(e){return e?(e.textContent||"").replace(/\s+/g," ").replace(/\s*\*\s*$/,"").trim():"";}
function num(e){var m=txt(e).match(/\d[\d,]*(\.\d+)?/);return m?parseFloat(m[0].replace(/,/g,"")):0;}
function pname(td){var x=td.querySelector('.wcf-product-name');if(x&&txt(x))return txt(x);var c=td.cloneNode(true);c.querySelectorAll('.product-quantity,.variation,img,script,style').forEach(function(z){z.remove();});return txt(c);}
function items(){var r=[];document.querySelectorAll('.woocommerce-checkout-review-order-table .cart_item, .wcf-product-table .cart_item').forEach(function(t){var n=t.querySelector('.product-name');if(!n)return;
var o=[];n.querySelectorAll('dl.variation dt').forEach(function(x){o.push(txt(x)+" "+txt(x.nextElementSibling));});
r.push({name:pname(n),options:o.join(", "),qty:parseInt(num(t.querySelector('.product-quantity')))||1,price:num(t.querySelector('.product-total .amount'))});});return r;}
function total(){return num(document.querySelector('.order-total .amount'));}
var STD=/^billing_(first_name|last_name|company|country|address_1|address_2|city|state|postcode|phone|email)$/;
function labels(e){return e.id?Array.prototype.filter.call(document.querySelectorAll('label'),function(l){return l.htmlFor===e.id;}):[];}
function details(){var r=[];document.querySelectorAll('form.checkout [name], form.woocommerce-checkout [name]').forEach(function(e){var n=e.name;if(!(/^billing_/.test(n)&&!STD.test(n)||n==="order_comments")||e.type==="hidden")return;
var pick=e.type==="radio"||e.type==="checkbox";if(pick&&!e.checked)return;var ls=labels(e),row=e.closest('.form-row'),g=txt(row&&row.querySelector('label'))||txt(ls[0]);
var val=pick?(txt(ls[ls.length-1])||e.value):(e.tagName==="SELECT"?(e.value?txt(e.options[e.selectedIndex]):""):(e.value||"").trim());
if(val&&!r.some(function(x){return x.label===g&&x.value===val;}))r.push({label:n==="order_comments"?"নোট":(val===g?"":g),value:val});});return r;}
var last="",t;function send(){var ph=v("billing_phone").replace(/[^\d]/g,"");if(ph.length<11)return;
var d={session:s,phone:ph,name:(v("billing_first_name")+" "+v("billing_last_name")).trim(),address:[v("billing_address_1"),v("billing_address_2"),v("billing_city")].filter(Boolean).join(", "),items:items(),details:details(),total:total(),url:location.href};
var j=JSON.stringify(d);if(j===last)return;last=j;
if(navigator.sendBeacon){navigator.sendBeacon(E,new Blob([j],{type:"text/plain"}));}else{fetch(E,{method:"POST",body:j,keepalive:true,mode:"no-cors"});}}
document.addEventListener("input",function(e){if(e.target&&/^billing_/.test(e.target.name||"")){clearTimeout(t);t=setTimeout(send,1500);}},true);
document.addEventListener("change",function(e){if(e.target&&/^billing_/.test(e.target.name||""))send();},true);
window.addEventListener("pagehide",send);})();
JS;
        return str_replace('__ENDPOINT__', $endpoint, $js);
    }
}
