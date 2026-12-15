<?php

namespace App\Services;

use App\Enums\AksiDisposisiEnum;
use App\Enums\StatusDisposisiEnum;
use App\Enums\StatusSuratMasukEnum;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Models\User;
use App\Notifications\DisposisiBaruNotification;
use Illuminate\Support\Facades\DB;

class DisposisiService
{
    public function create(SuratMasuk $surat, User $dari, array $data): Disposisi
    {
        if ($surat->status === StatusSuratMasukEnum::SELESAI) {
            abort(422, 'Surat sudah selesai.');
        }

        return DB::transaction(function () use ($surat, $dari, $data) {
            $parent = $surat->disposisis()->latest('id')->first();

            $isArsip = $data['aksi'] === AksiDisposisiEnum::DI_ARSIPKAN->value;

            $disposisi = Disposisi::create([
                'surat_masuk_id' => $surat->id,
                'parent_id' => $parent?->id,
                'dari_user_id' => $dari->id,
                'kepada_user_id' => $isArsip ? null : ($data['kepada_user_id'] ?? null),
                'kepada_unit_id' => $isArsip ? null : ($data['kepada_unit_id'] ?? null),
                'isi' => $data['isi'],
                'aksi' => $data['aksi'],
                'status' => StatusDisposisiEnum::PENDING,
            ]);

            if ($parent && $parent->status === StatusDisposisiEnum::PENDING) {
                $parent->update([
                    'status' => StatusDisposisiEnum::SELESAI,
                    'selesai_at' => now(),
                ]);
            }

            if ($data['aksi'] === AksiDisposisiEnum::DI_ARSIPKAN->value) {
                $surat->update(['status' => StatusSuratMasukEnum::SELESAI]);
                $disposisi->update([
                    'status' => StatusDisposisiEnum::SELESAI,
                    'selesai_at' => now(),
                ]);
            } else {
                $surat->update(['status' => StatusSuratMasukEnum::ON_ROUTE]);
            }

            if ($disposisi->kepada_user_id) {
                $penerima = User::find($disposisi->kepada_user_id);
                if ($penerima && $penerima->isActive()) {
                    DB::afterCommit(fn () => $penerima->notify(new DisposisiBaruNotification($disposisi)));
                }
            } elseif ($disposisi->kepada_unit_id) {
                $penerimaUnit = User::where('unit_id', $disposisi->kepada_unit_id)
                    ->active()
                    ->whereKeyNot($dari->id)
                    ->get();

                DB::afterCommit(function () use ($penerimaUnit, $disposisi): void {
                    foreach ($penerimaUnit as $penerima) {
                        $penerima->notify(new DisposisiBaruNotification($disposisi));
                    }
                });
            }

            return $disposisi;
        });
    }
}
