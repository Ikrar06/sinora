<?php

use App\Enums\TopicSource;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Topik rapat (A4). `key` = `topics[].id` dari AiResult (T1, T2, ...).
     * Waktu boleh kosong untuk topik yang dibuat manual di editor.
     */
    public function up(): void
    {
        Schema::create('topics', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->string('key');
            $table->string('title');
            $table->unsignedBigInteger('start_ms')->nullable();
            $table->unsignedBigInteger('end_ms')->nullable();
            $table->enum('source', array_column(TopicSource::cases(), 'value'));
            $table->unsignedInteger('position');
            $table->timestamps();

            $table->unique(['meeting_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('topics');
    }
};
