<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Versi kerja dan versi tersimpan (KF-12, KNF-17, A6.4). Versi kerja adalah
     * notula aktif draf dengan `saved_at` null; "Simpan versi" membekukannya
     * (`saved_at`) lalu menyalin isinya ke versi berikutnya. `edited_at`
     * mencatat perubahan terakhir pada versi kerja (null = belum berubah sejak
     * disalin). `lineage_id` sama untuk paragraf atau butir yang sama di semua
     * versi, agar versi bisa dibandingkan meski urutannya bergeser.
     */
    public function up(): void
    {
        Schema::table('minutes', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable()->after('revision_note');
            $table->timestamp('saved_at')->nullable()->after('edited_at');
        });

        Schema::table('minute_items', function (Blueprint $table) {
            $table->ulid('lineage_id')->nullable()->after('minute_id');
        });

        DB::table('minute_items')->whereNull('lineage_id')->lazyById()->each(function (object $row): void {
            DB::table('minute_items')->where('id', $row->id)->update(['lineage_id' => strtolower((string) Str::ulid())]);
        });

        Schema::table('minute_items', function (Blueprint $table) {
            $table->ulid('lineage_id')->nullable(false)->change();
            $table->unique(['minute_id', 'lineage_id']);
        });
    }

    public function down(): void
    {
        Schema::table('minute_items', function (Blueprint $table) {
            $table->dropUnique(['minute_id', 'lineage_id']);
            $table->dropColumn('lineage_id');
        });

        Schema::table('minutes', function (Blueprint $table) {
            $table->dropColumn(['edited_at', 'saved_at']);
        });
    }
};
