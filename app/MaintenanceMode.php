<?php

namespace App;

use Illuminate\Support\Facades\DB;

class MaintenanceMode
{
    public static function enabled(): bool
    {
        return (bool) DB::table('maintenance_mode')->where('id', 1)->value('enabled');
    }

    public static function set(bool $enabled): void
    {
        DB::table('maintenance_mode')->where('id', 1)->update(['enabled' => $enabled]);
    }

    public static function unavailable()
    {
        return response()->json([
            'code' => 'MAINTENANCE',
            'message' => 'Plutus is undergoing maintenance. Please try again later.',
        ], 503, ['Retry-After' => '30', 'Cache-Control' => 'no-store']);
    }
}
