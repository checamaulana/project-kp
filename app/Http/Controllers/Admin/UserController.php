<?php

namespace App\Http\Controllers\Admin;

use App\Enums\RoleEnum;
use App\Enums\StatusUserEnum;
use App\Http\Controllers\Controller;
use App\Models\Unit;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $query = User::with('unit');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        $users = $query->latest()->paginate(25)->withQueryString();
        $pendingCount = User::where('status', StatusUserEnum::PENDING)->count();

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'filters' => $request->only(['search']),
            'pendingCount' => $pendingCount,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('Admin/Users/Create', [
            'units' => Unit::active()->get(['id', 'nama', 'kode']),
            'roles' => RoleEnum::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:100', 'unique:users,username', 'regex:/^[a-zA-Z0-9._-]+$/'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)],
            'unit_id' => ['required', 'exists:units,id'],
            'role' => ['required', 'in:'.implode(',', RoleEnum::values())],
        ]);

        User::create([
            'name' => $data['name'],
            'username' => $data['username'],
            'email' => $data['email'],
            'password' => $data['password'],
            'unit_id' => $data['unit_id'],
            'role' => $data['role'],
            'status' => StatusUserEnum::ACTIVE,
        ]);

        return redirect()->route('admin.users.index')->with('success', 'User berhasil dibuat.');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('Admin/Users/Edit', [
            'user' => $user->load('unit'),
            'units' => Unit::active()->get(['id', 'nama', 'kode']),
            'roles' => RoleEnum::options(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'min:3', 'max:100', 'unique:users,username,'.$user->id, 'regex:/^[a-zA-Z0-9._-]+$/'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,'.$user->id],
            'unit_id' => ['required', 'exists:units,id'],
            'role' => ['required', 'in:'.implode(',', RoleEnum::values())],
            'status' => ['required', 'in:'.StatusUserEnum::ACTIVE->value.','.StatusUserEnum::REJECTED->value],
        ]);

        if ($user->id === auth()->id() && ($data['role'] !== RoleEnum::SUPERADMIN->value || $data['status'] !== StatusUserEnum::ACTIVE->value)) {
            return back()->with('error', 'Tidak bisa menurunkan role atau menonaktifkan akun sendiri.');
        }

        if ($user->role === RoleEnum::SUPERADMIN && $data['role'] !== RoleEnum::SUPERADMIN->value && User::where('role', RoleEnum::SUPERADMIN)->count() <= 1) {
            return back()->with('error', 'Tidak bisa mengubah role superadmin terakhir.');
        }

        $user->update($data);

        return back()->with('success', 'User diperbarui.');
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'Tidak bisa menghapus akun sendiri.');
        }
        if ($user->role === RoleEnum::SUPERADMIN && User::where('role', RoleEnum::SUPERADMIN)->count() <= 1) {
            return back()->with('error', 'Tidak bisa menghapus superadmin terakhir.');
        }
        $user->delete();

        return back()->with('success', 'User dihapus.');
    }

    public function pending(Request $request): Response
    {
        $users = User::with('unit')
            ->where('status', StatusUserEnum::PENDING)
            ->latest()
            ->paginate(25);

        return Inertia::render('Admin/Users/Pending', [
            'users' => $users,
        ]);
    }

    public function approve(Request $request, User $user): RedirectResponse
    {
        if (! $user->isPending()) {
            return back()->with('error', 'Hanya user berstatus menunggu yang bisa disetujui.');
        }

        $request->validate([
            'role' => ['required', 'in:'.implode(',', RoleEnum::values())],
        ]);

        if (! $user->unit_id || ! Unit::where('id', $user->unit_id)->where('is_active', true)->exists()) {
            return back()->with('error', 'Unit user tidak valid atau sudah nonaktif.');
        }

        $before = $user->only(['status', 'role', 'unit_id']);

        $user->update([
            'status' => StatusUserEnum::ACTIVE,
            'role' => $request->input('role'),
        ]);

        AuditLogger::log('user.approve', $user, $before, $user->fresh()?->only(['status', 'role', 'unit_id']));

        return back()->with('success', 'User disetujui.');
    }

    public function reject(User $user): RedirectResponse
    {
        if (! $user->isPending()) {
            return back()->with('error', 'Hanya user berstatus menunggu yang bisa ditolak.');
        }

        $before = $user->only(['status']);

        $user->update(['status' => StatusUserEnum::REJECTED]);

        AuditLogger::log('user.reject', $user, $before, $user->fresh()?->only(['status']));

        return back()->with('success', 'User ditolak.');
    }
}
