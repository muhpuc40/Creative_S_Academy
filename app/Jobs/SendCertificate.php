<?php

namespace App\Jobs;

use App\Enums\MessageChannel;
use App\Models\Certificate;
use App\Services\Certificate\CertificateService;
use App\Services\Messaging\MessageService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one certificate to its student by one channel:
 *   email  the certificate PDF attached + the link
 *   sms    a short text with the link
 * One job per channel, so a failed SMS never sends the email twice (and the other way round).
 * Goes to the student's current email / phone.
 */
class SendCertificate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 120;

    public function __construct(public int $certificateId, public string $channel) {}

    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(CertificateService $certificates, MessageService $messages): void
    {
        $certificate = Certificate::with('student')->find($this->certificateId);
        $student = $certificate?->student;
        if (!$student || $certificate->isRejected()) {   // rejected before the job ran: send nothing
            return;
        }

        $data = [
            'issuer' => config('certificate.issuer'),
            'name' => $student->name,
            'course' => $certificate->data['course'],
            'certificateNo' => $certificate->certificate_no,
            'url' => $certificate->url(),
        ];

        if ($this->channel === 'email' && filled($student->email)) {
            $pdf = $certificates->pdf($certificate);
            $body = view('messages.certificate.email', $data)->render();
            Mail::html($body, fn ($message) => $message
                ->to($student->email)
                ->subject("Your certificate for {$data['course']} - {$data['issuer']}")
                ->attachData($pdf, 'Certificate-'.$certificate->certificate_no.'.pdf', ['mime' => 'application/pdf']));
            $certificate->update(['emailed_at' => now()]);
        } elseif ($this->channel === 'sms' && filled($student->phone)) {
            $messages->send(MessageChannel::Sms, $student->phone, 'certificate', $data);
            $certificate->update(['sms_sent_at' => now()]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::channel('app_file')->error('Certificate not sent', [
            'certificate_id' => $this->certificateId,
            'channel' => $this->channel,
            'error' => $exception->getMessage(),
        ]);
    }
}
