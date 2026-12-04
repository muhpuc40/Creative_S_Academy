<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BatchAssignment;
use App\Models\BatchExam;
use App\Models\FileType;
use App\Models\Student;
use App\Services\Enrollment\SubmissionService;
use App\Support\FinishedUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Muhpuc40\Chunkit\Contracts\ChunkStorage;
use Muhpuc40\Chunkit\Http\Controllers\ChunkController;
use Muhpuc40\Chunkit\Http\Requests\CompleteUploadRequest;
use Muhpuc40\Chunkit\Http\Requests\InitiateUploadRequest;
use Muhpuc40\Chunkit\Http\Requests\UploadChunkRequest;
use Muhpuc40\Chunkit\Models\ChunkedUpload;

/**
 * A student's file for an assignment or an exam, uploaded in pieces with chunkit (resumable, any size
 * System > File types allows). The same chunkit protocol and controller as the admin panel's /chunkit
 * routes, behind the student's token instead of the admin session:
 *
 *   POST uploads                     { original_name, total_bytes, mime_type?, assignment_id | exam_id }
 *   POST uploads/{uploadId}/chunk    multipart: index, chunk  + header Upload-Offset
 *   GET  uploads/{uploadId}/status
 *   POST uploads/{uploadId}/complete (the pieces are joined by the queue worker; poll status)
 *
 * Then POST assignments/{id}/submission or exams/{id}/answer with { upload_id }.
 *
 * Starting an upload is refused unless the student may hand in that assignment / exam now and the
 * file's name and size pass System > File types, so nobody uploads 500 MB to be told "no" at the end.
 * Every upload belongs to the student who started it (chunked_uploads.owner_*): nobody else can
 * continue it, see it or hand it in.
 */
class StudentUploadController extends Controller
{
    /** Unfinished uploads a student may have at once; starting another drops the oldest. */
    public const MAX_UNFINISHED = 3;

    public function __construct(
        private ChunkController $chunkit,
        private SubmissionService $submissions,
    ) {}

    /** POST /api/v1/student/uploads  -  201 { upload_id, chunk_size, total_chunks } */
    public function initiate(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'original_name' => ['required', 'string', 'max:255'],
            'total_bytes' => ['required', 'integer', 'min:1'],
            'assignment_id' => ['required_without:exam_id', 'nullable', 'integer'],
            'exam_id' => ['required_without:assignment_id', 'nullable', 'integer'],
        ], [
            'assignment_id.required_without' => 'Say which assignment or exam the file is for.',
            'exam_id.required_without' => 'Say which assignment or exam the file is for.',
        ]);

        /** @var Student $student */
        $student = $request->user();
        $work = isset($data['assignment_id']) ? BatchAssignment::find($data['assignment_id']) : BatchExam::find($data['exam_id']);
        if (! $work) {
            return SubmissionController::refusal(SubmissionService::NOT_FOUND);
        }

        // may they hand this in now? (checked again when they do)
        $reason = $this->submissions->canSubmit($this->submissions->enrollmentFor($student, $work), $work);
        if ($reason !== SubmissionService::OK) {
            return SubmissionController::refusal($reason);
        }

        if ($problem = FileType::problem($data['original_name'], (int) $data['total_bytes'])) {
            return response()->json(['message' => $problem, 'errors' => ['file' => [$problem]]], 422);
        }

        $this->dropOldUnfinished($student);

        $response = $this->chunkit->initiate(app(InitiateUploadRequest::class));
        if ($response->getStatusCode() === 201) {
            ChunkedUpload::where('upload_id', $response->getData()->upload_id)
                ->update(['owner_type' => $student->getMorphClass(), 'owner_id' => $student->getKey()]);
        }

        return $response;
    }

    /** POST /api/v1/student/uploads/{uploadId}/chunk  -  chunkit's answer (200, or 409 with the resume point) */
    public function chunk(Request $request, string $type, string $uploadId): JsonResponse
    {
        return $this->mine($request, $uploadId) ?? $this->chunkit->chunk(app(UploadChunkRequest::class), $uploadId);
    }

    /** GET /api/v1/student/uploads/{uploadId}/status  -  where it stands (to resume, or to wait for the join) */
    public function status(Request $request, string $type, string $uploadId): JsonResponse
    {
        return $this->mine($request, $uploadId) ?? $this->chunkit->status($uploadId);
    }

    /** POST /api/v1/student/uploads/{uploadId}/complete  -  every piece is in: join them (queued) */
    public function complete(Request $request, string $type, string $uploadId): JsonResponse
    {
        return $this->mine($request, $uploadId) ?? $this->chunkit->complete(app(CompleteUploadRequest::class), $uploadId);
    }

    /** null when the upload is this student's, else the same 404 chunkit gives for an unknown upload. */
    private function mine(Request $request, string $uploadId): ?JsonResponse
    {
        $owned = FinishedUpload::owned(ChunkedUpload::where('upload_id', $uploadId), $request->user())->exists();

        return $owned ? null : response()->json(['message' => 'Upload not found.'], 404);
    }

    /**
     * Keeps a student's unfinished uploads to MAX_UNFINISHED (counting the one being started):
     * the oldest are deleted with their pieces. (chunkit:prune would only remove them after a day.)
     */
    private function dropOldUnfinished(Student $student): void
    {
        $unfinished = FinishedUpload::owned(ChunkedUpload::query(), $student)
            ->whereIn('status', [ChunkedUpload::STATUS_PENDING, ChunkedUpload::STATUS_UPLOADING])
            ->latest('id')
            ->get(['id', 'upload_id']);

        foreach ($unfinished->slice(self::MAX_UNFINISHED - 1) as $upload) {
            // chunkit's own per-upload lock, so a piece that is arriving right now isn't cut off
            Cache::lock("chunkit:{$upload->upload_id}", 30)->get(function () use ($upload) {
                app(ChunkStorage::class)->deleteUpload($upload->upload_id);
                $upload->delete();
            });
        }
    }
}
