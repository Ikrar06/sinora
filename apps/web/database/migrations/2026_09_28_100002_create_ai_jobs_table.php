<?php

use App\Enums\AiJobStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pekerjaan AI (A4, disesuaikan kontrak 2.1).
     *
     * - `status` dan `stage` string, bukan enum, agar nilai baru dari layanan
     *   AI tidak butuh migrasi.
     * - Satu job dapat memproses beberapa unggahan berurutan (`upload_ids[]`,
     *   kontrak 2.1), jadi relasi ke rekaman lewat `ai_job_recordings`, bukan
     *   satu kolom `recording_id`.
     * - `last_seq` menyimpan `seq` terakhir yang diproses; status dengan `seq`
     *   yang tidak lebih besar diabaikan (callback basi).
     */
    public function up(): void
    {
        Schema::create('ai_jobs', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('external_job_id')->nullable()->unique();
            $table->string('status')->default(AiJobStatus::Pending->value);
            $table->string('stage')->nullable();
            $table->decimal('progress', 5, 4)->default(0);
            $table->unsignedInteger('last_seq')->nullable();
            $table->string('error_code')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamp('result_imported_at')->nullable();
            $table->timestamps();

            $table->index(['meeting_id', 'status']);
        });

        Schema::create('ai_job_recordings', function (Blueprint $table) {
            $table->foreignId('ai_job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recording_id')->constrained()->cascadeOnDelete();
            // Urutan unggahan dalam upload_ids[] (mulai 1).
            $table->unsignedSmallInteger('position');

            $table->primary(['ai_job_id', 'recording_id']);
            $table->unique(['ai_job_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_job_recordings');
        Schema::dropIfExists('ai_jobs');
    }
};
