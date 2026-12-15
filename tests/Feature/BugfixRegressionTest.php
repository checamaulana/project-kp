<?php

use App\Enums\HelpdeskStatusEnum;
use App\Enums\RoleEnum;
use App\Enums\StatusSuratKeluarEnum;
use App\Enums\StatusSuratMasukEnum;
use App\Enums\StatusUserEnum;
use App\Models\HelpdeskTicket;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\Unit;
use App\Models\User;
use App\Services\HelpdeskService;
use App\Services\SuratKeluarService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

function adminUser(): User
{
    return User::factory()->create([
        'role' => RoleEnum::SUPERADMIN,
        'status' => StatusUserEnum::ACTIVE,
    ]);
}

it('menampilkan daftar dan rincian surat keluar (relasi createdBy/approvedBy)', function () {
    $admin = adminUser();

    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);

    $this->actingAs($admin)->get('/surat-keluar')->assertSuccessful();
    $this->actingAs($admin)->get("/surat-keluar/{$surat->id}")->assertSuccessful();
});

it('policy surat keluar memakai isEditable/isApprovable', function () {
    $admin = adminUser();

    $draft = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);
    expect($draft->isEditable())->toBeTrue();
    expect($draft->isApprovable())->toBeFalse();

    $menunggu = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::MENUNGGU_ACC,
    ]);
    expect($menunggu->isEditable())->toBeFalse();
    expect($menunggu->isApprovable())->toBeTrue();

    $this->assertTrue($admin->can('update', $draft));
    $this->assertTrue($admin->can('approve', $menunggu));
    $this->assertFalse($admin->can('approve', $draft));
});

it('service menolak approve/reject surat yang tidak menunggu ACC', function () {
    $admin = adminUser();
    $service = app(SuratKeluarService::class);

    $draft = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);

    expect(fn () => $service->approve($draft, $admin))->toThrow(ValidationException::class);
    expect(fn () => $service->reject($draft, $admin, 'alasan'))->toThrow(ValidationException::class);
});

it('ganti password profil berfungsi', function () {
    $admin = adminUser();

    $this->actingAs($admin)->put('/profile/password', [
        'current_password' => 'password',
        'password' => 'password-baru-123',
        'password_confirmation' => 'password-baru-123',
    ])->assertRedirect();

    expect(Hash::check('password-baru-123', $admin->fresh()->password))->toBeTrue();
});

it('disposisi bisa dibuat tanpa surat_masuk_id di body', function () {
    $admin = adminUser();
    $tujuan = User::factory()->create(['status' => StatusUserEnum::ACTIVE]);

    $surat = SuratMasuk::factory()->create([
        'unit_penerima_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => \App\Enums\StatusSuratMasukEnum::AKTIF,
    ]);

    $this->actingAs($admin)->post("/surat-masuk/{$surat->id}/disposisi", [
        'aksi' => 'di_disposisi',
        'kepada_user_id' => $tujuan->id,
        'isi' => 'Mohon ditindaklanjuti segera.',
    ])->assertRedirect();

    expect($surat->disposisis()->count())->toBe(1);
});

it('restore surat masuk terhapus memakai policy instance', function () {
    $admin = adminUser();

    $surat = SuratMasuk::factory()->create([
        'unit_penerima_id' => $admin->unit_id,
        'created_by' => $admin->id,
    ]);
    $surat->delete();

    $this->actingAs($admin)->post("/surat-masuk/{$surat->id}/restore")->assertRedirect();
    expect(SuratMasuk::find($surat->id))->not->toBeNull();
});

it('helpdesk menolak transisi status yang tidak valid', function () {
    $admin = adminUser();
    $service = app(HelpdeskService::class);
    $unit = Unit::factory()->create();

    $ticket = HelpdeskTicket::create([
        'kode_tiket' => '#0001',
        'nama_pelapor' => 'Pelapor',
        'unit_id' => $unit->id,
        'kategori' => 'hardware',
        'jenis_permintaan' => 'perbaikan',
        'deskripsi' => 'Komputer mati total.',
        'pelapor_id' => $admin->id,
        'status' => HelpdeskStatusEnum::BARU,
    ]);

    expect(fn () => $service->selesaikan($ticket, $admin, 'solusi'))->toThrow(RuntimeException::class);

    $service->proses($ticket->fresh(), $admin, 'dikerjakan');
    expect(fn () => $service->proses($ticket->fresh(), $admin))->toThrow(RuntimeException::class);
});

it('toggle tahun menyimpan session', function () {
    $admin = adminUser();

    $this->actingAs($admin)->post('/session/set-year', ['year' => 2024])->assertRedirect();
    expect(session('active_year'))->toBe(2024);
});

it('approve/reject user hanya untuk status pending', function () {
    $admin = adminUser();
    $aktif = User::factory()->create(['status' => StatusUserEnum::ACTIVE]);

    $this->actingAs($admin)->post("/admin/users/{$aktif->id}/approve", ['role' => 'staf'])->assertRedirect();
    expect($aktif->fresh()->status)->toBe(StatusUserEnum::ACTIVE);

    $this->actingAs($admin)->post("/admin/users/{$aktif->id}/reject")->assertRedirect();
    expect($aktif->fresh()->status)->toBe(StatusUserEnum::ACTIVE);
});

it('halaman lupa password bisa diakses guest', function () {
    $this->get('/forgot-password')->assertSuccessful();
    $this->get('/reset-password/token-contoh')->assertSuccessful();
});

it('non-owner tidak bisa update surat keluar orang lain', function () {
    $admin = adminUser();
    $other = User::factory()->create(['status' => StatusUserEnum::ACTIVE]);
    assert($other instanceof User);

    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);

    $this->actingAs($other)->put("/surat-keluar/{$surat->id}", [
        'kode_surat_id' => $surat->kode_surat_id,
        'indeks_id' => $surat->indeks_id,
        'unit_pembuat_id' => $other->unit_id,
        'tanggal_surat' => now()->format('Y-m-d'),
        'kepada' => 'X',
        'perihal' => 'Y',
        'penanda_tangan' => 'Z',
    ])->assertForbidden();
});

it('surat ditolak bisa disubmit ulang dan alasan dibersihkan', function () {
    $admin = adminUser();
    $service = app(SuratKeluarService::class);

    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $admin->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DITOLAK,
        'rejection_reason' => 'kurang lengkap',
    ]);

    $service->submitForApproval($surat->fresh());

    expect($surat->fresh()->status)->toBe(StatusSuratKeluarEnum::MENUNGGU_ACC);
    expect($surat->fresh()->rejection_reason)->toBeNull();
});

it('login akun non-aktif memakai pesan generik tanpa enumerasi', function () {
    $pending = User::factory()->create(['status' => StatusUserEnum::PENDING]);

    $this->post('/login', [
        'username' => $pending->username,
        'password' => 'password',
    ])->assertSessionHasErrors(['username' => 'Username atau password salah.']);
});

it('unit_pembuat_id dipaksa ke unit sendiri untuk non-admin', function () {
    $unitA = Unit::factory()->create();
    $unitB = Unit::factory()->create();
    $staf = User::factory()->create([
        'unit_id' => $unitA->id,
        'role' => RoleEnum::KEPALA_UNIT,
        'status' => StatusUserEnum::ACTIVE,
    ]);
    assert($staf instanceof User);
    $kode = \App\Models\KodeSurat::factory()->create();
    $indeks = \App\Models\Indeks::factory()->create(['kode' => 'UM']);

    $this->actingAs($staf)->post('/surat-keluar', [
        'kode_surat_id' => $kode->id,
        'indeks_id' => $indeks->id,
        'unit_pembuat_id' => $unitB->id,
        'tanggal_surat' => now()->format('Y-m-d'),
        'kepada' => 'Tujuan',
        'perihal' => 'Perihal',
        'penanda_tangan' => 'Rektor',
    ])->assertRedirect();

    expect(SuratKeluar::latest('id')->first()->unit_pembuat_id)->toBe($unitA->id);
});

it('tiket selesai bisa ditutup, tutup ganda ditolak', function () {
    $admin = adminUser();
    $service = app(HelpdeskService::class);
    $unit = Unit::factory()->create();

    $ticket = HelpdeskTicket::create([
        'kode_tiket' => '#'.now()->year.'-9998',
        'nama_pelapor' => 'Pelapor',
        'unit_id' => $unit->id,
        'kategori' => 'hardware',
        'jenis_permintaan' => 'perbaikan',
        'deskripsi' => 'Komputer mati total.',
        'pelapor_id' => $admin->id,
        'status' => HelpdeskStatusEnum::SELESAI,
    ]);

    $service->tutup($ticket->fresh(), $admin, 'arsip');

    expect($ticket->fresh()->status)->toBe(HelpdeskStatusEnum::DITUTUP);
    expect(fn () => $service->tutup($ticket->fresh(), $admin))->toThrow(RuntimeException::class);
});

it('kode tiket baru memuat tahun berjalan', function () {
    $admin = adminUser();
    $service = app(HelpdeskService::class);
    $unit = Unit::factory()->create();

    $ticket = $service->create([
        'nama_pelapor' => 'Pelapor',
        'unit_id' => $unit->id,
        'kategori' => 'hardware',
        'jenis_permintaan' => 'perbaikan',
        'deskripsi' => 'Layar blank total.',
    ], null, $admin);

    expect($ticket->kode_tiket)->toStartWith('#'.now()->year.'-');
});

it('handler non-aktif tidak bisa memproses tiket', function () {
    $suspended = User::factory()->create([
        'role' => RoleEnum::ADMIN_TU,
        'status' => StatusUserEnum::REJECTED,
    ]);
    $unit = Unit::factory()->create();
    $reporter = User::factory()->create(['status' => StatusUserEnum::ACTIVE]);

    $ticket = HelpdeskTicket::create([
        'kode_tiket' => '#'.now()->year.'-9997',
        'nama_pelapor' => 'Pelapor',
        'unit_id' => $unit->id,
        'kategori' => 'hardware',
        'jenis_permintaan' => 'perbaikan',
        'deskripsi' => 'Printer macet total.',
        'pelapor_id' => $reporter->id,
        'status' => HelpdeskStatusEnum::BARU,
    ]);

    expect($suspended->can('proses', $ticket))->toBeFalse();
});

it('membagikan kemampuan UI sesuai hak akses backend', function () {
    $staf = User::factory()->create([
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
    ]);

    $this->actingAs($staf)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('auth.can.manage_users', false)
        ->where('auth.can.create_surat_keluar', false)
        ->where('auth.can.delete_surat', false)
        ->where('auth.can.export_rekap', false)
    );
});

it('menandai izin ubah/hapus surat masuk per baris', function () {
    $staf = User::factory()->create([
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
    ]);
    $surat = SuratMasuk::factory()->create([
        'unit_penerima_id' => $staf->unit_id,
        'created_by' => $staf->id,
        'status' => StatusSuratMasukEnum::AKTIF,
    ]);

    $this->actingAs($staf)->get('/surat-masuk')->assertInertia(fn (Assert $page) => $page
        ->where('suratMasuks.data.0.id', $surat->id)
        ->where('suratMasuks.data.0.can.update', true)
        ->where('suratMasuks.data.0.can.delete', false)
    );
});

it('menyembunyikan aksi ubah surat keluar untuk staf', function () {
    $admin = adminUser();
    $staf = User::factory()->create([
        'unit_id' => $admin->unit_id,
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
    ]);
    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $staf->unit_id,
        'created_by' => $admin->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);

    $this->actingAs($staf)->get("/surat-keluar/{$surat->id}")->assertInertia(fn (Assert $page) => $page
        ->where('canUpdate', false)
        ->where('canApprove', false)
    );
});

it('menolak export rekap untuk staf', function () {
    $staf = User::factory()->create([
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
    ]);

    $this->actingAs($staf)->get('/rekap/surat-masuk/export')->assertForbidden();
    $this->actingAs($staf)->get('/rekap/surat-keluar/export')->assertForbidden();
});
