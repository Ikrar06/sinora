<?php

use App\Enums\SignerRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tanda tangan notula (A4). Gambar di disk privat, disajikan lewat signed
     * route (KNF-04). Satu tanda tangan per peran per versi notula.
     */
    public function up(): void
    {
        Schema::create('signatures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('minute_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->enum('role', array_column(SignerRole::cases(), 'value'));
            $table->string('image_path');
            $table->timestamp('signed_at');
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->timestamps();

            $table->unique(['minute_id', 'role']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signatures');
    }
};
