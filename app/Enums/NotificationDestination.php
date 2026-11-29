<?php

namespace App\Enums;

/**
 * Where a Notification address points, which decides the message format. Add a case and a detection rule here, then handle it in NotificationRequestBuilder.
 */
enum NotificationDestination: string
{
    case Discord = 'discord';
    case Json = 'json';

    public static function detect(string $url): self
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        $isDiscordHost = (bool) preg_match('/^(?:(?:canary|ptb)\.)?discord(?:app)?\.com$/', $host);

        return $isDiscordHost && str_starts_with($path, '/api/webhooks/') ? self::Discord : self::Json;
    }
}
