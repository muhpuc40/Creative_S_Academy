<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One course a student has access to. One row per order_item - see the migration's comment. */
class Enrollment extends Model
{
    protected $table = 'enrolled_user_list';
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'enrolled_at' => 'datetime',
            'access_expires_at' => 'datetime',
            'progress_percent' => 'decimal:2',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_list_id')->withTrashed();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_list_id')->withTrashed();
    }

    /** @return HasMany<EnrollmentProgress, $this> */
    public function progress(): HasMany
    {
        return $this->hasMany(EnrollmentProgress::class);
    }

    /** @return HasMany<ClassAttendance, $this> */
    public function attendance(): HasMany
    {
        return $this->hasMany(ClassAttendance::class);
    }

    /** @return HasMany<EnrollmentResult, $this> */
    public function results(): HasMany
    {
        return $this->hasMany(EnrollmentResult::class);
    }

    /** @return HasOne<Certificate, $this> issued once the course is completed and fully paid */
    public function certificate(): HasOne
    {
        return $this->hasOne(Certificate::class);
    }

    /** Renewal order items that extend this enrollment. */
    public function renewals(): HasMany
    {
        return $this->hasMany(OrderItem::class, 'renews_enrollment_id');
    }

    /** @return HasMany<EnrollmentAccessExtension, $this> manual extensions by an admin, newest first */
    public function accessExtensions(): HasMany
    {
        return $this->hasMany(EnrollmentAccessExtension::class)->latest('id');
    }

    /** Can the student still open videos, recordings and resources? null expiry = no time limit. */
    public function hasContentAccess(): bool
    {
        return $this->access_expires_at === null || $this->access_expires_at->isFuture();
    }
}
