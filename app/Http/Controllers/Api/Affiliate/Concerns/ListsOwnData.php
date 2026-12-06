<?php

namespace App\Http\Controllers\Api\Affiliate\Concerns;

use Illuminate\Support\Carbon;

/** Shared by the affiliate panel lists (Referrals, Earnings): period filter and student names. */
trait ListsOwnData
{
    private const PERIODS = ['today', '7d', '30d', 'all'];
    private const PER_PAGE = 20;

    /** null = all time. Days count in Dhaka time (the app timezone). */
    private function since(string $period): ?Carbon
    {
        return match ($period) {
            'today' => now()->startOfDay(),
            '7d' => now()->subDays(6)->startOfDay(),
            '30d' => now()->subDays(29)->startOfDay(),
            default => null,
        };
    }

    /** "Rahim Hossain" -> "Rahim H.", "Rahim" -> "Rahim", deleted account -> "Deleted account" */
    private function shortName(?string $name): string
    {
        $parts = preg_split('/\s+/', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY);
        if (!$parts) {
            return 'Deleted account';
        }

        return count($parts) > 1 ? $parts[0] . ' ' . mb_strtoupper(mb_substr(end($parts), 0, 1)) . '.' : $parts[0];
    }
}
