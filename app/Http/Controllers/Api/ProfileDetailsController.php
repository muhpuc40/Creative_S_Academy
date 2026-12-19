<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Services\People\ProfileDetailsService;
use App\Support\PrivateFile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Affiliate / instructor panel: Settings > Complete profile. Their own details only.
 *   GET  details           the saved details, whether the profile is complete, and the form's options
 *   POST details           save (multipart: everything + id_document, required the first time)
 *   GET  details/document  their own ID scan
 */
class ProfileDetailsController extends Controller
{
    public function __construct(private ProfileDetailsService $details) {}

    public function show(Request $request, string $type): JsonResponse
    {
        return response()->json($this->details->toArray($this->user($request)));
    }

    public function update(Request $request, string $type): JsonResponse
    {
        $user = $this->user($request);
        $data = $request->validate(
            $this->details->rules($user, $request->string('payout_method')->toString() ?: null),
            $this->details->messages(),
        );

        $this->details->save($user, $data, $request->file('id_document'));

        return response()->json([
            'message' => $user->isProfileComplete() ? 'Your profile is complete.' : 'Profile saved.',
            ...$this->details->toArray($user->refresh()->load('profile')),
        ]);
    }

    public function document(Request $request, string $type): BinaryFileResponse
    {
        return PrivateFile::response($this->user($request)->profile?->id_documents, 'id-document');
    }

    private function user(Request $request): Affiliate|Instructor
    {
        return $request->user();
    }
}
