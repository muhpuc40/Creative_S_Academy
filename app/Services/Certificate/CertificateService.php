<?php

namespace App\Services\Certificate;

use App\Enums\InstallmentStatus;
use App\Enums\OrderItemStatus;
use App\Jobs\SendCertificate;
use App\Models\Admin;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\OrderItemInstallment;
use App\Services\Notification\StudentNotifier;
use App\Support\DocumentImages;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

/**
 * Issues certificates of completion. No admin approval: a student gets one as soon as BOTH
 *   - the course is completed (enrollment.completed_at, set at the first 100% progress and kept), and
 *   - every due of that course is paid,
 * whichever happens last. So it is called from two places: ProgressService (the course was just
 * completed) and EnrollmentService (the last due was just paid). One per student per course.
 *
 * A new certificate is sent to the student at once: a bell message, plus an email (PDF attached)
 * and an SMS (link), queued to run after the transaction that made it is saved.
 */
class CertificateService
{
    public const CHANNELS = ['email', 'sms'];

    public function __construct(private StudentNotifier $notifier)
    {
    }

    /** Completed and fully paid, in a course that wasn't cancelled or refunded. */
    public function isEligible(Enrollment $enrollment): bool
    {
        $item = $enrollment->orderItem()->with('installments')->first();

        return $enrollment->completed_at !== null
            && $item?->status === OrderItemStatus::Active
            && $item->installments->isNotEmpty()
            && $item->installments->every(fn(OrderItemInstallment $i) => $i->status === InstallmentStatus::Paid);
    }

    /**
     * The enrollment's certificate: the one it already has, a new one if it is now eligible,
     * or null if it isn't yet. Safe to call any number of times.
     */
    public function issueFor(Enrollment $enrollment): ?Certificate
    {
        return DB::transaction(function () use ($enrollment) {
            // the row lock makes two calls at the same moment wait for each other (no duplicate)
            $enrollment = Enrollment::whereKey($enrollment->id)->lockForUpdate()->first();
            if (!$enrollment) {
                return null;
            }

            $existing = Certificate::where('student_id', $enrollment->student_id)
                ->where('course_list_id', $enrollment->course_list_id)
                ->first();
            if ($existing || !$this->isEligible($enrollment)) {
                return $existing;
            }

            $certificate = Certificate::createNumbered([
                'token' => $this->newToken(),
                'student_id' => $enrollment->student_id,
                'enrollment_id' => $enrollment->id,
                'course_list_id' => $enrollment->course_list_id,
                'batch_list_id' => $enrollment->batch_list_id,
                'data' => $this->snapshot($enrollment),
                'issued_at' => now(),
            ]);

            $this->notifier->certificateIssued($certificate, $enrollment->course?->slug);
            $this->send($certificate);

            return $certificate;
        });
    }

    /**
     * Why this enrollment has no certificate yet, for the admin, or null once it qualifies.
     * "Completed" is kept once reached, so the order below is the order a student meets them in.
     */
    public function waitingFor(Enrollment $enrollment): ?string
    {
        $item = $enrollment->orderItem()->with('installments')->first();
        if ($item?->status !== OrderItemStatus::Active) {
            return 'The course was cancelled or refunded.';
        }
        if ($enrollment->completed_at === null) {
            $percent = rtrim(rtrim(number_format((float) $enrollment->progress_percent, 1), '0'), '.');

            return "Issued once the course is completed (progress {$percent}%).";
        }

        $due = (float) $item->installments->where('status', '!=', InstallmentStatus::Paid)->sum('amount');

        return $due > 0 ? 'Completed. Issued once the remaining Tk ' . number_format($due, fmod($due, 1.0) == 0.0 ? 0 : 2) . ' is paid.' : null;
    }

    /**
     * Fixes the name printed on the certificate (a typo, or the student's legal name). The number,
     * link and everything else stay the same. Nothing is sent: the admin resends it if needed.
     */
    public function rename(Certificate $certificate, string $name): void
    {
        $certificate->update(['data' => ['name' => trim($name)] + $certificate->data]);
    }

    /**
     * Rejects a certificate: its public page and PDF stop working (the API answers 404) and it is
     * no longer sent. Nothing is sent to the student. It stays the student's one certificate for
     * this course, so a new one isn't issued; restore() brings it back.
     */
    public function reject(Certificate $certificate, Admin $admin, string $reason): void
    {
        $certificate->update([
            'reject_reason' => trim($reason),
            'rejected_at' => now(),
            'rejected_by' => $admin->id,
        ]);
    }

    /** Undoes reject(): the same certificate (number, link) works again. */
    public function restore(Certificate $certificate): void
    {
        $certificate->update(['reject_reason' => null, 'rejected_at' => null, 'rejected_by' => null]);
    }

    /**
     * Email (with the PDF) and/or SMS (with the link) to the student. Queued; runs after the
     * current transaction commits. @param list<string> $channels some of CHANNELS
     */
    public function send(Certificate $certificate, array $channels = self::CHANNELS): void
    {
        foreach (array_intersect(self::CHANNELS, $channels) as $channel) {
            SendCertificate::dispatch($certificate->id, $channel)->afterCommit();
        }
    }

    /**
     * The certificate as HTML for the website's public page: its styles + the sheet itself, the same
     * template as the PDF. The website sets the font (its own Poppins), so no font files are sent.
     */
    public function html(Certificate $certificate): string
    {
        return view('certificates._styles')->render() . view('certificates._document', $this->viewData($certificate))->render();
    }

    /** Everything resources/views/certificates/* needs. $forPdf: for the PDF engine (see DocumentImages::logo()). */
    public function viewData(Certificate $certificate, bool $forPdf = false): array
    {
        $d = $certificate->data;

        return [
            'certificate' => $certificate,
            'd' => $d,
            'issuer' => config('certificate.issuer'),
            'completedOn' => Carbon::parse($d['completed_on'])->format('j F Y'),
            'issuedOn' => $certificate->issued_at->copy()->timezone(config('app.timezone'))->format('j F Y'),
            // long names and titles get a smaller size so they stay on one line
            'nameSize' => match (true) { mb_strlen($d['name']) > 40 => 22, mb_strlen($d['name']) > 28 => 27, default => 32},
            'courseSize' => match (true) { mb_strlen($d['course']) > 60 => 13, mb_strlen($d['course']) > 40 => 16, default => 19},
            'logo' => DocumentImages::logo(config('certificate.logo'), $forPdf),
            'watermark' => DocumentImages::image(config('certificate.watermark')),
            'seal' => DocumentImages::image(config('certificate.seal')),
            'qr' => 'data:image/svg+xml;base64,' . base64_encode(
                (string) QrCode::format('svg')->size(220)->margin(0)->errorCorrection('M')->color(26, 21, 48)->generate($certificate->url())
            ),
            'fonts' => $forPdf ? public_path('fonts/poppins') : asset('fonts/poppins'),
        ];
    }

    /** The certificate as a PDF file (bytes): one landscape A4 page. */
    public function pdf(Certificate $certificate): string
    {
        File::ensureDirectoryExists(storage_path('fonts'));   // where dompdf keeps the Poppins font data

        return Pdf::loadView('certificates.pdf', $this->viewData($certificate, forPdf: true))
            ->setPaper('a4', 'landscape')
            ->output();
    }

    /** What the certificate prints, copied once (see Certificate's `data`). */
    private function snapshot(Enrollment $enrollment): array
    {
        $enrollment->loadMissing(['student', 'course', 'batch']);

        return [
            'name' => $enrollment->student->name,
            'course' => $enrollment->course->title,
            'batch' => $enrollment->batch->code,
            'completed_on' => $enrollment->completed_at->toDateString(),
        ];
    }

    private function newToken(): string
    {
        do {
            $token = Str::lower(Str::random(20));
        } while (Certificate::where('token', $token)->exists());

        return $token;
    }
}
