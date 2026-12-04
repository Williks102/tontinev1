<?php

namespace App\Http\Controllers;

use App\Services\OtpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class OtpController extends Controller
{
    public function request(Request $request, OtpService $otp): JsonResponse
    {
        try {
            $otp->request($request->user());
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        }

        return response()->json(['sent' => true]);
    }

    public function verify(Request $request, OtpService $otp): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'digits:6']], ['code.digits' => 'Le code comporte 6 chiffres.'])['code'];

        try {
            $otp->verify($request->user(), $code);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        }

        return response()->json(['verified' => true]);
    }
}
