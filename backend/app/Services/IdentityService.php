<?php

namespace App\Services;

use App\Exceptions\IdentityException;
use App\Models\IdentityVerification;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Vérification d'identité : pièce + selfie, validés par un administrateur.
 * Statut de l'utilisateur (users.identity_status) : none → pending → verified | rejected (puis nouvelle demande possible).
 */
class IdentityService
{
    public function __construct(private CloudinaryService $cloudinary, private PushNotifier $push) {}

    public function submit(User $user, string $documentId, string $selfieId): IdentityVerification
    {
        foreach ([$documentId, $selfieId] as $id) {
            if (! preg_match($this->cloudinary->identityPublicIdPattern($user->id), $id)) {
                throw new IdentityException('Cette photo ne peut pas être utilisée.');
            }
        }
        if ($documentId === $selfieId) {
            throw new IdentityException('Envoyez deux photos différentes : la pièce et votre selfie.');
        }

        try {
            return DB::transaction(function () use ($user, $documentId, $selfieId) {
                $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
                if ($locked->identity_status === 'verified') {
                    throw new IdentityException('Votre identité est déjà vérifiée.', 409);
                }
                if ($locked->identity_status === 'pending') {
                    throw new IdentityException('Votre demande est déjà en cours d\'examen.', 409);
                }

                $v = new IdentityVerification;
                $v->forceFill(['user_id' => $user->id, 'document_id' => $documentId, 'selfie_id' => $selfieId, 'status' => IdentityVerification::PENDING])->save();
                $locked->forceFill(['identity_status' => 'pending'])->save();

                return $v;
            });
        } catch (UniqueConstraintViolationException) {
            throw new IdentityException('Votre demande est déjà en cours d\'examen.', 409);
        }
    }

    public function approve(User $admin, string $id): IdentityVerification
    {
        return $this->decide($admin, $id, true, null);
    }

    public function reject(User $admin, string $id, string $reason): IdentityVerification
    {
        return $this->decide($admin, $id, false, $reason);
    }

    private function decide(User $admin, string $id, bool $approve, ?string $reason): IdentityVerification
    {
        $v = DB::transaction(function () use ($admin, $id, $approve, $reason) {
            $v = IdentityVerification::query()->whereKey($id)->lockForUpdate()->first();
            if (! $v) {
                throw new IdentityException('Demande introuvable.', 404);
            }
            if ($v->status !== IdentityVerification::PENDING) {
                throw new IdentityException('Cette demande a déjà été traitée.', 409);
            }
            if ($v->user_id === $admin->id) {
                throw new IdentityException('Un administrateur ne valide pas sa propre identité.', 403);
            }

            $v->forceFill([
                'status' => $approve ? IdentityVerification::APPROVED : IdentityVerification::REJECTED,
                'reviewed_by' => $admin->id, 'reviewed_at' => now(), 'reject_reason' => $reason,
            ])->save();
            User::query()->whereKey($v->user_id)->update(['identity_status' => $approve ? 'verified' : 'rejected']);
            AuditLogger::log($admin, $approve ? 'identity.approve' : 'identity.reject', 'identity', $v->id, array_filter(['user_id' => $v->user_id, 'reason' => $reason]));
            $this->push->dispatchTo($v->user_id, $approve ? 'Identité vérifiée' : 'Vérification refusée',
                $approve ? 'Votre identité est vérifiée.' : "Votre pièce n'a pas été acceptée : {$reason}. Vous pouvez renvoyer vos photos.", ['identity_id' => $v->id]);

            return $v;
        });

        // Photos supprimées chez Cloudinary dès la décision : on ne garde pas de pièce d'identité sans nécessité.
        // Hors transaction et sans effet bloquant (échec = simple avertissement côté Cloudinary).
        $this->cloudinary->destroyIdentity($v->document_id);
        $this->cloudinary->destroyIdentity($v->selfie_id);

        return $v;
    }
}
