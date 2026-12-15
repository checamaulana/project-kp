<?php

use App\Enums\RoleEnum;
use App\Enums\StatusDisposisiEnum;
use App\Enums\StatusUserEnum;
use App\Models\Disposisi;
use App\Models\SuratMasuk;
use App\Models\Unit;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('membatasi rekap disposisi ke unit kepala unit', function () {
    $unitA = Unit::factory()->create();
    $unitB = Unit::factory()->create();

    $kepalaUnit = User::factory()->create([
        'role' => RoleEnum::KEPALA_UNIT,
        'status' => StatusUserEnum::ACTIVE,
        'unit_id' => $unitA->id,
    ]);
    $stafUnitA = User::factory()->create([
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
        'unit_id' => $unitA->id,
    ]);
    $lain = User::factory()->create(['unit_id' => $unitB->id]);

    $suratA = SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $unitA->id,
    ]);
    $suratB = SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $unitB->id,
    ]);

    Disposisi::factory()->create([
        'surat_masuk_id' => $suratA->id,
        'dari_user_id' => $lain->id,
        'kepada_user_id' => $stafUnitA->id,
        'kepada_unit_id' => null,
    ]);
    Disposisi::factory()->create([
        'surat_masuk_id' => $suratA->id,
        'dari_user_id' => $lain->id,
        'kepada_user_id' => null,
        'kepada_unit_id' => $unitA->id,
    ]);
    Disposisi::factory()->create([
        'surat_masuk_id' => $suratB->id,
        'dari_user_id' => $lain->id,
        'kepada_user_id' => $lain->id,
        'kepada_unit_id' => null,
    ]);

    $this->actingAs($kepalaUnit)->get('/rekap/disposisi')->assertInertia(fn (Assert $page) => $page
        ->component('Rekap/Disposisi')
        ->where('data.total', 2)
    );

    $admin = User::factory()->create([
        'role' => RoleEnum::SUPERADMIN,
        'status' => StatusUserEnum::ACTIVE,
    ]);

    $this->actingAs($admin)->get('/rekap/disposisi')->assertInertia(fn (Assert $page) => $page
        ->where('data.total', 3)
    );
});

it('memfilter rekap disposisi berdasarkan status', function () {
    $kepalaUnit = User::factory()->create([
        'role' => RoleEnum::KEPALA_UNIT,
        'status' => StatusUserEnum::ACTIVE,
    ]);
    $surat = SuratMasuk::factory()->create([
        'tahun' => now()->year,
        'unit_penerima_id' => $kepalaUnit->unit_id,
    ]);

    Disposisi::factory()->create([
        'surat_masuk_id' => $surat->id,
        'dari_user_id' => $kepalaUnit->id,
        'kepada_user_id' => $kepalaUnit->id,
        'status' => StatusDisposisiEnum::PENDING,
    ]);
    Disposisi::factory()->create([
        'surat_masuk_id' => $surat->id,
        'dari_user_id' => $kepalaUnit->id,
        'kepada_user_id' => $kepalaUnit->id,
        'status' => StatusDisposisiEnum::SELESAI,
        'selesai_at' => now(),
    ]);

    $this->actingAs($kepalaUnit)->get('/rekap/disposisi?status=selesai')->assertInertia(fn (Assert $page) => $page
        ->where('data.total', 1)
        ->where('data.data.0.status', 'selesai')
        ->where('filters.status', 'selesai')
    );
});

it('menolak akses rekap dan export rekap untuk staf', function () {
    $staf = User::factory()->create([
        'role' => RoleEnum::STAF,
        'status' => StatusUserEnum::ACTIVE,
    ]);

    $this->actingAs($staf)->get('/rekap')->assertForbidden();
    $this->actingAs($staf)->get('/rekap/surat-masuk')->assertForbidden();
    $this->actingAs($staf)->get('/rekap/disposisi')->assertForbidden();
    $this->actingAs($staf)->get('/rekap/disposisi/export')->assertForbidden();
    $this->actingAs($staf)->get('/rekap/surat-masuk/pdf')->assertForbidden();
});
