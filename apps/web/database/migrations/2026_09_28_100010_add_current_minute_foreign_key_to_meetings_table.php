<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * `meetings` dan `minutes` saling merujuk, jadi FK versi notula aktif
     * ditambahkan setelah kedua tabel ada.
     */
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->foreign('current_minute_id')->references('id')->on('minutes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->dropForeign(['current_minute_id']);
        });
    }
};
