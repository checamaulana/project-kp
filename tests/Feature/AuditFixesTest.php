<?php

use App\Enums\RoleEnum;
use App\Enums\StatusDisposisiEnum;
use App\Enums\StatusSuratKeluarEnum;
use App\Enums\StatusSuratMasukEnum;
use App\Enums\StatusUserEnum;
use App\Models\AuditLog;
use App\Models\Disposisi;
use App\Models\Indeks;
use App\Models\KodeSurat;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Models\Unit;
use App\Models\User;
use App\Notifications\DisposisiBaruNotification;
use App\Notifications\SuratKeluarMenungguAccNotification;
use App\Notifications\UserMenungguApprovalNotification;
use App\Services\DisposisiService;
use App\Services\SuratKeluarService;
use App\Services\SuratMasukService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

function auditSuperadmin(): User
{
    return User::factory()->create([
        'role' => RoleEnum::SUPERADMIN,
        'status' => StatusUserEnum::ACTIVE,
    ]);
}

function auditSuratKeluarPayload(SuratKeluar $surat, int $unitId): array
{
    return [
        'kode_surat_id' => $surat->kode_surat_id,
        'indeks_id' => $surat->indeks_id,
        'unit_pembuat_id' => $unitId,
        'tanggal_surat' => $surat->tanggal_surat->toDateString(),
        'kepada' => $surat->kepada,
        'perihal' => $surat->perihal,
        'penanda_tangan' => $surat->penanda_tangan,
        'kode_turunan' => null,
    ];
}

it('mengizinkan penerima disposisi lintas unit melihat surat dan daftarnya', function () {
    $unitA = Unit::factory()->create();
    $unitB = Unit::factory()->create();
    $unitC = Unit::factory()->create();

    $pengirim = User::factory()->create(['unit_id' => $unitA->id]);
    $penerima = User::factory()->create(['unit_id' => $unitB->id]);
    $asing = User::factory()->create(['unit_id' => $unitC->id]);

    $surat = SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $unitA->id,
    ]);

    Disposisi::factory()->create([
        'surat_masuk_id' => $surat->id,
        'dari_user_id' => $pengirim->id,
        'kepada_user_id' => $penerima->id,
    ]);

    $this->actingAs($penerima)->get("/surat-masuk/{$surat->id}")->assertSuccessful();

    $this->actingAs($penerima)->get('/surat-masuk')->assertInertia(fn (Assert $page) => $page
        ->where('suratMasuks.data.0.id', $surat->id)
    );

    $this->actingAs($asing)->get("/surat-masuk/{$surat->id}")->assertForbidden();
});

it('menandai disposisi induk selesai saat diteruskan', function () {
    Notification::fake();

    $unit = Unit::factory()->create();
    $pengirim = User::factory()->create(['unit_id' => $unit->id]);
    $penerima = User::factory()->create(['unit_id' => $unit->id]);
    $tujuan = User::factory()->create(['unit_id' => $unit->id]);

    $surat = SuratMasuk::factory()->create([
        'unit_penerima_id' => $unit->id,
        'status' => StatusSuratMasukEnum::AKTIF,
    ]);

    $service = app(DisposisiService::class);

    $pertama = $service->create($surat, $pengirim, [
        'aksi' => 'di_disposisi',
        'kepada_user_id' => $penerima->id,
        'isi' => 'Mohon ditindaklanjuti.',
    ]);

    $service->create($surat->fresh(), $penerima, [
        'aksi' => 'di_disposisi',
        'kepada_user_id' => $tujuan->id,
        'isi' => 'Diteruskan ke bagian terkait.',
    ]);

    expect($pertama->fresh()->status)->toBe(StatusDisposisiEnum::SELESAI);
    expect($pertama->fresh()->selesai_at)->not->toBeNull();
});

it('mengirim notifikasi disposisi ke seluruh user aktif unit tujuan dan menghitung dashboard', function () {
    Notification::fake();

    $unitAsal = Unit::factory()->create();
    $unitTujuan = Unit::factory()->create();

    $pengirim = User::factory()->create(['unit_id' => $unitAsal->id]);
    $aktifSatu = User::factory()->create(['unit_id' => $unitTujuan->id, 'status' => StatusUserEnum::ACTIVE]);
    $aktifDua = User::factory()->create(['unit_id' => $unitTujuan->id, 'status' => StatusUserEnum::ACTIVE]);
    $nonaktif = User::factory()->create(['unit_id' => $unitTujuan->id, 'status' => StatusUserEnum::PENDING]);

    $surat = SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $unitAsal->id,
        'status' => StatusSuratMasukEnum::AKTIF,
    ]);

    app(DisposisiService::class)->create($surat, $pengirim, [
        'aksi' => 'di_disposisi',
        'kepada_unit_id' => $unitTujuan->id,
        'isi' => 'Diteruskan ke unit tujuan.',
    ]);

    Notification::assertSentTo([$aktifSatu, $aktifDua], DisposisiBaruNotification::class);
    Notification::assertNotSentTo([$nonaktif, $pengirim], DisposisiBaruNotification::class);

    $this->actingAs($aktifSatu)->get('/dashboard')->assertInertia(fn (Assert $page) => $page
        ->where('stats.disposisi_pending', 1)
        ->where('stats.surat_masuk', 1)
    );
});

it('memakai tahun aktif session saat membuat surat dan memfilter daftar', function () {
    Storage::fake('local');

    $unit = Unit::factory()->create();
    $user = User::factory()->create(['unit_id' => $unit->id]);

    session(['active_year' => 2024]);

    $surat2024 = SuratMasuk::factory()->create([
        'tahun' => 2024,
        'tanggal_terima' => '2024-01-05',
        'unit_penerima_id' => $unit->id,
    ]);
    SuratMasuk::factory()->create([
        'tahun' => 2026,
        'tanggal_terima' => '2026-01-05',
        'unit_penerima_id' => $unit->id,
    ]);

    $baru = app(SuratMasukService::class)->create([
        'tanggal_terima' => '2024-03-10',
        'tanggal_surat' => '2024-03-09',
        'nomor_surat' => 'SM/2024/001',
        'pengirim' => 'Pengirim',
        'perihal' => 'Perihal',
        'unit_penerima_id' => $unit->id,
    ], UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'), $user->id);

    expect($baru->tahun)->toBe(2024);

    $this->actingAs($user)->get('/surat-masuk')->assertInertia(fn (Assert $page) => $page
        ->where('suratMasuks.data.0.id', $baru->id)
        ->where('suratMasuks.total', 2)
    );

    session(['active_year' => 2026]);

    $keluar = app(SuratKeluarService::class)->create([
        'kode_surat_id' => KodeSurat::factory()->create()->id,
        'indeks_id' => Indeks::factory()->create(['kode' => 'UM'])->id,
        'unit_pembuat_id' => $unit->id,
        'tanggal_surat' => '2026-03-10',
        'kepada' => 'Tujuan',
        'perihal' => 'Perihal',
        'penanda_tangan' => 'Rektor',
    ], null, $user);

    expect($keluar->tahun)->toBe(2026);
    expect($keluar->nomor_surat)->toEndWith('/III/2026');
});

it('tidak salah membaca kode unit tiga digit sebagai nomor urut', function () {
    $unit = Unit::factory()->create(['kode' => '123']);
    $user = User::factory()->create(['unit_id' => $unit->id]);

    $surat = app(SuratKeluarService::class)->create([
        'kode_surat_id' => KodeSurat::factory()->create(['kode' => 'UNIMUS'])->id,
        'indeks_id' => Indeks::factory()->create(['kode' => 'UM'])->id,
        'unit_pembuat_id' => $unit->id,
        'tanggal_surat' => now()->toDateString(),
        'kepada' => 'Tujuan',
        'perihal' => 'Perihal',
        'penanda_tangan' => 'Rektor',
    ], null, $user);

    expect($surat->no_urut)->toBe(1);
    expect($surat->nomor_surat)->toContain('/123/');
});

it('membuat ulang nomor surat keluar saat unit pembuat diubah', function () {
    $unitA = Unit::factory()->create(['kode' => 'AAA']);
    $unitB = Unit::factory()->create(['kode' => 'BBB']);
    $admin = auditSuperadmin();
    $service = app(SuratKeluarService::class);

    $surat = $service->create([
        'kode_surat_id' => KodeSurat::factory()->create(['kode' => 'UNIMUS'])->id,
        'indeks_id' => Indeks::factory()->create(['kode' => 'UM'])->id,
        'unit_pembuat_id' => $unitA->id,
        'tanggal_surat' => now()->toDateString(),
        'kepada' => 'Tujuan',
        'perihal' => 'Perihal',
        'penanda_tangan' => 'Rektor',
    ], null, $admin);

    expect($surat->nomor_surat)->toContain('/AAA/');

    $updated = $service->update($surat, auditSuratKeluarPayload($surat, $unitB->id), null, $admin);

    expect($updated->unit_pembuat_id)->toBe($unitB->id);
    expect($updated->nomor_surat)->toContain('/BBB/');
    expect($updated->no_urut)->toBe(1);
});

it('menolak preview nomor surat untuk staf dan memaksa unit sendiri untuk kepala unit', function () {
    $unitA = Unit::factory()->create(['kode' => 'AAA']);
    $unitB = Unit::factory()->create(['kode' => 'BBB']);
    $kode = KodeSurat::factory()->create(['kode' => 'UNIMUS']);
    $indeks = Indeks::factory()->create(['kode' => 'UM']);

    $staf = User::factory()->create(['role' => RoleEnum::STAF, 'unit_id' => $unitA->id]);

    $this->actingAs($staf)->post('/surat-keluar/preview-nomor', [
        'kode_surat_id' => $kode->id,
        'unit_pembuat_id' => $unitB->id,
        'indeks_id' => $indeks->id,
    ])->assertForbidden();

    $kepalaUnit = User::factory()->create(['role' => RoleEnum::KEPALA_UNIT, 'unit_id' => $unitA->id]);

    $response = $this->actingAs($kepalaUnit)->postJson('/surat-keluar/preview-nomor', [
        'kode_surat_id' => $kode->id,
        'unit_pembuat_id' => $unitB->id,
        'indeks_id' => $indeks->id,
        'tanggal_surat' => now()->toDateString(),
    ])->assertSuccessful();

    expect($response->json('nomor_surat'))->toContain('/AAA/')->not->toContain('/BBB/');
});

it('mengunduh lampiran surat keluar sesuai hak akses', function () {
    Storage::fake('local');

    $unit = Unit::factory()->create();
    $admin = auditSuperadmin();
    Storage::disk('local')->put('surat-keluar/2026/lampiran.pdf', 'isi-pdf');

    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $unit->id,
        'created_by' => $admin->id,
        'file_path' => 'surat-keluar/2026/lampiran.pdf',
        'file_name' => 'lampiran.pdf',
    ]);

    $this->actingAs($admin)->get("/surat-keluar/{$surat->id}/download")->assertDownload('lampiran.pdf');

    $asing = User::factory()->create(['unit_id' => Unit::factory()->create()->id]);
    $this->actingAs($asing)->get("/surat-keluar/{$surat->id}/download")->assertForbidden();

    $tanpaFile = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $unit->id,
        'file_path' => null,
        'file_name' => null,
    ]);

    $this->actingAs($admin)->get("/surat-keluar/{$tanpaFile->id}/download")->assertNotFound();
});

it('menolak hapus unit yang masih dipakai data terhapus', function () {
    $admin = auditSuperadmin();
    $unit = Unit::factory()->create();
    $surat = SuratMasuk::factory()->create(['unit_penerima_id' => $unit->id]);
    $surat->delete();

    $this->actingAs($admin)->delete("/admin/units/{$unit->id}")
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(Unit::find($unit->id))->not->toBeNull();
});

it('mengirim notifikasi pendaftaran ke superadmin', function () {
    Notification::fake();

    $admin = auditSuperadmin();
    $unit = Unit::factory()->create();

    $this->post('/register', [
        'username' => 'akunbaru',
        'name' => 'Akun Baru',
        'email' => 'akunbaru@example.com',
        'password' => 'password-kuat',
        'password_confirmation' => 'password-kuat',
        'unit_id' => $unit->id,
        'role' => RoleEnum::STAF->value,
    ])->assertRedirect('/login');

    Notification::assertSentTo($admin, UserMenungguApprovalNotification::class, fn (UserMenungguApprovalNotification $notification) => $notification->user->username === 'akunbaru');
});

it('mengirim notifikasi submit surat keluar ke rektor dan kepala unit asal', function () {
    Notification::fake();

    $unit = Unit::factory()->create();
    $kepalaUnit = User::factory()->create([
        'role' => RoleEnum::KEPALA_UNIT,
        'status' => StatusUserEnum::ACTIVE,
        'unit_id' => $unit->id,
    ]);
    $pengaju = User::factory()->create([
        'role' => RoleEnum::ADMIN_TU,
        'status' => StatusUserEnum::ACTIVE,
        'unit_id' => $unit->id,
    ]);
    $rektor = auditSuperadmin();

    $surat = SuratKeluar::factory()->create([
        'unit_pembuat_id' => $unit->id,
        'created_by' => $pengaju->id,
        'status' => StatusSuratKeluarEnum::DRAFT,
    ]);

    app(SuratKeluarService::class)->submitForApproval($surat, $pengaju);

    Notification::assertSentTo($kepalaUnit, SuratKeluarMenungguAccNotification::class);
    Notification::assertSentTo($rektor, SuratKeluarMenungguAccNotification::class);
    Notification::assertNotSentTo($pengaju, SuratKeluarMenungguAccNotification::class);
});

it('mencatat audit log user dan disposisi tanpa menyimpan password', function () {
    $admin = auditSuperadmin();
    $user = User::factory()->create();

    $userLog = AuditLog::where('model_type', User::class)
        ->where('model_id', $user->id)
        ->where('action', 'created')
        ->first();

    expect($userLog)->not->toBeNull();
    expect($userLog->after)->not->toHaveKey('password');

    $surat = SuratMasuk::factory()->create(['unit_penerima_id' => $admin->unit_id]);
    $disposisi = Disposisi::factory()->create([
        'surat_masuk_id' => $surat->id,
        'dari_user_id' => $admin->id,
        'kepada_user_id' => $user->id,
    ]);

    expect(AuditLog::where('model_type', Disposisi::class)
        ->where('model_id', $disposisi->id)
        ->where('action', 'created')
        ->exists())->toBeTrue();
});

it('menampilkan riwayat audit di rincian surat masuk', function () {
    $admin = auditSuperadmin();
    $surat = SuratMasuk::factory()->create([
        'unit_penerima_id' => $admin->unit_id,
        'created_by' => $admin->id,
    ]);

    $this->actingAs($admin)->get("/surat-masuk/{$surat->id}")->assertInertia(fn (Assert $page) => $page
        ->component('SuratMasuk/Show')
        ->has('auditLogs', 1)
        ->where('auditLogs.0.action', 'created')
    );
});

it('mengekspor rekap surat masuk sebagai pdf', function () {
    $admin = auditSuperadmin();
    SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $admin->unit_id,
    ]);

    $this->actingAs($admin)->get('/rekap/surat-masuk/pdf')
        ->assertSuccessful()
        ->assertHeader('content-type', 'application/pdf');
});

it('mengunggah lampiran surat masuk memakai tahun aktif', function () {
    Storage::fake('local');

    $unit = Unit::factory()->create();
    $user = User::factory()->create(['unit_id' => $unit->id]);
    session(['active_year' => 2024]);

    $surat = app(SuratMasukService::class)->create([
        'tanggal_terima' => '2024-05-10',
        'tanggal_surat' => '2024-05-09',
        'nomor_surat' => 'SM/2024/002',
        'pengirim' => 'Pengirim',
        'perihal' => 'Perihal',
        'unit_penerima_id' => $unit->id,
    ], UploadedFile::fake()->create('surat.pdf', 100, 'application/pdf'), $user->id);

    expect($surat->file_path)->toStartWith('surat/2024/');
    Storage::disk('local')->assertExists($surat->file_path);
});
