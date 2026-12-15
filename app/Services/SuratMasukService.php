<?php

namespace App\Services;

use App\Enums\StatusSuratMasukEnum;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SuratMasukService
{
    public function create(array $data, ?UploadedFile $file, int $userId): SuratMasuk
    {
        $attempts = 0;

        do {
            try {
                return DB::transaction(function () use ($data, $file, $userId) {
                    $tahun = (int) (session('active_year') ?? now()->year);

                    $lastNo = SuratMasuk::withTrashed()->where('tahun', $tahun)->lockForUpdate()->max('no_urut');
                    $noUrut = ($lastNo ?? 0) + 1;

                    $filePath = null;
                    $fileName = null;
                    if ($file) {
                        $fileName = $this->sanitizeFileName($file->getClientOriginalName());
                        $fileHash = $file->hashName();
                        $filePath = $file->storeAs("surat/{$tahun}", $fileHash, 'local');
                    }

                    return SuratMasuk::create([
                        'no_urut' => $noUrut,
                        'tahun' => $tahun,
                        'tanggal_terima' => $data['tanggal_terima'],
                        'tanggal_surat' => $data['tanggal_surat'],
                        'nomor_surat' => $data['nomor_surat'],
                        'pengirim' => $data['pengirim'],
                        'perihal' => $data['perihal'],
                        'keterangan' => $data['keterangan'] ?? null,
                        'indeks_id' => $data['indeks_id'] ?? null,
                        'file_path' => $filePath,
                        'file_name' => $fileName,
                        'unit_penerima_id' => $data['unit_penerima_id'],
                        'created_by' => $userId,
                        'status' => StatusSuratMasukEnum::AKTIF,
                    ]);
                });
            } catch (QueryException $e) {
                $attempts++;
                if ($attempts >= 3 || $e->getCode() !== '23000') {
                    throw $e;
                }
            }
        } while ($attempts < 3);

        throw ValidationException::withMessages(['nomor_surat' => 'Gagal menyimpan surat karena bentrok nomor urut. Silakan coba lagi.']);
    }

    public function update(SuratMasuk $surat, array $data, ?UploadedFile $file, int $userId): SuratMasuk
    {
        $oldPath = $surat->file_path;
        $newPath = null;

        if ($file) {
            $data['file_name'] = $this->sanitizeFileName($file->getClientOriginalName());
            $newPath = $file->storeAs("surat/{$surat->tahun}", $file->hashName(), 'local');
            $data['file_path'] = $newPath;
        }

        $data['updated_by'] = $userId;

        DB::transaction(function () use ($surat, $data) {
            $surat->update($data);
        });

        if ($newPath && $oldPath && $oldPath !== $newPath && Storage::disk('local')->exists($oldPath)) {
            Storage::disk('local')->delete($oldPath);
        }

        return $surat->refresh();
    }

    public function delete(SuratMasuk $surat): bool
    {
        return $surat->delete();
    }

    public function restore(int $id): SuratMasuk
    {
        $surat = SuratMasuk::onlyTrashed()->findOrFail($id);
        $surat->restore();

        return $surat;
    }

    public function purgeOldTrashed(): int
    {
        $threshold = now()->subDays(30);
        $purged = 0;

        SuratMasuk::onlyTrashed()->where('deleted_at', '<', $threshold)->chunkById(100, function ($trashed) use (&$purged) {
            foreach ($trashed as $surat) {
                $filePath = $surat->file_path;
                $surat->forceDelete();
                if ($filePath && Storage::disk('local')->exists($filePath)) {
                    Storage::disk('local')->delete($filePath);
                }
                $purged++;
            }
        });

        SuratKeluar::onlyTrashed()->where('deleted_at', '<', $threshold)->chunkById(100, function ($trashed) use (&$purged) {
            foreach ($trashed as $surat) {
                $filePath = $surat->file_path;
                $surat->forceDelete();
                if ($filePath && Storage::disk('local')->exists($filePath)) {
                    Storage::disk('local')->delete($filePath);
                }
                $purged++;
            }
        });

        return $purged;
    }

    private function sanitizeFileName(string $name): string
    {
        $name = basename($name);
        $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
        $name = trim($name) === '' ? 'file' : trim($name);

        return mb_substr($name, 0, 100);
    }
}
