<?php

namespace App\Services\Notifications;

use App\Models\Party;
use Illuminate\Support\Str;

/**
 * Signs non-Discord Notification bodies with the Party's secret: `t=<unix>,v1=<hex HMAC-SHA256 of "<t>.<body>">`.
 */
class NotificationSigner
{
    public const string HEADER = 'X-MusicParty-Signature';

    public function sign(Party $party, string $body): string
    {
        $timestamp = now()->getTimestamp();

        return 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $this->secretFor($party));
    }

    public function regenerate(Party $party): string
    {
        $secret = Str::random(48);
        $party->forceFill(['notification_secret' => $secret])->saveQuietly();

        return $secret;
    }

    private function secretFor(Party $party): string
    {
        $secret = $party->notification_secret;

        return is_string($secret) && $secret !== '' ? $secret : $this->regenerate($party);
    }
}
