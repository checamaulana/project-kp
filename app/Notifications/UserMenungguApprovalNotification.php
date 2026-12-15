<?php

namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class UserMenungguApprovalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $user) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $this->user->loadMissing('unit');

        return [
            'user_id' => $this->user->id,
            'name' => $this->user->name,
            'username' => $this->user->username,
            'unit_name' => $this->user->unit?->nama,
            'perihal' => 'Pendaftaran akun baru: '.$this->user->name,
            'isi' => 'Username '.$this->user->username.' menunggu persetujuan.',
            'type' => 'user_pending_approval',
        ];
    }
}
