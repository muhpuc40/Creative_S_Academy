<?php

namespace App\Models;

use App\Models\Concerns\HasMonthlyNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate of completion. Made by App\Services\Certificate\CertificateService; one per
 * student per course, and it is never taken away.
 *
 * Rejected (rejected_at set, with reject_reason and rejected_by): its public page and PDF stop
 * working; an admin can restore it.
 *
 * `data` (what the certificate prints):
 *   name          the student's name when it was issued
 *   course        the course title
 *   batch         the batch code, e.g. "FSW-1"
 *   completed_on  Y-m-d, the day the course reached 100%
 */
class Certificate extends Model
{
    use HasMonthlyNumber;   // createNumbered(): CSA-2612-0001, CSA-2612-0002, ... (NUMBER_PREFIX)

    public const NUMBER_COLUMN = 'certificate_no';
    public const NUMBER_PREFIX = 'CSA';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'sms_sent_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_list_id')->withTrashed();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'batch_list_id')->withTrashed();
    }

    /** The admin who rejected it. */
    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'rejected_by');
    }

    public function isRejected(): bool
    {
        return $this->rejected_at !== null;
    }

    /** Not rejected: the ones that open on the website. */
    public function scopeValid(Builder $query): void
    {
        $query->whereNull('rejected_at');
    }


    public function url(): string
    {
        return config('sites.website') . '/certificate/' . $this->token;
    }

    /** The PDF, made by this API. */
    public function downloadUrl(): string
    {
        return route('api.certificates.download', $this->token);
    }
}
