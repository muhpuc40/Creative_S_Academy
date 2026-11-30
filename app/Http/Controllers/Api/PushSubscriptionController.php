<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PushSubscription;
use App\Services\Push\WebPush;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Browser notifications for the signed-in student, per login: the website sends what the browser's
 * pushManager.subscribe() gave it. Logging out deletes the token and the subscription with it.
 */
class PushSubscriptionController extends Controller
{
    /** GET push   the key the browser subscribes with (null = browser notifications are not set up) */
    public function show(Request $request, string $type, WebPush $webPush): JsonResponse
    {
        return response()->json([
            'public_key' => $webPush->configured() ? $webPush->publicKey() : null,
            'enabled' => self::forThisLogin($request)->exists(),
        ]);
    }

    /** POST push/subscribe   {endpoint, keys: {p256dh, auth}} */
    public function subscribe(Request $request, string $type, WebPush $webPush): JsonResponse
    {
        abort_unless($webPush->configured(), 404, 'Browser notifications are not available.');

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:500', 'url:https'],
            'keys.p256dh' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
        ]);

        $publicKey = rtrim($data['keys']['p256dh'], '=');
        $authToken = rtrim($data['keys']['auth'], '=');
        $raw = WebPush::decode($publicKey);
        if (strlen($raw) !== 65 || $raw[0] !== "\x04" || strlen(WebPush::decode($authToken)) !== 16) {
            return response()->json(['message' => 'This browser sent invalid notification keys.'], 422);
        }

        $user = $request->user();
        $tokenId = $user->currentAccessToken()->id;

        // One browser per login, one login per browser: a new endpoint replaces this login's old one,
        // and a browser that was registered under another login (another student before) moves here.
        PushSubscription::where('token_id', $tokenId)->where('endpoint', '!=', $data['endpoint'])->delete();
        PushSubscription::updateOrCreate(['endpoint' => $data['endpoint']], [
            'user_type' => $user->getMorphClass(),
            'user_id' => $user->getKey(),
            'token_id' => $tokenId,
            'public_key' => $publicKey,
            'auth_token' => $authToken,
        ]);

        return response()->json(['enabled' => true]);
    }

    /** POST push/unsubscribe   turned off on this browser */
    public function unsubscribe(Request $request, string $type): JsonResponse
    {
        self::forThisLogin($request)->delete();

        return response()->json(['enabled' => false]);
    }

    private static function forThisLogin(Request $request)
    {
        return PushSubscription::where('token_id', $request->user()->currentAccessToken()->id);
    }
}
