<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /** @param  array<string, mixed>  $data */
    public function log(?User $user, string $action, Model $subject, array $data = []): AuditLog
    {
        return AuditLog::create([
            'tenant_id' => $subject->getAttribute('tenant_id'),
            'user_id' => $user?->id,
            'action' => $action,
            'subject_type' => $subject->getMorphClass(),
            'subject_id' => $subject->getKey(),
            'data' => $data ?: null,
        ]);
    }
}
