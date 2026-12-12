<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\Student\CoursePage;
use App\Models\Enrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /**
     * GET /api/v1/student/dashboard - the student's home page: every enrolled course (newest first)
     * with where to continue, its upcoming live classes, upcoming exams and open assignments.
     * Same rules as the course pages (CoursePage), so both always agree.
     */
    public function index(Request $request): JsonResponse
    {
        $courses = $request->user()->enrollments()
            ->latest('enrolled_at')
            ->latest('id')
            ->get()
            ->map(fn (Enrollment $enrollment) => CoursePage::for($enrollment)->summary());

        return response()->json(['data' => ['courses' => $courses->values()]]);
    }
}
