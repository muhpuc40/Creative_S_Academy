<?php

namespace App\Models;

use App\Enums\TicketStatus;
use App\Models\Concerns\HasMonthlyNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * A support ticket of a student, affiliate or instructor (user_type + user_id, like user_devices).
 * Made and changed only through App\Services\Support\SupportService.
 */
class SupportTicket extends Model
{
    use HasMonthlyNumber;   // createNumbered(): TKT-2612-0001, TKT-2612-0002, ...

    public const NUMBER_COLUMN = 'ticket_no';
    public const NUMBER_PREFIX = 'TKT';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'status' => TicketStatus::class,
            'last_reply_at' => 'datetime',
            'user_read_at' => 'datetime',
            'admin_read_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /** The student, affiliate or instructor who opened it. */
    public function user(): MorphTo
    {
        return $this->morphTo('user', 'user_type', 'user_id');
    }

    /** The thread, oldest first. */
    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class)->orderBy('id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'closed_by');
    }

    /** One user's own tickets. */
    public function scopeOwnedBy(Builder $query, Student|Affiliate|Instructor $user): void
    {
        $query->where('user_type', $user->userType())->where('user_id', $user->getKey());
    }

    public function isClosed(): bool
    {
        return $this->status === TicketStatus::Closed;
    }

    /** An admin replied after the user last opened it. */
    public function unreadByUser(): bool
    {
        return $this->last_reply_by === 'admin' && ($this->user_read_at === null || $this->user_read_at->lt($this->last_reply_at));
    }

    /** The user wrote after an admin last opened it. */
    public function unreadByAdmin(): bool
    {
        return $this->last_reply_by === 'user' && ($this->admin_read_at === null || $this->admin_read_at->lt($this->last_reply_at));
    }
}
