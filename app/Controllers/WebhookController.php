<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\Couriers\StatusMap;
use App\Services\Settings;
use App\Services\ShipmentService;
use App\Services\SiteStatus;
use App\Services\WooImporter;

/**
 * কুরিয়ার ও WooCommerce থেকে আসা webhook।
 * URL-এর টোকেন দিয়ে ব্যবসা চেনা হয়, তারপর প্রতিটা সার্ভিসের নিজের নিয়মে যাচাই।
 */
final class WebhookController
{
    private function business(string $token): ?array
    {
        return strlen($token) >= 16 ? DB::one("SELECT * FROM businesses WHERE webhook_token = ? AND status = 'active'", [$token]) : null;
    }

    /** Steadfast: Authorization: Bearer <আপনার দেওয়া টোকেন>; payload: consignment_id, invoice, status, cod_amount, updated_at */
    public function steadfast(Request $req, string $token): Response
    {
        $b = $this->business($token);
        if (!$b) {
            return Response::json(['status' => 'error', 'message' => 'unknown'], 404);
        }
        $expected = (string) Settings::get((int) $b['id'], 'steadfast_webhook_token', '');
        $auth = (string) ($req->header('authorization') ?? '');
        if ($expected === '' || !hash_equals('Bearer ' . $expected, $auth)) {
            return Response::json(['status' => 'error', 'message' => 'unauthorized'], 401);
        }
        $p = $req->json() ?: $req->post;
        $cid = (string) ($p['consignment_id'] ?? '');
        $ship = $cid !== '' ? DB::one("SELECT * FROM shipments WHERE business_id = ? AND courier = 'steadfast' AND consignment_id = ?", [$b['id'], $cid]) : null;
        if (!$ship && !empty($p['invoice'])) {
            $ship = DB::one("SELECT s.* FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.courier = 'steadfast' AND o.invoice = ? ORDER BY s.id DESC LIMIT 1", [$b['id'], (string) $p['invoice']]);
        }
        if (!$ship) {
            return Response::json(['status' => 'success', 'message' => 'ignored']);
        }
        // পুরোনো ইভেন্ট দেরিতে এলে বাদ
        $updatedAt = (string) ($p['updated_at'] ?? '');
        if ($updatedAt !== '' && $ship['courier_updated_at'] && strcmp($updatedAt, (string) $ship['courier_updated_at']) < 0) {
            return Response::json(['status' => 'success', 'message' => 'stale']);
        }
        $courierStatus = isset($p['status']) ? (string) $p['status'] : null;
        if ($courierStatus !== null) {
            $cod = isset($p['cod_amount']) && is_numeric($p['cod_amount']) ? (float) $p['cod_amount'] : null;
            $charge = isset($p['delivery_charge']) && is_numeric($p['delivery_charge']) ? (float) $p['delivery_charge'] : null;
            $mapped = StatusMap::steadfast($courierStatus);
            ShipmentService::applyStatus($ship, $mapped, $courierStatus, 'webhook', $p, in_array($mapped, ['delivered', 'partial'], true) ? $cod : null, $charge);
        }
        if ($updatedAt !== '') {
            DB::update('shipments', ['courier_updated_at' => mb_substr($updatedAt, 0, 40)], ['id' => $ship['id']]);
        }
        return Response::json(['status' => 'success']);
    }

    /** Pathao: X-Pathao-Signature = আপনার webhook secret; প্রথমবার "webhook_integration" ইভেন্ট আসে */
    public function pathao(Request $req, string $token): Response
    {
        $b = $this->business($token);
        if (!$b) {
            return Response::json(['message' => 'unknown'], 404);
        }
        $secret = (string) Settings::get((int) $b['id'], 'pathao_webhook_secret', '');
        $p = $req->json() ?: $req->post;
        $integrationHeader = ['X-Pathao-Merchant-Webhook-Integration-Secret' => (string) ($req->header('x-pathao-merchant-webhook-integration-secret') ?: $secret)];
        if (($p['event'] ?? '') === 'webhook_integration') {
            return Response::json(['status' => 202, 'message' => 'Webhook integration successful'], 202, $integrationHeader);
        }
        $sig = (string) ($req->header('x-pathao-signature') ?? '');
        if ($secret === '' || !hash_equals($secret, $sig)) {
            return Response::json(['message' => 'Invalid webhook signature'], 401);
        }
        $cid = (string) ($p['consignment_id'] ?? '');
        $ship = $cid !== '' ? DB::one("SELECT * FROM shipments WHERE business_id = ? AND courier = 'pathao' AND consignment_id = ?", [$b['id'], $cid]) : null;
        if (!$ship && !empty($p['merchant_order_id'])) {
            $ship = DB::one("SELECT s.* FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.courier = 'pathao' AND o.invoice = ? ORDER BY s.id DESC LIMIT 1", [$b['id'], (string) $p['merchant_order_id']]);
        }
        if ($ship) {
            $raw = (string) ($p['order_status'] ?? $p['event'] ?? '');
            if ($raw !== '') {
                $cod = isset($p['collected_amount']) && is_numeric($p['collected_amount']) ? (float) $p['collected_amount'] : null;
                $charge = isset($p['delivery_fee']) && is_numeric($p['delivery_fee']) ? (float) $p['delivery_fee'] : null;
                ShipmentService::applyStatus($ship, StatusMap::pathao($raw), $raw, 'webhook', $p, $cod, $charge);
            }
        }
        return Response::json(['status' => 202, 'message' => 'Webhook received successfully'], 202, $integrationHeader);
    }

    public function woocommerce(Request $req, string $token): Response
    {
        $int = DB::one("SELECT * FROM integrations WHERE token = ? AND type = 'woocommerce' AND is_active = 1", [$token]);
        if (!$int) {
            return Response::json(['ok' => false], 404);
        }
        // webhook তৈরির সময় WooCommerce একটা ping পাঠায় (webhook_id=...)
        if (!str_contains((string) $req->header('content-type'), 'json') && isset($req->post['webhook_id'])) {
            return Response::json(['ok' => true, 'ping' => true]);
        }
        if (!WooImporter::verify($req->raw, $req->header('x-wc-webhook-signature'), WooImporter::secretFor($int))) {
            return Response::json(['ok' => false, 'error' => 'bad signature'], 401);
        }
        $topic = (string) ($req->header('x-wc-webhook-topic') ?? 'order.created');
        // নিজেদের বানানো সাইট: অর্ডারের অবস্থা কোথায় ফেরত যাবে জানায় (সই উপরে যাচাই হয়েছে)
        if ($topic === 'shop.connect') {
            return Response::json(['ok' => true, 'status_sync' => SiteStatus::connect($int, (string) ($req->json()['status_url'] ?? ''))]);
        }
        if (!str_starts_with($topic, 'order.')) {
            return Response::json(['ok' => true, 'ignored' => $topic]);
        }
        $r = WooImporter::handle($int, $req->json());
        return Response::json(['ok' => true] + $r);
    }
}
