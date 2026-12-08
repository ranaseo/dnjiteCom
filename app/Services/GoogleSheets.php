<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\DB;
use App\Core\HttpClient;

/**
 * নতুন অর্ডার আর অবস্থা বদল Google Sheet-এ।
 * Google-এর OAuth ঝামেলা ছাড়া: শিটের ভেতরে ছোট একটা Apps Script (Web App) বসে,
 * আমরা সেখানে JSON পাঠাই — ইনভয়েস নম্বর মিললে সারি আপডেট, না মিললে নতুন সারি।
 * Web App-এর লিংক জানা থাকলেও টোকেন ছাড়া কেউ শিটে লিখতে পারবে না।
 */
final class GoogleSheets
{
    public const HEADERS = ['ইনভয়েস', 'তারিখ', 'অবস্থা', 'নাম', 'ফোন', 'ঠিকানা', 'পণ্য', 'পরিমাণ', 'সাবটোটাল', 'ডেলিভারি', 'ছাড়', 'মোট', 'অগ্রিম', 'COD', 'উৎস', 'কুরিয়ার', 'ট্র্যাকিং', 'নোট', 'আপডেট'];

    public static function enabled(int $bid): bool
    {
        return Settings::get($bid, 'gsheet_on', '0') === '1' && self::url($bid) !== '';
    }

    public static function url(int $bid): string
    {
        return (string) Settings::get($bid, 'gsheet_url', '');
    }

    /** শিটের স্ক্রিপ্টে বসানো টোকেন (প্রথমবার দরকার হলে তৈরি) */
    public static function token(int $bid): string
    {
        $t = (string) Settings::get($bid, 'gsheet_token', '');
        if ($t === '') {
            $t = random_token(18);
            Settings::set($bid, 'gsheet_token', $t);
        }
        return $t;
    }

    public static function validUrl(string $url): bool
    {
        return (bool) preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]{20,}/exec$#', $url);
    }

    public static function onEvent(array $order): void
    {
        $bid = (int) $order['business_id'];
        if (!self::enabled($bid)) {
            return;
        }
        Outbox::push($bid, 'gsheet', ['order_id' => (int) $order['id']], 'order:' . $order['id'] . ':gs:' . $order['status']);
    }

    public static function registerHandler(): void
    {
        Outbox::register('gsheet', function (array $payload, int $bid): array {
            $order = DB::one('SELECT * FROM orders WHERE id = ? AND business_id = ?', [(int) ($payload['order_id'] ?? 0), $bid]);
            if (!$order) {
                return ['ok' => true, 'error' => null]; // মুছে গেছে — কিছু পাঠানোর নেই
            }
            return self::send($bid, [self::row($order)]);
        });
    }

    /** @param array<int,array<int,string|float>> $rows */
    public static function send(int $bid, array $rows): array
    {
        $url = self::url($bid);
        if ($url === '') {
            return ['ok' => false, 'error' => 'Google Sheet-এর লিংক দেওয়া নেই', 'permanent' => true];
        }
        $r = HttpClient::request('POST', $url, [], ['token' => self::token($bid), 'headers' => self::HEADERS, 'rows' => $rows], 25);
        // Apps Script কাজ শেষ করে উত্তরটা অন্য ঠিকানায় রিডাইরেক্ট করে — ৩০২ মানে লেখা হয়ে গেছে
        if ($r['status'] === 302 || ($r['status'] === 200 && ($r['json']['ok'] ?? false) === true)) {
            return ['ok' => true, 'error' => null];
        }
        if ($r['status'] === 200 && isset($r['json']['error'])) {
            return ['ok' => false, 'error' => 'শিটের স্ক্রিপ্ট: ' . $r['json']['error'], 'permanent' => $r['json']['error'] === 'token'];
        }
        if (in_array($r['status'], [401, 403, 404], true)) {
            return ['ok' => false, 'error' => 'স্ক্রিপ্টে ঢোকা যাচ্ছে না (HTTP ' . $r['status'] . ') — Deploy-এর সময় "Who has access: Anyone" দিন', 'permanent' => true];
        }
        return ['ok' => false, 'error' => $r['error'] ?: 'HTTP ' . $r['status']];
    }

    /** @return array<int,string|float> */
    public static function row(array $o): array
    {
        $items = DB::all('SELECT name, qty FROM order_items WHERE order_id = ? ORDER BY id', [$o['id']]);
        $ship = DB::one("SELECT courier, tracking_code, consignment_id FROM shipments WHERE order_id = ? AND status <> 'cancelled' ORDER BY id DESC LIMIT 1", [$o['id']]);
        $srcLabels = OrderService::SOURCES;
        return [
            (string) $o['invoice'],
            substr((string) $o['created_at'], 0, 16),
            OrderStatus::label((string) $o['status']),
            (string) $o['recipient_name'],
            // শুরুতে ' দিলে শিট ০ মুছে সংখ্যা বানায় না
            "'" . $o['recipient_phone'],
            (string) $o['recipient_address'],
            implode(', ', array_map(fn($i) => $i['name'] . ' × ' . $i['qty'], $items)),
            (float) array_sum(array_column($items, 'qty')),
            (float) $o['subtotal'],
            (float) $o['delivery_charge'],
            (float) ($o['discount'] ?? 0),
            (float) $o['total'],
            (float) ($o['advance_paid'] ?? 0),
            (float) $o['cod_amount'],
            (string) ($srcLabels[$o['source']] ?? $o['source']),
            (string) ($ship['courier'] ?? ''),
            (string) ($ship['tracking_code'] ?? $ship['consignment_id'] ?? ''),
            (string) ($o['note'] ?? ''),
            date('Y-m-d H:i'),
        ];
    }

    /** শিটের Extensions → Apps Script-এ যা বসাতে হবে */
    public static function script(int $bid): string
    {
        $token = self::token($bid);
        return <<<JS
// DNJ IT eCom → Google Sheet (অর্ডার নিজে থেকে আসবে)
const TOKEN = '$token';
const SHEET = 'Orders';

function doPost(e) {
  const data = JSON.parse(e.postData.contents);
  if (data.token !== TOKEN) return out({ ok: false, error: 'token' });
  const lock = LockService.getScriptLock();
  lock.waitLock(20000);
  try {
    const ss = SpreadsheetApp.getActiveSpreadsheet();
    const sh = ss.getSheetByName(SHEET) || ss.insertSheet(SHEET);
    if (sh.getLastRow() === 0) {
      sh.appendRow(data.headers);
      sh.getRange(1, 1, 1, data.headers.length).setFontWeight('bold');
      sh.setFrozenRows(1);
    }
    const last = sh.getLastRow();
    const invoices = last > 1 ? sh.getRange(2, 1, last - 1, 1).getValues().map(r => String(r[0])) : [];
    data.rows.forEach(function (row) {
      const i = invoices.indexOf(String(row[0]));
      if (i >= 0) {
        sh.getRange(i + 2, 1, 1, row.length).setValues([row]);
      } else {
        sh.appendRow(row);
        invoices.push(String(row[0]));
      }
    });
    return out({ ok: true, count: data.rows.length });
  } finally {
    lock.releaseLock();
  }
}

function out(o) {
  return ContentService.createTextOutput(JSON.stringify(o)).setMimeType(ContentService.MimeType.JSON);
}
JS;
    }
}
