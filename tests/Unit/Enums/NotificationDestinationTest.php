<?php

use App\Enums\NotificationDestination;

it('detects Discord webhook addresses', function (string $url) {
    expect(NotificationDestination::detect($url))->toBe(NotificationDestination::Discord);
})->with([
    'discord.com' => 'https://discord.com/api/webhooks/1/abc',
    'discordapp.com' => 'https://discordapp.com/api/webhooks/1/abc',
    'canary' => 'https://canary.discord.com/api/webhooks/1/abc',
    'ptb' => 'https://ptb.discordapp.com/api/webhooks/1/abc',
    'upper case host' => 'https://DISCORD.com/api/webhooks/1/abc',
]);

it('treats everything else as JSON', function (string $url) {
    expect(NotificationDestination::detect($url))->toBe(NotificationDestination::Json);
})->with([
    'other host' => 'https://hooks.example.com/api/webhooks/1/abc',
    'discord page' => 'https://discord.com/channels/1/2',
    'lookalike host' => 'https://evildiscord.com/api/webhooks/1/abc',
    'suffix trick' => 'https://discord.com.example.org/api/webhooks/1/abc',
    'webhooks lookalike path' => 'https://discord.com/api/webhooksx/1',
    'garbage' => 'not a url',
]);
