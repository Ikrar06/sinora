<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Pembicara hasil diarisasi (A4). `label` = SPK_n dari AiResult; `name`
     * diisi lewat pemetaan pembicara (UC-06).
     */
    public function up(): void
    {
        Schema::create('speakers', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('label');
            $table->string('name')->nullable();
            $table->string('title')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('talk_time_ms')->default(0);
            $table->unsignedBigInteger('sample_start_ms')->nullable();
            $table->unsignedBigInteger('sample_end_ms')->nullable();
            $table->string('suggested_name')->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'label']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('speakers');
    }
};
