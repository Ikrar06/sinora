<?php

use App\Enums\RecordingSource;
use App\Enums\UploadStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rekaman (A4, kontrak 2.x): web hanya menyimpan `ai_upload_id`, bukan
     * berkas audio. `purged_at` diisi perintah retensi milik C.
     */
    public function up(): void
    {
        Schema::create('recordings', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->enum('source', array_column(RecordingSource::cases(), 'value'));
            $table->string('ai_upload_id')->unique();
            $table->string('filename');
            $table->string('mime');
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedBigInteger('duration_ms')->nullable();
            $table->char('sha256', 64)->nullable();
            $table->enum('upload_status', array_column(UploadStatus::cases(), 'value'))->default(UploadStatus::Receiving->value);
            $table->boolean('playback_ready')->default(false);
            $table->timestamp('purged_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recordings');
    }
};
