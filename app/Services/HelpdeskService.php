<?php

namespace App\Services;

use App\Enums\HelpdeskStatusEnum;
use App\Enums\RoleEnum;
use App\Models\HelpdeskProgress;
use App\Models\HelpdeskTicket;
use App\Models\User;
use App\Notifications\HelpdeskBaruNotification;
use App\Notifications\HelpdeskProgressNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class HelpdeskService
{
    public function create(array $data, ?array $files, User $user): HelpdeskTicket
    {
        $tahun = now()->year;

        $storedPaths = [];
        if ($files) {
            foreach ($files as $file) {
                $safeName = mb_substr(basename($file->getClientOriginalName()), 0, 100);
                $path = $file->storeAs("helpdesk/{$tahun}", $file->hashName(), 'local');
                $storedPaths[] = [
                    'name' => $safeName,
                    'path' => $path,
                ];
            }
        }

        try {
            return DB::transaction(function () use ($data, $user, $tahun, $storedPaths) {
                $lastNo = HelpdeskTicket::where('kode_tiket', 'like', "#{$tahun}-%")
                    ->lockForUpdate()
                    ->selectRaw('MAX(CAST(SUBSTRING(kode_tiket, 7) AS UNSIGNED)) as max_no')
                    ->value('max_no') ?? 0;
                $kodeTiket = '#'.$tahun.'-'.str_pad((string) ($lastNo + 1), 4, '0', STR_PAD_LEFT);

                $ticket = HelpdeskTicket::create([
                    'kode_tiket' => $kodeTiket,
                    'nama_pelapor' => $data['nama_pelapor'] ?? $user->name,
                    'unit_id' => $data['unit_id'],
                    'kategori' => $data['kategori'],
                    'jenis_permintaan' => $data['jenis_permintaan'],
                    'deskripsi' => $data['deskripsi'],
                    'lampiran' => $storedPaths,
                    'pelapor_id' => $user->id,
                    'status' => HelpdeskStatusEnum::BARU,
                ]);

                HelpdeskProgress::create([
                    'helpdesk_ticket_id' => $ticket->id,
                    'user_id' => $user->id,
                    'komentar' => 'Tiket dibuat.',
                    'status_sebelum' => null,
                    'status_sesudah' => HelpdeskStatusEnum::BARU->value,
                    'created_at' => now(),
                ]);

                // Notif ke admin/superadmin aktif, setelah commit, chunk per 100
                DB::afterCommit(function () use ($ticket): void {
                    User::whereIn('role', [RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU])
                        ->chunk(100, function ($handlers) use ($ticket): void {
                            foreach ($handlers as $handler) {
                                if ($handler->isActive()) {
                                    $handler->notify(new HelpdeskBaruNotification($ticket));
                                }
                            }
                        });
                });

                return $ticket;
            });
        } catch (\Throwable $e) {
            foreach ($storedPaths as $stored) {
                Storage::disk('local')->delete($stored['path']);
            }

            throw $e;
        }
    }

    public function proses(HelpdeskTicket $ticket, User $handler, ?string $komentar = null): HelpdeskTicket
    {
        return DB::transaction(function () use ($ticket, $handler, $komentar) {
            $ticket = HelpdeskTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! $ticket->isBaru()) {
                throw new \RuntimeException('Hanya tiket berstatus baru yang bisa diproses.');
            }

            $sebelum = $ticket->status;
            $ticket->update([
                'status' => HelpdeskStatusEnum::DIPROSES,
                'handler_id' => $handler->id,
                'diproses_at' => now(),
            ]);

            HelpdeskProgress::create([
                'helpdesk_ticket_id' => $ticket->id,
                'user_id' => $handler->id,
                'komentar' => $komentar ?? 'Tiket mulai diproses.',
                'status_sebelum' => $sebelum->value,
                'status_sesudah' => HelpdeskStatusEnum::DIPROSES->value,
                'created_at' => now(),
            ]);

            if ($ticket->pelapor) {
                $ticket->pelapor->notify(new HelpdeskProgressNotification($ticket, 'diproses'));
            }

            return $ticket;
        });
    }

    public function selesaikan(HelpdeskTicket $ticket, User $handler, string $tindakLanjut): HelpdeskTicket
    {
        return DB::transaction(function () use ($ticket, $handler, $tindakLanjut) {
            $ticket = HelpdeskTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if (! $ticket->isDiproses()) {
                throw new \RuntimeException('Hanya tiket berstatus diproses yang bisa diselesaikan.');
            }

            $sebelum = $ticket->status;
            $ticket->update([
                'status' => HelpdeskStatusEnum::SELESAI,
                'handler_id' => $handler->id,
                'tindak_lanjut' => $tindakLanjut,
                'selesai_at' => now(),
            ]);

            HelpdeskProgress::create([
                'helpdesk_ticket_id' => $ticket->id,
                'user_id' => $handler->id,
                'komentar' => 'Tiket selesai. Tindak lanjut: '.$tindakLanjut,
                'status_sebelum' => $sebelum->value,
                'status_sesudah' => HelpdeskStatusEnum::SELESAI->value,
                'created_at' => now(),
            ]);

            if ($ticket->pelapor) {
                $ticket->pelapor->notify(new HelpdeskProgressNotification($ticket, 'selesai'));
            }

            return $ticket;
        });
    }

    public function tutup(HelpdeskTicket $ticket, User $user, ?string $komentar = null): HelpdeskTicket
    {
        return DB::transaction(function () use ($ticket, $user, $komentar) {
            $ticket = HelpdeskTicket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();

            if ($ticket->status === HelpdeskStatusEnum::DITUTUP) {
                throw new \RuntimeException('Tiket sudah ditutup.');
            }

            $sebelum = $ticket->status;
            $attributes = [
                'status' => HelpdeskStatusEnum::DITUTUP,
            ];
            if (Schema::hasColumn('helpdesk_tickets', 'ditutup_at')) {
                $attributes['ditutup_at'] = now();
            }
            $ticket->update($attributes);

            HelpdeskProgress::create([
                'helpdesk_ticket_id' => $ticket->id,
                'user_id' => $user->id,
                'komentar' => $komentar ?? 'Tiket ditutup.',
                'status_sebelum' => $sebelum->value,
                'status_sesudah' => HelpdeskStatusEnum::DITUTUP->value,
                'created_at' => now(),
            ]);

            return $ticket;
        });
    }
}
