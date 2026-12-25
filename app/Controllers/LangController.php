<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Services\Lang;

/** উপরের "বাংলা | English" সুইচ */
final class LangController
{
    public function set(Request $req): never
    {
        Lang::remember($req->str('lang'));
        back();
    }
}
