<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IdentityException;
use App\Http\Controllers\Controller;
use App\Models\IdentityVerification;
use App\Services\CloudinaryService;
use App\Services\IdentityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminIdentityController extends Controller
{
    /** Demandes en attente, avec des liens signés vers les photos privées. */
    public function index(CloudinaryService $cloudinary): JsonResponse
    {
        $rows = IdentityVerification::query()->where('status', IdentityVerification::PENDING)->with('user:id,full_name')->orderBy('created_at')->limit(50)->get();

        return response()->json($rows->map(fn ($v) => [
            'id' => $v->id, 'user' => ['id' => $v->user->id, 'full_name' => $v->user->full_name],
            'document_url' => $cloudinary->isConfigured() ? $cloudinary->signedIdentityUrl($v->document_id) : null,
            'selfie_url' => $cloudinary->isConfigured() ? $cloudinary->signedIdentityUrl($v->selfie_id) : null,
            'created_at' => $v->created_at->toIso8601String(),
        ]));
    }

    public function approve(Request $request, string $identity, IdentityService $service): JsonResponse
    {
        return $this->run(fn () => $service->approve($request->user(), $identity));
    }

    public function reject(Request $request, string $identity, IdentityService $service): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:255']], ['reason.required' => 'Indiquez le motif du refus.'])['reason'];

        return $this->run(fn () => $service->reject($request->user(), $identity, $reason));
    }

    private function run(callable $action): JsonResponse
    {
        try {
            $v = $action();
        } catch (IdentityException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json(['id' => $v->id, 'status' => $v->status]);
    }
}
