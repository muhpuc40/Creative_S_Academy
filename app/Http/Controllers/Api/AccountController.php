<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Affiliate;
use App\Models\Instructor;
use App\Models\Student;
use App\Support\Media;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

/**
 * The signed-in user's own account (student, instructor or affiliate): Settings > Profile and Password.
 * Email and phone are the login IDs and stay read-only here.
 */
class AccountController extends Controller
{
    /** POST profile (multipart): name, avatar (image), remove_avatar; instructors also designation and bio. */
    public function profile(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'avatar' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_avatar' => ['nullable', 'boolean'],
            'designation' => ['nullable', 'string', 'max:120'],
            'bio' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var Student|Instructor|Affiliate $user */
        $user = $request->user();
        $user->name = trim($data['name']);
        if ($user instanceof Instructor) {
            foreach (['designation', 'bio'] as $field) {
                if ($request->exists($field)) {
                    $user->{$field} = trim((string) $data[$field]) ?: null; // sent empty = cleared
                }
            }
        }

        $oldAvatar = $user->avatar;
        if ($request->hasFile('avatar')) {
            $user->avatar = Media::store($request->file('avatar'), 'avatars');
        } elseif ($request->boolean('remove_avatar')) {
            $user->avatar = null;
        }
        $user->save();
        if ($user->avatar !== $oldAvatar) {
            Media::delete($oldAvatar); // only after the new one is saved
        }

        return response()->json([
            'message' => 'Profile saved.',
            'user' => ['name' => $user->name, 'avatar' => Media::url($user->avatar)]
                + ($user instanceof Instructor ? ['designation' => $user->designation, 'bio' => $user->bio] : []),
        ]);
    }

    /** PUT password: current_password, password, password_confirmation. Every other device is signed out. */
    public function password(Request $request, string $type): JsonResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'max:128', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password'],
        ], ['password.different' => 'The new password must be different from the current one.']);

        /** @var Student|Instructor|Affiliate $user */
        $user = $request->user();
        if (!Hash::check($data['current_password'], $user->password)) {
            return response()->json(['message' => 'The current password is wrong.', 'errors' => ['current_password' => ['The current password is wrong.']]], 422);
        }

        $current = $user->currentAccessToken()->id;
        DB::transaction(function () use ($user, $data, $current) {
            $user->update(['password' => $data['password']]); // hashed by the model's cast
            $user->devices()->active()->where(fn ($q) => $q->whereNull('token_id')->orWhere('token_id', '!=', $current))->get()->each->revoke();
            $user->tokens()->whereKeyNot($current)->delete();
        });

        return response()->json(['message' => 'Password changed. Your other devices are signed out.']);
    }
}
