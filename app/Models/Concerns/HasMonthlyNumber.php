<?php

namespace App\Models\Concerns;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * A number that restarts every month: PREFIX-YYMM-0001, PREFIX-YYMM-0002, ...
 * (orders: CSA-2612-0001, invoices: INV-2612-0001).
 *
 * The model sets two constants: NUMBER_COLUMN (a unique column) and NUMBER_PREFIX.
 */
trait HasMonthlyNumber
{
    /**
     * Creates the row with the next free number. Two requests at the same moment can pick the same
     * number; the second insert then hits the unique index and is retried with a later number
     * (inside a savepoint, so the caller's transaction carries on).
     */
    public static function createNumbered(array $attributes): static
    {
        for ($attempt = 0; ; $attempt++) {
            try {
                return DB::transaction(fn () => static::create([static::NUMBER_COLUMN => static::nextNumber($attempt)] + $attributes));
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt >= 4) {
                    throw $e;
                }
            }
        }
    }

    /** The next free number of this month. $skip: numbers to jump past, for a retry. */
    public static function nextNumber(int $skip = 0): string
    {
        $prefix = static::NUMBER_PREFIX.'-'.now()->format('ym').'-';
        $seq = static::where(static::NUMBER_COLUMN, 'like', $prefix.'%')->count() + 1 + $skip;

        do {
            $no = $prefix.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
            $seq++;
        } while (static::where(static::NUMBER_COLUMN, $no)->exists());

        return $no;
    }
}
