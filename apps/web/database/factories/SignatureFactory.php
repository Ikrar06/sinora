<?php

namespace Database\Factories;

use App\Enums\SignerRole;
use App\Models\Minute;
use App\Models\Signature;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Signature>
 */
class SignatureFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'minute_id' => Minute::factory(),
            'user_id' => User::factory(),
            'role' => SignerRole::Notulis,
            'image_path' => 'signatures/contoh.png',
            'signed_at' => now(),
            'ip' => '127.0.0.1',
            'user_agent' => 'PHPUnit',
        ];
    }
}
