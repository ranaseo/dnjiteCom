<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;

/** প্রকাশ্য আইনি পাতা — Meta অ্যাপ রিভিউ/Live মোডের জন্য প্রাইভেসি পলিসি আর ডেটা মোছার নির্দেশনা */
final class LegalController
{
    public function privacy(Request $req): string
    {
        return view('legal/privacy', ['title' => 'Privacy Policy · DNJ IT eCom'], 'layouts/legal');
    }

    public function dataDeletion(Request $req): string
    {
        return view('legal/data-deletion', ['title' => 'Data Deletion · DNJ IT eCom'], 'layouts/legal');
    }

    public function terms(Request $req): string
    {
        return view('legal/terms', ['title' => 'Terms of Service · DNJ IT eCom'], 'layouts/legal');
    }
}
