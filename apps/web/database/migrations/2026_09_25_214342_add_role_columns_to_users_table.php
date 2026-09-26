<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Kolom peran SINORA (docs/roles/ROLE_A_WEB.md A4, KF-02). `role` dipakai
     * bersama App\Enums\UserRole; default `notulis` sekadar aman untuk baris
     * lama, setiap akun baru tetap wajib mengisi peran eksplisit.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['notulis', 'pimpinan', 'admin'])->default('notulis')->after('password');
            $table->string('nip')->nullable()->after('role');
            $table->string('jabatan')->nullable()->after('nip');
            $table->boolean('is_active')->default(true)->after('jabatan');
            $table->string('signature_path')->nullable()->after('is_active');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['role', 'nip', 'jabatan', 'is_active', 'signature_path']);
        });
    }
};
