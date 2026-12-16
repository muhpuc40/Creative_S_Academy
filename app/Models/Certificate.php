<?php

namespace App\Models;

use App\Models\Concerns\HasMonthlyNumber;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A certificate of completion. Made by App\Services\Certificate\CertificateService; one per
 * student per course, and it is never taken away.
 *
 * `data` (what the certificate prints):
 *   name          the student's name when it was issued
 *   course        the course title
 *   batch         the batch code, e.g. "FSW-1"
 *   completed_on  Y-m-d, the day the course reached 100%
 */
class Certificate extends Model
{
    use HasMonthlyNumber;   // createNumbered(): CRT-2612-0001, CRT-2612-0002, ...

    public const NUMBER_COLUMN = 'certificate_no';
    public const NUMBER_PREFIX = 'CRT';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'issued_at' => 'datetime',
            'emailed_at' => 'datetime',
            'sms_sent_at' => 'datetime',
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

    /** The public page, on the website: https://creative-s-academy.com/certificate/{token} (its QR code opens it). */
    public function url(): string
    {
        return config('sites.website').'/certificate/'.$this->token;
    }

    /** The PDF, made by this API. */
    public function downloadUrl(): string
    {
        return route('api.certificates.download', $this->token);
    }
}
