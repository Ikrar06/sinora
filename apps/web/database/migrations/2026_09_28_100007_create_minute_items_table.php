<?php

use App\Enums\MinuteSection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Butir notula (A4, B6.7). Paragraf narasi: `section = jalannya_rapat`,
     * `origin_key` = nomor paragraf AI, `item_keys` = `item_ids`. Butir
     * rincian: `origin_key` = I1, I2, ... `evidence` = [{segment_seq, quote}].
     * `assignee` dan `due_date` hanya diisi bila diucapkan.
     */
    public function up(): void
    {
        Schema::create('minute_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minute_id')->constrained()->cascadeOnDelete();
            $table->enum('section', array_column(MinuteSection::cases(), 'value'));
            $table->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('position');
            $table->text('text');
            $table->json('speaker_labels')->nullable();
            $table->json('evidence')->nullable();
            $table->json('item_keys')->nullable();
            $table->string('assignee')->nullable();
            $table->date('due_date')->nullable();
            $table->boolean('flagged')->default(false);
            $table->string('flag_reason')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('confirmed_at')->nullable();
            $table->string('origin_key')->nullable();
            $table->timestamps();

            $table->index(['minute_id', 'section', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minute_items');
    }
};
