<?php

namespace App\Http\Controllers\Admin\Batch;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Course;
use App\Services\Certificate\CertificateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Certificates of completion: list, one certificate, resend, correct the name. They are issued
 * on their own (see CertificateService); there is nothing to approve here.
 */
class CertificateController extends Controller
{
    public function __construct(private CertificateService $certificates) {}

    /** GET certificates   ?q= (number, name, email, phone)  &course= */
    public function index(Request $request): View
    {
        $courseId = $request->integer('course') ?: null;

        $certificates = Certificate::query()
            ->with(['student:id,name,email', 'course:id,title'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->input('q')).'%';
                $q->where(fn ($w) => $w->where('certificate_no', 'like', $term)
                    ->orWhere('data->name', 'like', $term)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->when($courseId, fn ($q) => $q->where('course_list_id', $courseId))
            ->latest('issued_at')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.certificates.index', [
            'certificates' => $certificates,
            'courses' => Course::withTrashed()->whereIn('id', Certificate::select('course_list_id'))->orderBy('title')->get(['id', 'title']),
            'courseId' => $courseId,
        ]);
    }

    /** GET certificates/{certificate_no} */
    public function show(Certificate $certificate): View
    {
        $certificate->load(['student', 'course:id,title', 'batch:id,name,code', 'enrollment:id,completed_at']);

        return view('admin.certificates.show', ['certificate' => $certificate] + $this->certificates->viewData($certificate));
    }

    /** POST certificates/{certificate}/resend - channel: email | sms | both */
    public function resend(Request $request, Certificate $certificate): RedirectResponse
    {
        $channel = $request->validate(['channel' => ['required', 'in:email,sms,both']])['channel'];
        $this->certificates->send($certificate, $channel === 'both' ? CertificateService::CHANNELS : [$channel]);

        $by = ['email' => 'email', 'sms' => 'SMS', 'both' => 'email and SMS'][$channel];

        return back()->with('success', "Certificate {$certificate->certificate_no} is being sent again by {$by}.");
    }

    /** PATCH certificates/{certificate}/name   { name } */
    public function rename(Request $request, Certificate $certificate): RedirectResponse
    {
        $name = $request->validate(['name' => ['required', 'string', 'min:2', 'max:80']], [], ['name' => 'name'])['name'];
        $this->certificates->rename($certificate, $name);

        return back()->with('success', 'The name on the certificate is now "'.trim($name).'". Resend it if the student needs the new copy.');
    }
}
