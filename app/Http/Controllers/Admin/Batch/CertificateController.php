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
 * Certificates of completion: list, one certificate, resend, correct the name, reject / restore.
 * They are issued on their own (see CertificateService); there is nothing to approve here.
 * A rejected certificate stops working on the website (page and PDF) until it is restored.
 */
class CertificateController extends Controller
{
    public function __construct(private CertificateService $certificates) {}

    /** GET certificates   ?q= (number, name, email, phone)  &course=  &status= valid | rejected */
    public function index(Request $request): View
    {
        $courseId = $request->integer('course') ?: null;
        $status = in_array($request->input('status'), ['valid', 'rejected'], true) ? $request->input('status') : null;

        $certificates = Certificate::query()
            ->with(['student:id,name,email', 'course:id,title'])
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = '%'.trim((string) $request->input('q')).'%';
                $q->where(fn ($w) => $w->where('certificate_no', 'like', $term)
                    ->orWhere('data->name', 'like', $term)
                    ->orWhereHas('student', fn ($s) => $s->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term)));
            })
            ->when($courseId, fn ($q) => $q->where('course_list_id', $courseId))
            ->when($status === 'valid', fn ($q) => $q->valid())
            ->when($status === 'rejected', fn ($q) => $q->whereNotNull('rejected_at'))
            ->latest('issued_at')->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.certificates.index', [
            'certificates' => $certificates,
            'courses' => Course::withTrashed()->whereIn('id', Certificate::select('course_list_id'))->orderBy('title')->get(['id', 'title']),
            'courseId' => $courseId,
            'status' => $status,
        ]);
    }

    /** GET certificates/{certificate_no} */
    public function show(Certificate $certificate): View
    {
        $certificate->load(['student', 'course:id,title', 'batch:id,name,code', 'enrollment:id,completed_at', 'rejectedBy:id,name']);

        return view('admin.certificates.show', ['certificate' => $certificate] + $this->certificates->viewData($certificate));
    }

    /** POST certificates/{certificate}/resend - channel: email | sms | both */
    public function resend(Request $request, Certificate $certificate): RedirectResponse
    {
        $channel = $request->validate(['channel' => ['required', 'in:email,sms,both']])['channel'];
        if ($certificate->isRejected()) {
            return back()->withErrors(['channel' => 'This certificate is rejected. Restore it first to send it.']);
        }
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

    /** POST certificates/{certificate}/reject   { reason } */
    public function reject(Request $request, Certificate $certificate): RedirectResponse
    {
        if ($certificate->isRejected()) {
            return back()->withErrors(['reason' => 'This certificate is already rejected.']);
        }
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], [], ['reason' => 'reason'])['reason'];
        $this->certificates->reject($certificate, $request->user(), $reason);

        return back()->with('success', "Certificate {$certificate->certificate_no} is rejected. Its page and PDF no longer open.");
    }

    /** DELETE certificates/{certificate}/reject   (restore) */
    public function restore(Certificate $certificate): RedirectResponse
    {
        $this->certificates->restore($certificate);

        return back()->with('success', "Certificate {$certificate->certificate_no} is restored. Its page and PDF open again.");
    }
}
