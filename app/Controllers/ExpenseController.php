<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\DB;
use App\Core\Request;
use App\Services\Activity;
use App\Services\ProfitService;

final class ExpenseController
{
    public function index(Request $req): string
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $req->str('month')) ? $req->str('month') : date('Y-m');
        $from = "$month-01";
        $to = date('Y-m-t', strtotime($from));
        $rows = DB::all('SELECT e.*, u.name AS user_name FROM expenses e LEFT JOIN users u ON u.id = e.created_by WHERE e.business_id = ? AND e.spent_on BETWEEN ? AND ? ORDER BY e.spent_on DESC, e.id DESC', [bid(), $from, $to]);
        $byCat = [];
        foreach ($rows as $r) {
            $byCat[$r['category']] = ($byCat[$r['category']] ?? 0) + (float) $r['amount'];
        }
        arsort($byCat);
        return view('expenses/index', ['title' => 'খরচ', 'rows' => $rows, 'month' => $month, 'byCat' => $byCat, 'cats' => ProfitService::EXPENSE_CATEGORIES]);
    }

    public function store(Request $req): never
    {
        $cat = $req->str('category');
        $amount = $req->num('amount');
        $date = $req->str('spent_on');
        if (!isset(ProfitService::EXPENSE_CATEGORIES[$cat])) {
            throw new \InvalidArgumentException('খরচের ধরন বাছাই করুন');
        }
        if ($amount <= 0) {
            throw new \InvalidArgumentException('টাকার পরিমাণ দিন');
        }
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            $date = today();
        }
        $id = DB::insert('expenses', ['business_id' => bid(), 'category' => $cat, 'amount' => $amount, 'spent_on' => $date, 'note' => mb_substr($req->str('note'), 0, 255) ?: null, 'created_by' => Auth::id(), 'created_at' => now()]);
        Activity::log('expense.created', 'expense', $id, ['amount' => $amount, 'category' => $cat]);
        flash('success', 'খরচ যোগ হয়েছে');
        redirect('/expenses', ['month' => substr($date, 0, 7)]);
    }

    public function destroy(Request $req, string $id): never
    {
        $e = DB::one('SELECT * FROM expenses WHERE id = ? AND business_id = ?', [(int) $id, bid()]);
        if ($e) {
            DB::delete('expenses', ['id' => $e['id']]);
            Activity::log('expense.deleted', 'expense', (int) $e['id'], ['amount' => $e['amount'], 'category' => $e['category']]);
            flash('success', 'খরচ মুছে ফেলা হয়েছে');
        }
        back();
    }
}
