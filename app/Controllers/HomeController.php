<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Middleware;
use App\Core\Request;
use App\Services\OrderParser;
use App\Services\Plans;

/** app.dnjit.com-এর প্রথম পাতা: লগইন করা থাকলে ড্যাশবোর্ড, নইলে পরিচিতি পাতা */
final class HomeController
{
    /** হিরোর নমুনা মেসেজ — লেবেলের তথ্য আসল OrderParser থেকেই আসে (ফোন নম্বরগুলো বানানো) */
    public const SAMPLES = [
        "নাম: সুমাইয়া আক্তার\n০১৭০০০০০০০০\nঠিকানা: বাসা ১২, রোড ৫, মিরপুর ১০, ঢাকা\nলাল থ্রি-পিস ১ পিস\nমোট: ১২৫০ টাকা",
        "Name: Rakib Hasan\n01800000000\nAddress: House 7, Road 3, Agrabad, Chattogram\nPanjabi 2 pcs\nTotal: 2100 tk",
        "আমার নাম নুসরাত জাহান\nসাতমাথা, বগুড়া সদর, বগুড়া\n01900000000\nজামদানি শাড়ি ১ পিস\nমোট ৩৪৫০ টাকা",
    ];

    public function index(Request $req): string
    {
        if (Auth::user()) {
            Middleware::handle('auth', $req);
            return (new DashboardController())->index($req);
        }
        $samples = array_map(fn(string $m) => ['text' => $m, 'order' => OrderParser::parse($m)], self::SAMPLES);
        return view('home/index', ['samples' => $samples, 'canRegister' => AuthController::registrationOpen(),
            'plans' => Plans::billingOn() ? Plans::onSale() : [], 'trial' => Plans::trialDays()], null);
    }
}
