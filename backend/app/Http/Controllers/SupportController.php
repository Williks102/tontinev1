<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
use App\Models\User;
use App\Services\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SupportController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        SupportMessage::query()->where('user_id', $user->id)->where('is_admin', true)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(SupportMessage::query()->where('user_id', $user->id)->orderBy('created_at')->limit(200)->get()
            ->map(fn ($m) => ['id' => $m->id, 'from_admin' => $m->is_admin, 'content' => $m->content, 'created_at' => $m->created_at->toIso8601String()]));
    }

    public function unread(Request $request): JsonResponse
    {
        return response()->json(['unread' => SupportMessage::query()->where('user_id', $request->user()->id)->where('is_admin', true)->whereNull('read_at')->count()]);
    }

    public function store(Request $request, PushNotifier $push): JsonResponse
    {
        $content = trim($request->validate(['content' => ['required', 'string', 'min:1', 'max:1000']])['content']);
        if ($content === '') {
            return response()->json(['message' => 'Écrivez votre message.'], 422);
        }

        $user = $request->user();
        $alreadyWaiting = SupportMessage::query()->where('user_id', $user->id)->where('is_admin', false)->whereNull('read_at')->exists();

        $m = new SupportMessage;
        $m->forceFill(['user_id' => $user->id, 'sender_id' => $user->id, 'is_admin' => false, 'content' => $content])->save();

        // Prévient les administrateurs à la première réponse en attente seulement : pas de rafale tant que la conversation n'est pas lue
        if (! $alreadyWaiting) {
            User::query()->where('role', 'admin')->pluck('id')->each(
                fn ($adminId) => $push->dispatchTo($adminId, 'Nouveau message client', mb_strimwidth($user->full_name.' : '.$content, 0, 110, '…'), ['admin_support' => '1']),
            );
        }

        return response()->json(['id' => $m->id], 201);
    }
}
