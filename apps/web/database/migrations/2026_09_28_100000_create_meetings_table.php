<?php

use App\Enums\MeetingStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rapat (ROLE_A_WEB.md A4). Nama field mengikuti formulir SIGAP (A6.9).
     * FK ke `users` memakai restrict: akun dinonaktifkan, bukan dihapus (C6).
     */
    public function up(): void
    {
        Schema::create('meetings', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('title');
            $table->date('date');
            $table->time('start_time');
            $table->string('time_label')->nullable();
            $table->string('location');
            $table->text('agenda')->nullable();
            $table->json('participants')->nullable();
            $table->string('participants_summary')->nullable();
            $table->string('chair_name')->nullable();
            $table->foreignId('chair_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('secretary_user_id')->constrained('users')->restrictOnDelete();
            $table->boolean('require_chair_signature')->default(false);
            $table->enum('status', array_column(MeetingStatus::cases(), 'value'))->default(MeetingStatus::Scheduled->value);
            // FK ke minutes ditambahkan setelah tabel minutes ada.
            $table->unsignedBigInteger('current_minute_id')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meetings');
    }
};
