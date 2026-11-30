<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

/**
 * কুরিয়ারের পেমেন্ট স্টেটমেন্ট (CSV) আপলোড করে প্রতিটা পার্সেলের পাওনা বনাম পাওয়া টাকা মেলানো।
 * কলামের নাম কুরিয়ার ভেদে আলাদা হয়, তাই পরিচিত নামগুলো নিজে থেকে চেনে।
 */
final class SettlementService
{
    private const COLS = [
        'id' => ['consignment_id', 'consignment id', 'consignmentid', 'cid', 'consignment', 'tracking_code', 'tracking code', 'tracking', 'tracking id', 'parcel id', 'parcel_id', 'invoice', 'merchant_order_id', 'merchant order id', 'order id'],
        'collected' => ['collected_amount', 'collected amount', 'collected', 'cod_amount', 'cod amount', 'cod', 'amount collected', 'cash collection', 'collection'],
        'charge' => ['delivery_charge', 'delivery charge', 'charge', 'delivery fee', 'delivery_fee', 'fee', 'total charge', 'service charge'],
        'net' => ['net', 'payable', 'net payable', 'paid amount', 'payout', 'net amount'],
    ];

    /** @return array{header:array<string,int>,rows:array<int,array<int,string>>} */
    public static function parseCsv(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv) ?? $csv; // Excel-এর BOM
        $lines = preg_split('/\r\n|\n|\r/', trim($csv)) ?: [];
        if (!$lines) {
            return ['header' => [], 'rows' => []];
        }
        $delim = substr_count($lines[0], ';') > substr_count($lines[0], ',') ? ';' : (str_contains($lines[0], "\t") ? "\t" : ',');
        $head = array_map(fn($h) => strtolower(trim((string) $h)), str_getcsv($lines[0], $delim, '"', ''));
        $map = [];
        foreach (self::COLS as $key => $aliases) {
            foreach ($head as $i => $h) {
                if (in_array($h, $aliases, true)) {
                    $map[$key] = $i;
                    break;
                }
            }
        }
        $rows = [];
        foreach (array_slice($lines, 1) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = str_getcsv($line, $delim, '"', '');
        }
        return ['header' => $map, 'rows' => $rows];
    }

    /**
     * @return array{settlement_id:int,matched:int,mismatch:int,not_found:int,duplicate:int,lines_total:float}
     */
    public static function import(int $businessId, string $courier, string $csv, ?string $reference, ?string $receivedAt, ?float $amountReceived, ?string $note = null): array
    {
        $parsed = self::parseCsv($csv);
        if (!isset($parsed['header']['id'])) {
            throw new \InvalidArgumentException('CSV-তে consignment_id / tracking / invoice কলাম পাওয়া যায়নি');
        }
        if (!isset($parsed['header']['collected']) && !isset($parsed['header']['net'])) {
            throw new \InvalidArgumentException('CSV-তে collected/cod বা net কলাম পাওয়া যায়নি');
        }
        return DB::transaction(function () use ($businessId, $courier, $parsed, $reference, $receivedAt, $amountReceived, $note) {
            $h = $parsed['header'];
            $sid = DB::insert('settlements', [
                'business_id' => $businessId, 'courier' => $courier, 'reference' => $reference ?: null,
                'received_at' => $receivedAt ?: today(), 'amount_received' => $amountReceived ?? 0,
                'note' => $note, 'created_by' => Auth::id(), 'created_at' => now(),
            ]);
            $stats = ['matched' => 0, 'mismatch' => 0, 'not_found' => 0, 'duplicate' => 0];
            $total = 0.0;
            foreach ($parsed['rows'] as $row) {
                $ref = trim((string) ($row[$h['id']] ?? ''));
                if ($ref === '') {
                    continue;
                }
                $num = fn(?int $i) => $i === null ? null : (float) str_replace([',', '৳', ' '], '', en_digits((string) ($row[$i] ?? '0')));
                $collected = $num($h['collected'] ?? null);
                $charge = $num($h['charge'] ?? null) ?? 0.0;
                $net = $num($h['net'] ?? null) ?? (($collected ?? 0.0) - $charge);
                $collected ??= $net + $charge;
                $total += $net;

                $ship = DB::one(
                    'SELECT s.* FROM shipments s JOIN orders o ON o.id = s.order_id WHERE s.business_id = ? AND s.courier = ? AND (s.consignment_id = ? OR s.tracking_code = ? OR o.invoice = ?) ORDER BY s.id DESC LIMIT 1',
                    [$businessId, $courier, $ref, $ref, $ref]
                );
                $status = 'not_found';
                $expected = null;
                if ($ship) {
                    $expected = (float) ($ship['cod_collected'] ?? $ship['cod_expected']);
                    if ($ship['settlement_id']) {
                        $status = 'duplicate';
                    } else {
                        $status = abs($expected - $collected) < 0.5 ? 'matched' : 'mismatch';
                        DB::update('shipments', [
                            'settlement_id' => $sid,
                            'settled_amount' => $net,
                            'cod_collected' => $collected,
                            'charge' => $charge > 0 ? $charge : $ship['charge'],
                            'updated_at' => now(),
                        ], ['id' => $ship['id']]);
                    }
                }
                $stats[$status]++;
                DB::insert('settlement_lines', [
                    'settlement_id' => $sid, 'shipment_id' => $ship['id'] ?? null, 'consignment_id' => mb_substr($ref, 0, 60),
                    'collected' => $collected, 'charge' => $charge, 'net' => $net, 'expected' => $expected, 'match_status' => $status,
                ]);
            }
            DB::update('settlements', [
                'lines_total' => round($total, 2),
                'matched_count' => $stats['matched'],
                'unmatched_count' => $stats['mismatch'] + $stats['not_found'],
                'amount_received' => $amountReceived ?? round($total, 2),
            ], ['id' => $sid]);
            Activity::log('cod.imported', 'settlement', $sid, $stats, $businessId);
            return ['settlement_id' => $sid, 'lines_total' => round($total, 2)] + $stats;
        });
    }

    /** ডেলিভারড কিন্তু টাকা এখনো আসেনি — দিন পার হয়ে গেলে বকেয়া */
    public static function outstanding(int $businessId, ?int $overdueDays = null): array
    {
        $overdueDays ??= (int) Settings::get($businessId, 'cod_overdue_days', '7');
        $rows = DB::all(
            "SELECT s.*, o.invoice, o.recipient_name FROM shipments s JOIN orders o ON o.id = s.order_id
             WHERE s.business_id = ? AND s.status IN ('delivered','partial') AND s.settlement_id IS NULL ORDER BY s.delivered_at ASC",
            [$businessId]
        );
        $cut = time() - $overdueDays * 86400;
        $total = $overdue = 0.0;
        $byCourier = [];
        foreach ($rows as &$r) {
            $amt = (float) ($r['cod_collected'] ?? $r['cod_expected']) - (float) $r['charge'];
            $r['due'] = $amt;
            $r['is_overdue'] = $r['delivered_at'] && strtotime($r['delivered_at']) < $cut;
            $total += $amt;
            if ($r['is_overdue']) {
                $overdue += $amt;
            }
            $byCourier[$r['courier']] = ($byCourier[$r['courier']] ?? 0) + $amt;
        }
        return ['rows' => $rows, 'total' => $total, 'overdue' => $overdue, 'by_courier' => $byCourier, 'days' => $overdueDays];
    }
}
