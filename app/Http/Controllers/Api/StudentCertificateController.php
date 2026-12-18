<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Services\Certificate\CertificateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The signed-in student's certificates (the website's /dashboard/certificates page). */
class StudentCertificateController extends Controller
{
    public function __construct(private CertificateService $certificates) {}

    /**
     * GET /api/v1/student/certificates   their valid certificates (rejected ones left out), newest
     * first. `html` is the certificate itself, for the card's preview (the same as its public page).
     */
    public function index(Request $request): JsonResponse
    {
        $list = Certificate::valid()
            ->where('student_id', $request->user()->id)
            ->latest('issued_at')->latest('id')
            ->get();

        return response()->json(['data' => $list->map(fn (Certificate $c) => [
            'certificate_no' => $c->certificate_no,
            'course' => $c->data['course'],
            'batch' => $c->data['batch'],
            'completed_on' => $c->data['completed_on'],
            'issued_on' => $c->issued_at->copy()->timezone(config('app.timezone'))->toDateString(),
            'url' => $c->url(),
            'html' => $this->certificates->html($c),
        ])->values()]);
    }
}
