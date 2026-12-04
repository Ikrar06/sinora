<?php

namespace Database\Factories;

use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Meeting>
 */
class MeetingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => 'Rapat '.fake()->words(3, true),
            'date' => fake()->dateTimeBetween('-1 month', '+1 month')->format('Y-m-d'),
            'start_time' => '09:00:00',
            'time_label' => '09.00 WITA - Selesai',
            'location' => 'Ruang Rapat Brida',
            'agenda' => null,
            'participants' => null,
            'participants_summary' => null,
            'chair_name' => 'Kepala Brida',
            'chair_user_id' => null,
            'secretary_user_id' => User::factory(),
            'require_chair_signature' => false,
            'status' => MeetingStatus::Scheduled,
            'created_by' => fn (array $attributes) => $attributes['secretary_user_id'],
        ];
    }

    public function status(MeetingStatus $status): static
    {
        return $this->state(fn (array $attributes) => ['status' => $status]);
    }
}
