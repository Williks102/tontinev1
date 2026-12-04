<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

/** Trace des actions sensibles des administrateurs (table en ajout seul). */
class AuditLogger
{
    public static function log(User $admin, string $action, string $subjectType, string $subjectId, array $meta = []): void
    {
        $log = new AuditLog;
        $log->forceFill([
            'admin_id' => $admin->id, 'action' => $action, 'subject_type' => $subjectType,
            'subject_id' => $subjectId, 'meta' => $meta ?: null,
        ])->save();
    }
}
