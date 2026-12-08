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
            ];
        }
        $data = [
            'integration_id' => $integration['id'],
            'phone' => $phone,
            'name' => mb_substr(trim((string) ($in['name'] ?? '')), 0, 150) ?: null,
            'address' => mb_substr(trim((string) ($in['address'] ?? '')), 0, 500) ?: null,
            'items' => $items ? json_encode($items, JSON_UNESCAPED_UNICODE) : null,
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
        $endpoint = url('collect/' . $publicKey);
        $js = <<<'JS'
(function(){var E="__ENDPOINT__";if(!document.querySelector('form.checkout,form.woocommerce-checkout'))return;
var k="dnjit_ic",s=sessionStorage.getItem(k);if(!s){s=Date.now().toString(36)+Math.random().toString(36).slice(2,10);sessionStorage.setItem(k,s);}
function v(n){var e=document.querySelector('[name="'+n+'"]');return e?(e.value||"").trim():"";}
function items(){var r=[];document.querySelectorAll('.woocommerce-checkout-review-order-table .cart_item, .wcf-product-table .cart_item').forEach(function(t){var n=t.querySelector('.product-name');var q=(t.querySelector('.product-quantity')||{}).textContent||"1";var p=(t.querySelector('.product-total .amount')||{}).textContent||"0";
if(n)r.push({name:n.childNodes[0]?n.childNodes[0].textContent.trim():n.textContent.trim(),qty:parseInt(q.replace(/\D/g,""))||1,price:parseFloat(p.replace(/[^\d.]/g,""))||0});});return r;}
function total(){var e=document.querySelector('.order-total .amount');return e?parseFloat(e.textContent.replace(/[^\d.]/g,""))||0:0;}
var last="",t;function send(){var ph=v("billing_phone").replace(/[^\d]/g,"");if(ph.length<11)return;
var d={session:s,phone:ph,name:(v("billing_first_name")+" "+v("billing_last_name")).trim(),address:[v("billing_address_1"),v("billing_address_2"),v("billing_city")].filter(Boolean).join(", "),items:items(),total:total(),url:location.href};
var j=JSON.stringify(d);if(j===last)return;last=j;
if(navigator.sendBeacon){navigator.sendBeacon(E,new Blob([j],{type:"text/plain"}));}else{fetch(E,{method:"POST",body:j,keepalive:true,mode:"no-cors"});}}
document.addEventListener("input",function(e){if(e.target&&/^billing_/.test(e.target.name||"")){clearTimeout(t);t=setTimeout(send,1500);}},true);
document.addEventListener("change",function(e){if(e.target&&/^billing_/.test(e.target.name||""))send();},true);
window.addEventListener("pagehide",send);})();
JS;
        return '<script>' . str_replace('__ENDPOINT__', $endpoint, $js) . '</script>';
    }
}
