<?php

namespace Database\Factories;

use App\Enums\NotificationEvent;
use App\Models\Party;
use App\Models\PartyNotification;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PartyNotification>
 */
class PartyNotificationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'party_id' => Party::factory(),
            'integration' => PartyNotification::INTEGRATION_WEBHOOK,
            'event' => NotificationEvent::TrackPlaying,
            'url' => 'https://hooks.example.com/music',
            'enabled' => true,
        ];
    }
}
