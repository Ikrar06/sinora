<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pemetaan pembicara (UC-06, KF-09): gabungkan dua label dan batalkan.
 * `speakers.merged_into_id` menunjuk pembicara tujuan; label yang digabung
 * tetap ada agar `SPK_n` di teks narasi ikut tampil dengan nama tujuan.
 * `transcript_segments.original_speaker_id` menyimpan pembicara hasil
 * diarisasi agar penggabungan dapat dibatalkan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->foreignId('merged_into_id')->nullable()->after('user_id')
                ->constrained('speakers')->nullOnDelete();
        });

        Schema::table('transcript_segments', function (Blueprint $table) {
            $table->foreignId('original_speaker_id')->nullable()->after('speaker_id')
                ->constrained('speakers')->nullOnDelete();
        });

        DB::table('transcript_segments')->update(['original_speaker_id' => DB::raw('speaker_id')]);
    }

    public function down(): void
    {
        Schema::table('transcript_segments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('original_speaker_id');
        });

        Schema::table('speakers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('merged_into_id');
        });
    }
};
