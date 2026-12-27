<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\DB;
use App\Core\Request;
use App\Core\Response;
use App\Services\ShipmentService;

/**
 * Vercel Cron (বা যেকোনো বাইরের cron সার্ভিস) এই URL ডাকে।
 * Vercel নিজে থেকে `Authorization: Bearer <CRON_SECRET>` হেডার পাঠায়, যদি CRON_SECRET সেট থাকে।
 */
final class CronController
{
    public function courierSync(Request $req): Response
    {
        $secret = (string) env('CRON_SECRET', '');
        if ($secret === '' || !hash_equals('Bearer ' . $secret, (string) $req->header('authorization'))) {
            return Response::json(['ok' => false, 'error' => 'unauthorized'], 401);
        }
        $started = microtime(true);
        $r = ShipmentService::sync(null, 300, 25);
        $r['calls'] = \App\Services\AutoCall::run(20.0, 40);
        $r['fbads'] = \App\Services\FacebookAds::runDue();
        $r['outbox'] = \App\Services\Outbox::drain(15.0, 100);
        // পুরোনো সেশন ও লগইন চেষ্টা পরিষ্কার
        DB::run('DELETE FROM sessions WHERE last_activity < ?', [time() - 1209600]);
        DB::run('DELETE FROM login_attempts WHERE created_at < ?', [date('Y-m-d H:i:s', time() - 86400)]);
        DB::run('DELETE FROM cache WHERE expires_at < ?', [time()]);
        return Response::json(['ok' => true, 'seconds' => round(microtime(true) - $started, 2)] + $r);
    }
}
