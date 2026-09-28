<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Segmen transkrip resmi dari pekerjaan batch (A4). `seq` = `segments[].id`
     * dari AiResult (mulai 1); bukti di notula merujuk `seq`, bukan id baris.
     */
    public function up(): void
    {
        Schema::create('transcript_segments', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('seq');
            $table->unsignedBigInteger('start_ms');
            $table->unsignedBigInteger('end_ms');
            $table->foreignId('speaker_id')->nullable()->constrained()->nullOnDelete();
            $table->text('text_raw');
            $table->text('text_clean');
            $table->timestamps();

            $table->unique(['meeting_id', 'seq']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transcript_segments');
    }
};
