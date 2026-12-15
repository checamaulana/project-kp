<?php

namespace App\Observers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Arr;

class UserObserver
{
    private const HIDDEN_ATTRIBUTES = ['password', 'remember_token'];

    public function created(User $user): void
    {
        AuditLogger::log('created', $user, null, Arr::except($user->toArray(), self::HIDDEN_ATTRIBUTES));
    }

    public function updated(User $user): void
    {
        $changes = Arr::except($user->getChanges(), [...self::HIDDEN_ATTRIBUTES, 'updated_at']);

        if ($changes === []) {
            return;
        }

        AuditLogger::log('updated', $user, Arr::except($user->getOriginal(), self::HIDDEN_ATTRIBUTES), $changes);
    }

    public function deleted(User $user): void
    {
        AuditLogger::log('deleted', $user, Arr::except($user->toArray(), self::HIDDEN_ATTRIBUTES), null);
    }
}
