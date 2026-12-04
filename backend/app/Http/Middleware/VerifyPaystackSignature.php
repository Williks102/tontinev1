<?php

namespace App\Http\Middleware;

use App\Services\PaystackService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Rejette tout webhook Paystack dont la signature HMAC-SHA512 (en-tête x-paystack-signature) n'est pas valide. */
class VerifyPaystackSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $valid = PaystackService::isValidSignature(
            $request->getContent(),
            $request->header('x-paystack-signature'),
            config('services.paystack.secret_key'),
        );

        if (! $valid) {
            return response()->json(['message' => 'Signature invalide.'], 401);
        }

        return $next($request);
    }
}
