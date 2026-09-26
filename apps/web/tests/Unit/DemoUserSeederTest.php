<?php

namespace Tests\Unit;

use App\Enums\UserRole;
use App\Models\User;
use Database\Seeders\DemoUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_one_active_demo_account_per_role(): void
    {
        (new DemoUserSeeder)->run();

        foreach (UserRole::cases() as $role) {
            $user = User::query()->where('role', $role)->sole();

            $this->assertTrue($user->is_active);
        }

        $this->assertSame(3, User::query()->count());
    }

    public function test_it_is_idempotent(): void
    {
        (new DemoUserSeeder)->run();
        (new DemoUserSeeder)->run();

        $this->assertSame(3, User::query()->count());
    }
}
