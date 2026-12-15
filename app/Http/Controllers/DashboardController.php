<?php

namespace App\Http\Controllers;

use App\Enums\HelpdeskStatusEnum;
use App\Enums\RoleEnum;
use App\Enums\StatusDisposisiEnum;
use App\Models\Disposisi;
use App\Models\HelpdeskTicket;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $activeYear = session('active_year', now()->year);

        $helpdeskBase = HelpdeskTicket::query()
            ->when(! $user->canHandleHelpdesk(), fn ($q) => $q->where('pelapor_id', $user->id));

        $stats = [
            // Superadmin/Admin TU see all units (consistent with Rekap); others scoped to own unit.
            'surat_masuk' => SuratMasuk::where('tahun', $activeYear)
                ->when(! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU), fn ($q) => $q->where('unit_penerima_id', $user->unit_id))
                ->count(),
            'surat_keluar' => SuratKeluar::where('tahun', $activeYear)
                ->when(! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU), fn ($q) => $q->where('unit_pembuat_id', $user->unit_id))
                ->count(),
            'disposisi_pending' => Disposisi::where('kepada_user_id', $user->id)
                ->where('status', StatusDisposisiEnum::PENDING)
                ->count(),
            'helpdesk_baru' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::BARU)->count(),
            'helpdesk_diproses' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::DIPROSES)->count(),
            'helpdesk_selesai' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::SELESAI)->count(),
        ];

        $recentSuratMasuk = SuratMasuk::with(['unitPenerima', 'indeks'])
            ->where('tahun', $activeYear)
            ->when(! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU), fn ($q) => $q->where('unit_penerima_id', $user->unit_id))
            ->latest('tanggal_terima')
            ->limit(5)
            ->get();

        $recentHelpdesk = HelpdeskTicket::with(['unit', 'handler'])
            ->when(! $user->canHandleHelpdesk(), fn ($q) => $q->where('pelapor_id', $user->id))
            ->latest()
            ->limit(5)
            ->get();

        return Inertia::render('Dashboard', [
            'stats' => $stats,
            'recentSuratMasuk' => $recentSuratMasuk,
            'recentHelpdesk' => $recentHelpdesk,
            'activeYear' => $activeYear,
        ]);
    }
}
