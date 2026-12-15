<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // surat_keluars unique(['tahun','unit_pembuat_id','no_urut']) already exists
        // (see 2026_09_04_031042_fix_unique_and_foreign_keys, index name
        // 'surat_keluars_tahun_unit_nourut_unique') — kept for old + new data.
        Schema::table('surat_keluars', function (Blueprint $table) {
            $table->index(['tahun', 'unit_pembuat_id', 'status', 'tanggal_surat'], 'surat_keluars_rekap_idx');
        });

        // helpdesk_tickets: kode_tiket unique global stays for old data;
        // only add ditutup_at + pelapor index (kode format for new tickets
        // is other agent's scope via HelpdeskService).
        Schema::table('helpdesk_tickets', function (Blueprint $table) {
            $table->timestamp('ditutup_at')->nullable()->after('selesai_at');
            $table->index(['pelapor_id', 'status'], 'helpdesk_pelapor_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('helpdesk_tickets', function (Blueprint $table) {
            $table->dropIndex('helpdesk_pelapor_status_idx');
        });

        Schema::table('surat_keluars', function (Blueprint $table) {
            $table->dropIndex('surat_keluars_rekap_idx');
        });

        Schema::table('helpdesk_tickets', function (Blueprint $table) {
            $table->dropColumn('ditutup_at');
        });
    }
};
