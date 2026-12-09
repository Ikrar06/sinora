<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rujukan sistem lain (misalnya ID undangan SIGAP) untuk rapat yang dibuat lewat API (KF-17).
 * Unik agar pengiriman ulang dari sistem pemanggil tidak membuat rapat ganda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            $table->string('external_ref', 100)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table): void {
            $table->dropUnique(['external_ref']);
            $table->dropColumn('external_ref');
        });
    }
};
