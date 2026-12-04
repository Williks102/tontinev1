<?php

namespace App\Http\Controllers;

use App\Exceptions\IdentityException;
use App\Services\CloudinaryService;
use App\Services\IdentityService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class IdentityController extends Controller
{
    /** Paramètres signés pour envoyer une photo (pièce ou selfie) directement à Cloudinary, en livraison privée. */
    public function signature(Request $request, CloudinaryService $cloudinary): JsonResponse
    {
        try {
            return response()->json($cloudinary->signIdentityUpload($request->user()->id));
        } catch (RuntimeException) {
            return response()->json(['message' => 'L\'envoi de photos n\'est pas disponible pour le moment.'], 503);
        }
    }

    public function store(Request $request, IdentityService $identity): JsonResponse
    {
        $data = $request->validate([
            'document_id' => ['required', 'string', 'max:200'],
            'selfie_id' => ['required', 'string', 'max:200'],
        ], ['document_id.required' => 'Ajoutez la photo de votre pièce d\'identité.', 'selfie_id.required' => 'Ajoutez votre selfie.']);

        try {
            $identity->submit($request->user(), $data['document_id'], $data['selfie_id']);
        } catch (IdentityException $e) {
            return response()->json(['message' => $e->getMessage()], $e->status);
        }

        return response()->json(['identity_status' => 'pending'], 201);
    }
}
