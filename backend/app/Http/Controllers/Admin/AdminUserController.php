<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('full_name', 'ilike', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('phone', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('created_at')->limit(50)->get();

        return response()->json($users->map(fn (User $u) => $this->row($u)));
    }

    public function ban(Request $request, string $user): JsonResponse
    {
        return $this->setBanned($request, $user, true);
    }

    public function unban(Request $request, string $user): JsonResponse
    {
        return $this->setBanned($request, $user, false);
    }

    private function setBanned(Request $request, string $id, bool $banned): JsonResponse
    {
        $target = User::query()->findOrFail($id);

        if ($target->isAdmin()) {
            return response()->json(['message' => 'Un administrateur ne peut pas être suspendu.'], 403);
        }

        $target->forceFill(['is_banned' => $banned])->save();
        if ($banned) {
            $target->tokens()->delete(); // déconnexion immédiate
        }
        AuditLogger::log($request->user(), $banned ? 'user.ban' : 'user.unban', 'user', $target->id);

        return response()->json($this->row($target));
    }

    /** Pas de mot de passe, pas de solde détaillé : le strict nécessaire à la modération. */
    private function row(User $u): array
    {
        return [
            'id' => $u->id, 'full_name' => $u->full_name, 'phone' => $u->phone, 'role' => $u->role,
            'balance' => $u->balance, 'is_banned' => $u->is_banned, 'created_at' => $u->created_at?->toIso8601String(),
        ];
    }
}
