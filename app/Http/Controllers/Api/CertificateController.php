<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\Certificate\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * A certificate for the website's public page (/certificate/{token}) and its PDF. No login: the
 * random token from the certificate's link is the key. Made to be shared; the QR code on the
 * certificate opens that page, which is how anyone checks that it is genuine. A rejected
 * certificate gives 404 (page and PDF).
 */
class CertificateController extends Controller
{
    public function __construct(private CertificateService $certificates) {}

    /** GET /api/v1/certificates/{token} */
    public function show(string $token): JsonResponse
    {
        $certificate = $this->find($token);
        $d = $certificate->data;

        return response()->json(['data' => [
            'certificate_no' => $certificate->certificate_no,
            'name' => $d['name'],
            'course' => $d['course'],
            'batch' => $d['batch'],
            'completed_on' => $d['completed_on'],
            'issued_on' => $certificate->issued_at->copy()->timezone(config('app.timezone'))->toDateString(),
            'issuer' => config('certificate.issuer'),
            'url' => $certificate->url(),
            'download_url' => $certificate->downloadUrl(),
            'html' => $this->certificates->html($certificate),   // the certificate itself (styles + sheet)
        ]])->header('X-Robots-Tag', 'noindex');
    }

    /** GET /api/v1/certificates/{token}/download */
    public function download(string $token): Response
    {
        $certificate = $this->find($token);

        return response($this->certificates->pdf($certificate), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="Certificate-'.$certificate->certificate_no.'.pdf"',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    /** A rejected certificate is as good as unknown here: 404. */
    private function find(string $token): Certificate
    {
        return Certificate::valid()->where('token', $token)->firstOrFail();
    }
}
