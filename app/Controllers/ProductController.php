<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\HttpError;
use App\Core\Request;
use App\Core\Response;
use App\Services\Activity;
use App\Services\StockService;

final class ProductController
{
    public function index(Request $req): string
    {
        $q = trim($req->str('q'));
        $where = 'business_id = ?';
        $params = [bid()];
        if ($q !== '') {
            $like = DB::like();
            $where .= " AND (name $like ? OR sku $like ? OR barcode = ?)";
            array_push($params, "%$q%", "%$q%", $q);
        }
        if ($req->str('low') === '1') {
            $where .= ' AND stock <= low_stock_alert';
        }
        $products = DB::all("SELECT * FROM products WHERE $where ORDER BY is_active DESC, name LIMIT 500", $params);
        $stockValue = (float) DB::value('SELECT COALESCE(SUM(stock * cost_price),0) FROM products WHERE business_id = ? AND stock > 0', [bid()]);
        return view('products/index', ['title' => 'পণ্য ও স্টক', 'products' => $products, 'q' => $q, 'stockValue' => $stockValue]);
    }

    public function create(Request $req): string
    {
        return view('products/form', ['title' => 'নতুন পণ্য', 'product' => null, 'movements' => []]);
    }

    public function store(Request $req): never
    {
        $data = $this->input($req);
        $data['stock'] = 0;
        $id = DB::insert('products', $data + ['business_id' => bid(), 'created_at' => now(), 'updated_at' => now()]);
        $opening = $req->int('opening_stock');
        if ($opening !== 0) {
            StockService::move(bid(), $id, $opening, 'opening');
        }
        Activity::log('product.created', 'product', $id);
        flash('success', 'পণ্য যোগ হয়েছে');
        redirect('/products');
    }

    public function edit(Request $req, string $id): string
    {
        $p = $this->find((int) $id);
        $movements = DB::all('SELECT m.*, u.name AS user_name FROM stock_movements m LEFT JOIN users u ON u.id = m.user_id WHERE m.product_id = ? ORDER BY m.id DESC LIMIT 50', [$p['id']]);
        return view('products/form', ['title' => $p['name'], 'product' => $p, 'movements' => $movements]);
    }

    public function update(Request $req, string $id): never
    {
        $p = $this->find((int) $id);
        DB::update('products', $this->input($req) + ['updated_at' => now()], ['id' => $p['id']]);
        Activity::log('product.updated', 'product', (int) $p['id']);
        flash('success', 'পণ্য আপডেট হয়েছে');
        redirect('/products');
    }

    public function adjust(Request $req, string $id): never
    {
        $p = $this->find((int) $id);
        $qty = $req->int('qty');
        $reason = in_array($req->str('reason'), ['purchase', 'adjust', 'damage', 'return'], true) ? $req->str('reason') : 'adjust';
        if ($qty === 0) {
            throw new \InvalidArgumentException('পরিমাণ দিন (কমাতে চাইলে মাইনাস, যেমন -২)');
        }
        StockService::move(bid(), (int) $p['id'], $qty, $reason, $req->str('reference') ?: null);
        flash('success', 'স্টক আপডেট হয়েছে');
        redirect("/products/{$p['id']}/edit");
    }

    public function search(Request $req): Response
    {
        $q = trim($req->str('q'));
        $rows = DB::all(
            'SELECT id, name, sku, sale_price, stock' . (Auth::can('cost.view') ? ', cost_price' : '') . ' FROM products WHERE business_id = ? AND is_active = 1 AND (name ' . DB::like() . ' ? OR sku ' . DB::like() . ' ? OR barcode = ?) ORDER BY name LIMIT 20',
            [bid(), "%$q%", "%$q%", $q]
        );
        return Response::json(['ok' => true, 'products' => $rows]);
    }

    private function find(int $id): array
    {
        return DB::one('SELECT * FROM products WHERE id = ? AND business_id = ?', [$id, bid()]) ?? throw new HttpError(404);
    }

    private function input(Request $req): array
    {
        $name = $req->str('name');
        if ($name === '') {
            throw new \InvalidArgumentException('পণ্যের নাম দিন');
        }
        $sku = $req->str('sku') ?: null;
        if ($sku !== null) {
            $dupe = DB::value('SELECT id FROM products WHERE business_id = ? AND sku = ? AND id != ?', [bid(), $sku, (int) ($req->params['id'] ?? 0)]);
            if ($dupe) {
                throw new \InvalidArgumentException('এই SKU আরেকটা পণ্যে আছে');
            }
        }
        return [
            'name' => mb_substr($name, 0, 200),
            'sku' => $sku,
            'barcode' => $req->str('barcode') ?: null,
            'sale_price' => $req->num('sale_price'),
            'cost_price' => $req->num('cost_price'),
            'low_stock_alert' => $req->int('low_stock_alert', 5),
            'weight_kg' => max(0.1, $req->num('weight_kg', 0.5)),
            'is_active' => $req->str('is_active', '1') === '1' ? 1 : 0,
        ];
    }
}
