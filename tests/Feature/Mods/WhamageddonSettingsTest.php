<?php

use App\Models\Party;
use App\Models\User;
use App\Services\ModSettingsStore;
use Tests\Support\WhamageddonFixtures;

beforeEach(function () {
    $this->withoutVite();
    WhamageddonFixtures::install();
    $this->owner = User::factory()->withSpotify()->create();
    $this->owner->forceFill(['first_login' => false])->save();
    $this->party = Party::factory()->for($this->owner)->create();
});

it('validates the bump amount and quiet hours', function (array $settings, bool $valid) {
    $response = $this->actingAs($this->owner)->put(
        route('parties.mods.updateMod', [$this->party->code, 'whamageddon']),
        ['settings' => $settings],
    );

    if ($valid) {
        $response->assertSessionHasNoErrors();
        expect(app(ModSettingsStore::class)->value($this->party, 'whamageddon', 'score_per_hour'))->toBe($settings['score_per_hour']);
    } else {
        $response->assertSessionHasErrors();
    }
})->with([
    'valid' => [['score_per_hour' => 5, 'quiet_hours' => true, 'quiet_from_hour' => 22, 'quiet_until_hour' => 6], true],
    'zero bump' => [['score_per_hour' => 0], false],
    'huge bump' => [['score_per_hour' => 101], false],
    'hour 24' => [['quiet_from_hour' => 24], false],
    'negative hour' => [['quiet_until_hour' => -1], false],
]);
