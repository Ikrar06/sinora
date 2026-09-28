<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Dokumen final yang terbit (A4; dibaca halaman verifikasi C8, T5).
     * FK memakai restrict: rapat atau notula yang sudah terbit tidak dapat
     * terhapus bersama dokumennya (KNF-06).
     */
    public function up(): void
    {
        Schema::create('published_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minute_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignUlid('meeting_id')->constrained()->restrictOnDelete();
            $table->string('document_no')->unique();
            $table->string('pdf_path');
            $table->char('sha256', 64);
            // 10 karakter huruf besar + angka; null bila verifikasi QR belum aktif.
            $table->char('verification_code', 10)->nullable()->unique();
            $table->timestamp('published_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('published_documents');
    }
};
