<?php

namespace App\Services\Notifications;

use App\Support\Outbound\EndpointGuard;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * The only place a Notification leaves the app: HTTPS only, through the shared SSRF guard.
 */
class NotificationSender
{
    public const int TIMEOUT_SECONDS = 10;

    public function __construct(private readonly EndpointGuard $guard) {}

    /**
     * @throws UnsafeEndpointException when the address is not HTTPS or the guard refuses it
     */
    public function send(OutgoingNotification $request): Response
    {
        if (strtolower((string) parse_url($request->url, PHP_URL_SCHEME)) !== 'https') {
            throw new UnsafeEndpointException('Endpoint must use https');
        }

        $addresses = $this->guard->assertSafe($request->url);

        return Http::withOptions($this->guard->pinnedOptions($request->url, $addresses))
            ->timeout(self::TIMEOUT_SECONDS)
            ->withHeaders($request->headers)
            ->withBody($request->json(), 'application/json')
            ->post($request->url);
    }
}
