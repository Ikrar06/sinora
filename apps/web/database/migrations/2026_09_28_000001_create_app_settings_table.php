<?php

use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengaturan aplikasi (B6.6) beserta nilai bawaannya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        $now = now();
        DB::table('app_settings')->insert(array_map(
            fn (string $key, mixed $value): array => [
                'key' => $key,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ],
            array_keys(Settings::DEFAULTS),
            Settings::DEFAULTS,
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('app_settings');
    }
};
