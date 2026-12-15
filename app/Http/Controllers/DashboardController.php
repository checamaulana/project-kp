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

        $suratMasukBase = SuratMasuk::query()->visibleTo($user);

        $stats = [
            // Superadmin/Admin TU see all units (consistent with Rekap); others scoped to own unit
            // plus surat yang didisposisikan ke user/unitnya.
            'surat_masuk' => (clone $suratMasukBase)
                ->where('tahun', $activeYear)
                ->count(),
            'surat_keluar' => SuratKeluar::where('tahun', $activeYear)
                ->when(! $user->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU), fn ($q) => $q->where('unit_pembuat_id', $user->unit_id))
                ->count(),
            'disposisi_pending' => Disposisi::where('status', StatusDisposisiEnum::PENDING)
                ->where(function ($query) use ($user): void {
                    $query->where('kepada_user_id', $user->id);

                    if ($user->unit_id !== null) {
                        $query->orWhere(function ($query) use ($user): void {
                            $query->whereNotNull('kepada_unit_id')->where('kepada_unit_id', $user->unit_id);
                        });
                    }
                })
                ->whereHas('suratMasuk', fn ($query) => $query->where('tahun', $activeYear))
                ->count(),
            'helpdesk_baru' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::BARU)->count(),
            'helpdesk_diproses' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::DIPROSES)->count(),
            'helpdesk_selesai' => (clone $helpdeskBase)->where('status', HelpdeskStatusEnum::SELESAI)->count(),
        ];

        $recentSuratMasuk = (clone $suratMasukBase)
            ->with(['unitPenerima', 'indeks'])
            ->where('tahun', $activeYear)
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
