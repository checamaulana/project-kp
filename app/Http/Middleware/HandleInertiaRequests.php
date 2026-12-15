<?php

namespace App\Http\Middleware;

use App\Enums\RoleEnum;
use App\Models\SuratKeluar;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
                'can' => [
                    'manage_users' => $user?->canManageUsers() ?? false,
                    'create_surat_keluar' => $user?->can('create', SuratKeluar::class) ?? false,
                    'delete_surat' => $user?->canDeleteSurat() ?? false,
                    'export_rekap' => $user?->hasAnyRole(RoleEnum::SUPERADMIN, RoleEnum::ADMIN_TU, RoleEnum::KEPALA_UNIT) ?? false,
                ],
            ],
            'active_year' => $request->session()->get('active_year', now()->year),
            'unread_notifications_count' => fn () => $request->user()?->unreadNotifications()->count() ?? 0,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}
