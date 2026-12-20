<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The admin shared part (or all) of a batch's Instructor fund among its instructors. Any time, any number of
 * times; never more than the fund's ready money not shared yet. Each instructor's part is an InstructorEarning.
 */
class InstructorSettlement extends Model
{
    protected $table = 'instructor_settlements';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'total_amount' => 'decimal:2',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_list_id');
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(InstructorEarning::class, 'instructor_settlement_id');
    }

    public function settledBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'settled_by');
    }
}
