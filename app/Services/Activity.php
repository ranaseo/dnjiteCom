<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

final class Activity
{
    public static function log(string $action, ?string $subjectType = null, ?int $subjectId = null, array $details = [], ?int $businessId = null): void
    {
        $b = $businessId ?? (Auth::business()['id'] ?? null);
        DB::insert('activity_logs', [
            'business_id' => $b,
            'user_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
            'ip' => client_ip() ?: null,
            'created_at' => now(),
        ]);
    }
}
