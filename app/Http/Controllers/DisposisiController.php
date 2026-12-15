<?php

namespace App\Http\Controllers;

use App\Http\Requests\DisposisiStoreRequest;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Services\DisposisiService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DisposisiController extends Controller
{
    public function __construct(
        private readonly DisposisiService $service,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();

        $request->validate([
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $perPage = (int) $request->input('per_page', 25);

        $disposisis = Disposisi::with(['suratMasuk', 'dariUser', 'kepadaUser', 'kepadaUnit'])
            ->where(fn ($q) => $q
                ->where('kepada_user_id', $user->id)
                ->orWhere('kepada_unit_id', $user->unit_id))
            ->latest()
            ->paginate($perPage)
            ->withQueryString();

        return Inertia::render('Disposisi/Index', [
            'disposisis' => $disposisis,
            'filters' => $request->only(['per_page']),
        ]);
    }

    public function show(Disposisi $disposisi): Response
    {
        $this->authorize('view', $disposisi->suratMasuk);

        $disposisi->load(['suratMasuk', 'dariUser', 'kepadaUser', 'kepadaUnit']);

        return Inertia::render('Disposisi/Show', [
            'disposisi' => $disposisi,
        ]);
    }

    public function store(DisposisiStoreRequest $request, SuratMasuk $suratMasuk): RedirectResponse
    {
        $this->authorize('view', $suratMasuk);

        try {
            $this->service->create(
                $suratMasuk,
                $request->user(),
                $request->validated()
            );
        } catch (\RuntimeException $e) {
            return back()->withErrors(['isi' => $e->getMessage()]);
        }

        return back()->with('success', 'Disposisi berhasil disimpan.');
    }
}
