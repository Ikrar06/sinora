<?php

use App\Enums\MinuteStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Versi notula (A4). Notula final tidak diubah; perubahan membuat versi
     * baru (KNF-06). `created_by` null berarti dibuat sistem (impor AI).
     */
    public function up(): void
    {
        Schema::create('minutes', function (Blueprint $table) {
            $table->id();
            $table->foreignUlid('meeting_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->enum('status', array_column(MinuteStatus::cases(), 'value'))->default(MinuteStatus::Draft->value);
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('revision_note')->nullable();
            $table->timestamps();

            $table->unique(['meeting_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minutes');
    }
};
