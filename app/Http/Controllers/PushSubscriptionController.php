<?php

namespace App\Http\Controllers;

use App\Jobs\SendWebPush;
use App\Models\PushSubscription;
use App\Support\PushEndpoint;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless(PushSubscription::eligible($user), 403);
        abort_unless(PushSubscription::configured(), 503);

        $data = $request->validate([
            'endpoint' => ['required', 'string', 'max:2048'],
            'keys' => ['required', 'array:p256dh,auth'],
            'keys.p256dh' => ['required', 'string', 'regex:/^B[A-Za-z0-9_-]{86}$/D'],
            'keys.auth' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{22}$/D'],
        ]);

        if (! PushEndpoint::allowed($data['endpoint'])) {
            throw ValidationException::withMessages(['endpoint' => 'خدمة الإشعارات الخاصة بهذا المتصفح غير مدعومة.']);
        }

        $device = DB::transaction(function () use ($data, $user) {
            $hash = hash('sha256', $data['endpoint']);
            $device = PushSubscription::where('endpoint_hash', $hash)->lockForUpdate()->first();
            abort_if($device && $device->user_id !== $user->id, 409);

            $previous = PushSubscription::currentDevice($user);
            if ($previous && $previous->endpoint_hash !== $hash) {
                $previous->delete();
            }

            $device ??= new PushSubscription(['endpoint_hash' => $hash, 'user_id' => $user->id]);
            $device->subscription = $data;
            $device->save();

            return $device;
        });

        return response()->json(['active' => true])->cookie(
            PushSubscription::COOKIE, $device->id, 525600, '/', null, $request->isSecure(), true, false, 'lax'
        );
    }

    public function destroy(Request $request): JsonResponse
    {
        PushSubscription::currentDevice($request->user())?->delete();

        return response()->json(['active' => false])->withoutCookie(PushSubscription::COOKIE);
    }

    public function test(Request $request): JsonResponse
    {
        abort_unless(PushSubscription::eligible($request->user()), 403);
        abort_unless(PushSubscription::configured(), 503);
        $device = PushSubscription::currentDevice($request->user());
        abort_unless($device, 404);

        SendWebPush::dispatch($device->id);

        return response()->json(['queued' => true], 202);
    }
}
