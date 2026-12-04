<?php

namespace App\Http\Controllers;

use App\Models\SupportMessage;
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

    public function store(Request $request): JsonResponse
    {
        $content = trim($request->validate(['content' => ['required', 'string', 'min:1', 'max:1000']])['content']);
        if ($content === '') {
            return response()->json(['message' => 'Écrivez votre message.'], 422);
        }

        $m = new SupportMessage;
        $m->forceFill(['user_id' => $request->user()->id, 'sender_id' => $request->user()->id, 'is_admin' => false, 'content' => $content])->save();

        return response()->json(['id' => $m->id], 201);
    }
}
