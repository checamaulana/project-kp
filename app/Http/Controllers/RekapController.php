<?php

namespace App\Http\Controllers;

use App\Enums\RoleEnum;
use App\Models\Disposisi;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class RekapController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Rekap/Index');
    }

    public function suratMasuk(Request $request): Response
    {
        $user = $request->user();

        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);
        $perPage = (int) $request->input('per_page', 50);

        $query = SuratMasuk::with(['unitPenerima', 'indeks'])
            ->where('tahun', $tahun)
            ->latest('tanggal_terima');

        if (! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $query->where('unit_penerima_id', $user->unit_id);
        }

        $data = $query->paginate($perPage)->withQueryString();

        return Inertia::render('Rekap/SuratMasuk', [
            'data' => $data,
            'filters' => $request->only(['tahun', 'per_page']),
        ]);
    }

    public function suratKeluar(Request $request): Response
    {
        $user = $request->user();

        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);
        $perPage = (int) $request->input('per_page', 50);

        $query = SuratKeluar::with(['kodeSurat', 'indeks', 'unitPembuat', 'createdBy'])
            ->where('tahun', $tahun)
            ->latest('tanggal_surat');

        if (! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $query->where('unit_pembuat_id', $user->unit_id);
        }

        $data = $query->paginate($perPage)->withQueryString();

        return Inertia::render('Rekap/SuratKeluar', [
            'data' => $data,
            'filters' => $request->only(['tahun', 'per_page']),
        ]);
    }

    public function disposisi(Request $request): Response
    {
        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'status' => ['nullable', 'in:pending,selesai'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);
        $perPage = (int) $request->input('per_page', 50);

        $data = $this->disposisiQuery($request, $tahun)
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->input('status')))
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Rekap/Disposisi', [
            'data' => $data,
            'filters' => $request->only(['tahun', 'status', 'per_page']),
        ]);
    }

    public function exportDisposisi(Request $request): BinaryFileResponse
    {
        $this->authorizeExport($request);

        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
            'status' => ['nullable', 'in:pending,selesai'],
        ]);

        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);

        $data = $this->disposisiQuery($request, $tahun)
            ->when($request->filled('status'), fn (Builder $query) => $query->where('status', $request->input('status')))
            ->get();

        $filename = 'rekap-disposisi-'.preg_replace('/[^0-9]/', '', (string) $tahun).'.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\DisposisiExport($data),
            $filename
        );
    }

    public function exportSuratMasuk(Request $request): BinaryFileResponse
    {
        $this->authorizeExport($request);

        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $user = $request->user();
        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);

        $query = SuratMasuk::with(['unitPenerima', 'indeks'])->where('tahun', $tahun);
        if (! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $query->where('unit_penerima_id', $user->unit_id);
        }

        $data = $query->get();
        $filename = 'rekap-surat-masuk-'.preg_replace('/[^0-9]/', '', (string) $tahun).'.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\SuratMasukExport($data),
            $filename
        );
    }

    public function exportSuratKeluar(Request $request): BinaryFileResponse
    {
        $this->authorizeExport($request);

        $request->validate([
            'tahun' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $user = $request->user();
        $tahun = $request->filled('tahun') ? $request->integer('tahun') : (int) session('active_year', now()->year);

        $query = SuratKeluar::with(['kodeSurat', 'indeks', 'unitPembuat'])->where('tahun', $tahun);
        if (! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $query->where('unit_pembuat_id', $user->unit_id);
        }

        $data = $query->get();
        $filename = 'rekap-surat-keluar-'.preg_replace('/[^0-9]/', '', (string) $tahun).'.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\SuratKeluarExport($data),
            $filename
        );
    }

    private function disposisiQuery(Request $request, int $tahun): Builder
    {
        $user = $request->user();

        $query = Disposisi::query()
            ->with(['suratMasuk', 'dariUser', 'kepadaUser', 'kepadaUnit'])
            ->whereHas('suratMasuk', fn (Builder $query) => $query->where('tahun', $tahun))
            ->latest();

        if (! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU)) {
            $query->where(fn (Builder $query) => $query
                ->where('dari_user_id', $user->id)
                ->orWhere('kepada_user_id', $user->id)
                ->orWhere('kepada_unit_id', $user->unit_id));
        }

        return $query;
    }

    private function authorizeExport(Request $request): void
    {
        abort_unless(
            $request->user()->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU, RoleEnum::KEPALA_UNIT),
            403,
            'Anda tidak memiliki akses untuk export rekap.'
        );
    }
}
