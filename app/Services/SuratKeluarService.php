<?php

namespace App\Services;

use App\Enums\RoleEnum;
use App\Enums\StatusSuratKeluarEnum;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Notifications\SuratKeluarApprovedNotification;
use App\Notifications\SuratKeluarMenungguAccNotification;
use App\Notifications\SuratKeluarRejectedNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SuratKeluarService
{
    public function __construct(
        private readonly NomorSuratGenerator $nomorGenerator,
    ) {}

    public function create(array $data, ?UploadedFile $file, User $user): SuratKeluar
    {
        $attempts = 0;

        do {
            try {
                return DB::transaction(function () use ($data, $file, $user) {
                    $tahun = (int) (session('active_year') ?? now()->year);

                    $nomorSurat = $this->nomorGenerator->generate(
                        $data['kode_surat_id'],
                        $data['unit_pembuat_id'],
                        $data['indeks_id'],
                        $data['kode_turunan'] ?? null,
                        $tahun,
                        $data['tanggal_surat'] ?? null
                    );

                    $filePath = null;
                    $fileName = null;
                    if ($file) {
                        $fileName = $this->sanitizeFileName($file->getClientOriginalName());
                        $fileHash = $file->hashName();
                        $filePath = $file->storeAs("surat-keluar/{$tahun}", $fileHash, 'local');
                    }

                    return SuratKeluar::create([
                        'no_urut' => $this->extractNoUrut($nomorSurat),
                        'tahun' => $tahun,
                        'nomor_surat' => $nomorSurat,
                        'kode_surat_id' => $data['kode_surat_id'],
                        'indeks_id' => $data['indeks_id'],
                        'kode_turunan' => $data['kode_turunan'] ?? null,
                        'tanggal_surat' => $data['tanggal_surat'],
                        'kepada' => $data['kepada'],
                        'perihal' => $data['perihal'],
                        'penanda_tangan' => $data['penanda_tangan'],
                        'tembusan' => $data['tembusan'] ?? null,
                        'keterangan' => $data['keterangan'] ?? null,
                        'tanggal_mulai_penugasan' => $data['tanggal_mulai_penugasan'] ?? null,
                        'tanggal_selesai_penugasan' => $data['tanggal_selesai_penugasan'] ?? null,
                        'file_path' => $filePath,
                        'file_name' => $fileName,
                        'unit_pembuat_id' => $data['unit_pembuat_id'],
                        'created_by' => $user->id,
                        'status' => StatusSuratKeluarEnum::DRAFT,
                    ]);
                });
            } catch (QueryException $e) {
                $attempts++;
                if ($attempts >= 3 || $e->getCode() !== '23000') {
                    throw $e;
                }
            }
        } while ($attempts < 3);

        throw ValidationException::withMessages(['nomor_surat' => 'Gagal membuat nomor surat karena bentrok. Silakan coba lagi.']);
    }

    public function update(SuratKeluar $surat, array $data, ?UploadedFile $file, User $user): SuratKeluar
    {
        $oldPath = $surat->file_path;
        $newPath = null;

        if ($file) {
            $data['file_name'] = $this->sanitizeFileName($file->getClientOriginalName());
            $newPath = $file->storeAs('surat-keluar/'.$surat->tahun, $file->hashName(), 'local');
            $data['file_path'] = $newPath;
        }

        $kodeTurunan = array_key_exists('kode_turunan', $data) ? $data['kode_turunan'] : $surat->kode_turunan;
        $numberingChanged = (int) ($data['kode_surat_id'] ?? $surat->kode_surat_id) !== $surat->kode_surat_id
            || (int) ($data['indeks_id'] ?? $surat->indeks_id) !== $surat->indeks_id
            || (int) ($data['unit_pembuat_id'] ?? $surat->unit_pembuat_id) !== $surat->unit_pembuat_id
            || ($kodeTurunan ?: null) !== $surat->kode_turunan
            || (isset($data['tanggal_surat']) && Carbon::parse($data['tanggal_surat'])->month !== $surat->tanggal_surat->month);

        DB::transaction(function () use ($surat, $data, $numberingChanged, $kodeTurunan): void {
            if ($numberingChanged) {
                $nomorSurat = $this->nomorGenerator->generate(
                    (int) ($data['kode_surat_id'] ?? $surat->kode_surat_id),
                    (int) ($data['unit_pembuat_id'] ?? $surat->unit_pembuat_id),
                    (int) ($data['indeks_id'] ?? $surat->indeks_id),
                    $kodeTurunan,
                    $surat->tahun,
                    $data['tanggal_surat'] ?? $surat->tanggal_surat->toDateString()
                );

                $data['nomor_surat'] = $nomorSurat;
                $data['no_urut'] = $this->extractNoUrut($nomorSurat);
            }

            $surat->update($data);
        });

        if ($newPath && $oldPath && $oldPath !== $newPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return $surat->refresh();
    }

    public function submitForApproval(SuratKeluar $surat, ?User $actor = null): SuratKeluar
    {
        if (! in_array($surat->status, [StatusSuratKeluarEnum::DRAFT, StatusSuratKeluarEnum::DITOLAK], true)) {
            throw ValidationException::withMessages(['status' => 'Hanya draft atau surat yang ditolak yang bisa disubmit.']);
        }

        $surat->update([
            'status' => StatusSuratKeluarEnum::MENUNGGU_ACC,
            'rejection_reason' => null,
        ]);

        DB::afterCommit(function () use ($surat, $actor): void {
            $admins = User::where('role', RoleEnum::SUPERADMIN)->active()->get();
            $kepalaUnit = User::where('role', RoleEnum::KEPALA_UNIT)
                ->where('unit_id', $surat->unit_pembuat_id)
                ->active()
                ->get();

            $recipients = $admins
                ->merge($kepalaUnit)
                ->unique('id')
                ->reject(fn (User $user) => $actor !== null && $user->id === $actor->id);

            foreach ($recipients as $recipient) {
                $recipient->notify(new SuratKeluarMenungguAccNotification($surat));
            }
        });

        return $surat;
    }

    public function approve(SuratKeluar $surat, User $approver): SuratKeluar
    {
        $affected = SuratKeluar::whereKey($surat->getKey())
            ->where('status', StatusSuratKeluarEnum::MENUNGGU_ACC)
            ->update([
                'status' => StatusSuratKeluarEnum::DISETUJUI,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);

        if ($affected === 0) {
            throw ValidationException::withMessages(['status' => 'Surat sudah diproses atau statusnya berubah. Muat ulang halaman.']);
        }

        $surat->refresh();

        DB::afterCommit(fn () => $surat->createdBy?->notify(new SuratKeluarApprovedNotification($surat)));

        return $surat;
    }

    public function reject(SuratKeluar $surat, User $approver, string $reason): SuratKeluar
    {
        $affected = SuratKeluar::whereKey($surat->getKey())
            ->where('status', StatusSuratKeluarEnum::MENUNGGU_ACC)
            ->update([
                'status' => StatusSuratKeluarEnum::DITOLAK,
                'approved_by' => $approver->id,
                'approved_at' => now(),
                'rejection_reason' => $reason,
            ]);

        if ($affected === 0) {
            throw ValidationException::withMessages(['status' => 'Surat sudah diproses atau statusnya berubah. Muat ulang halaman.']);
        }

        $surat->refresh();

        DB::afterCommit(fn () => $surat->createdBy?->notify(new SuratKeluarRejectedNotification($surat)));

        return $surat;
    }

    private function sanitizeFileName(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name) === '' ? 'file' : trim($name);

        return mb_substr($name, 0, 100);
    }

    /**
     * Nomor surat memakai segmen no urut sebelum bulan romawi (contoh: .../001/VIII/2026).
     * Ambil segmen tepat sebelum bulan romawi agar kode unit/kode surat 3 digit tidak salah baca.
     */
    private function extractNoUrut(string $nomorSurat): int
    {
        if (preg_match('#/(\d+)/(?:I|II|III|IV|V|VI|VII|VIII|IX|X|XI|XII)/\d{4}$#', $nomorSurat, $matches)) {
            return (int) $matches[1];
        }

        return 1;
    }
}
