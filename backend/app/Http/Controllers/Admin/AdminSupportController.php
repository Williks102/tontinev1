<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SupportMessage;
use App\Models\User;
use App\Services\PushNotifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminSupportController extends Controller
{
    /** Conversations, celles qui attendent une réponse d'abord. */
    public function index(): JsonResponse
    {
        $threads = SupportMessage::query()
            ->select('user_id', DB::raw('max(created_at) as last_at'),
                DB::raw("count(*) filter (where is_admin = false and read_at is null) as unread"))
            ->groupBy('user_id')->orderByDesc('unread')->orderByDesc('last_at')->limit(100)->get();

        $names = User::query()->whereIn('id', $threads->pluck('user_id'))->pluck('full_name', 'id');

        return response()->json($threads->map(fn ($t) => [
            'user_id' => $t->user_id, 'full_name' => $names[$t->user_id] ?? null, 'unread' => (int) $t->unread, 'last_at' => $t->last_at,
        ]));
    }

    /** Pastille du menu : messages de clients pas encore lus et nombre de conversations concernées. Lecture seule. */
    public function unread(): JsonResponse
    {
        $q = SupportMessage::query()->where('is_admin', false)->whereNull('read_at');

        return response()->json(['messages' => (clone $q)->count(), 'conversations' => (clone $q)->distinct()->count('user_id')]);
    }

    public function show(string $user): JsonResponse
    {
        User::query()->findOrFail($user);
        SupportMessage::query()->where('user_id', $user)->where('is_admin', false)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(SupportMessage::query()->where('user_id', $user)->orderBy('created_at')->limit(200)->get()
            ->map(fn ($m) => ['id' => $m->id, 'from_admin' => $m->is_admin, 'content' => $m->content, 'created_at' => $m->created_at->toIso8601String()]));
    }

    public function reply(Request $request, string $user, PushNotifier $push): JsonResponse
    {
        User::query()->findOrFail($user);
        $content = trim($request->validate(['content' => ['required', 'string', 'min:1', 'max:1000']])['content']);

        $m = new SupportMessage;
        $m->forceFill(['user_id' => $user, 'sender_id' => $request->user()->id, 'is_admin' => true, 'content' => $content])->save();
        $push->dispatchTo($user, 'Support Tontine Pro', mb_strimwidth($content, 0, 110, '…'), ['support' => '1']);

        return response()->json(['id' => $m->id], 201);
    }
}
