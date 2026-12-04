<?php

namespace App\Http\Controllers;

use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceController extends Controller
{
    /** Enregistre le jeton push de l'appareil ; un jeton passé d'un compte à l'autre suit le dernier connecté. */
    public function store(Request $request): JsonResponse
    {
        $token = $request->validate(['push_token' => ['required', 'string', 'min:20', 'max:500']])['push_token'];

        $device = Device::query()->where('push_token', $token)->first() ?? new Device;
        $device->forceFill(['push_token' => $token, 'user_id' => $request->user()->id])->save();

        return response()->json(['ok' => true], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $token = $request->validate(['push_token' => ['required', 'string', 'max:500']])['push_token'];
        Device::query()->where('user_id', $request->user()->id)->where('push_token', $token)->delete();

        return response()->json(['ok' => true]);
    }
}
