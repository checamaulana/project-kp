<?php

namespace App\Observers;

use App\Models\Disposisi;
use App\Services\AuditLogger;

class DisposisiObserver
{
    public function created(Disposisi $disposisi): void
    {
        AuditLogger::log('created', $disposisi, null, $disposisi->toArray());
    }

    public function updated(Disposisi $disposisi): void
    {
        AuditLogger::log('updated', $disposisi, $disposisi->getOriginal(), $disposisi->getChanges());
    }

    public function deleted(Disposisi $disposisi): void
    {
        AuditLogger::log('deleted', $disposisi, $disposisi->toArray(), null);
    }
}
