<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Paramètres modifiables par l'administrateur. Chaque clé est déclarée ici avec son type, ses bornes et sa valeur par
 * défaut : on ne peut ni créer une clé inconnue ni enregistrer une valeur hors bornes. Chaque changement est audité.
 */
class SettingsService
{
    /** @var array<string, array{label: string, type: string, min: int, max: int, default: int, hint: string}> */
    public const DEFINITIONS = [
        'referral.referrer_bonus' => ['label' => 'Bonus du parrain (FCFA)', 'type' => 'int', 'min' => 0, 'max' => 100_000, 'default' => 0, 'hint' => '0 = pas de bonus pour le parrain'],
        'referral.referee_bonus' => ['label' => 'Bonus du filleul (FCFA)', 'type' => 'int', 'min' => 0, 'max' => 100_000, 'default' => 0, 'hint' => '0 = pas de bonus pour le filleul'],
        'referral.min_first_deposit' => ['label' => 'Première recharge minimale du filleul (FCFA)', 'type' => 'int', 'min' => 500, 'max' => 1_000_000, 'default' => 1_000, 'hint' => 'Le bonus n\'est versé qu\'après une vraie recharge Mobile Money de ce montant'],
        'referral.max_rewards_per_referrer' => ['label' => 'Parrainages récompensés par parrain (maximum)', 'type' => 'int', 'min' => 0, 'max' => 10_000, 'default' => 20, 'hint' => '0 = illimité'],
    ];

    public function get(string $key): int
    {
        $this->definition($key);
        $row = DB::table('settings')->where('key', $key)->value('value');

        return $row === null ? self::DEFINITIONS[$key]['default'] : (int) json_decode($row, true);
    }

    /** @return array<string, int> */
    public function all(): array
    {
        $stored = DB::table('settings')->pluck('value', 'key');
        $out = [];
        foreach (self::DEFINITIONS as $key => $def) {
            $out[$key] = isset($stored[$key]) ? (int) json_decode($stored[$key], true) : $def['default'];
        }

        return $out;
    }

    /** @throws InvalidArgumentException valeur hors bornes ou clé inconnue */
    public function set(User $admin, string $key, int $value): void
    {
        $def = $this->definition($key);
        if ($value < $def['min'] || $value > $def['max']) {
            throw new InvalidArgumentException("« {$def['label']} » doit être compris entre {$def['min']} et {$def['max']}.");
        }

        DB::transaction(function () use ($admin, $key, $value) {
            $old = $this->get($key);
            DB::table('settings')->upsert(
                [['key' => $key, 'value' => json_encode($value), 'updated_by' => $admin->id, 'created_at' => now(), 'updated_at' => now()]],
                ['key'], ['value', 'updated_by', 'updated_at'],
            );
            if ($old !== $value) {
                AuditLogger::log($admin, 'setting.update', 'setting', $this->uuidFor($key), ['key' => $key, 'old' => $old, 'new' => $value]);
            }
        });
    }

    /** audit_logs.subject_id est un UUID : on dérive un identifiant stable de la clé. */
    private function uuidFor(string $key): string
    {
        $h = md5('setting:'.$key);

        return sprintf('%s-%s-%s-%s-%s', substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12));
    }

    private function definition(string $key): array
    {
        return self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Paramètre inconnu : {$key}.");
    }
}
