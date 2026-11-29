<?php

namespace App\Http\Controllers;

use App\Enums\NotificationDestination;
use App\Enums\NotificationEvent;
use App\Http\Requests\PartyNotificationRequest;
use App\Http\Requests\PartyNotificationTestRequest;
use App\Models\Party;
use App\Models\PartyNotification;
use App\Services\Notifications\NotificationOutcomes;
use App\Services\Notifications\NotificationRequestBuilder;
use App\Services\Notifications\NotificationSender;
use App\Services\Notifications\NotificationSigner;
use App\Services\Notifications\ProblemMonitor;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class PartyNotificationController extends Controller
{
    public function update(PartyNotificationRequest $request, Party $party, NotificationEvent $event, NotificationSigner $signer, ProblemMonitor $problems): RedirectResponse
    {
        $this->authorize('update', $party);

        $validated = $request->validated();

        $notification = PartyNotification::query()->firstOrNew([
            'party_id' => $party->id,
            'integration' => PartyNotification::INTEGRATION_WEBHOOK,
            'event' => $event,
        ]);
        $url = ($validated['url'] ?? null) ?: null;
        if ($notification->url !== $url) {
            $notification->fill(['last_sent_at' => null, 'last_error' => null, 'last_error_at' => null]);
        }
        $enabled = (bool) $validated['enabled'];
        if ($enabled || $notification->url !== $url) {
            $notification->disabled_reason = null;
        }
        if ($event === NotificationEvent::Problems && $enabled && ! $notification->enabled) {
            $problems->forget($party);
        }
        $notification->fill(['url' => $url, 'enabled' => $enabled])->save();

        if ($notification->destination() === NotificationDestination::Json && ($secret = $signer->ensureSecret($party)) !== null) {
            $request->session()->flash('notificationSecret', $secret);
        }

        return redirect()->to(url()->previous(route('parties.edit', ['party' => $party->code, 'tab' => 'integrations'])));
    }

    /**
     * Posts a sample event to the address typed in the form, saved or not, through the same builder, sender and guard as real sends.
     */
    public function test(PartyNotificationTestRequest $request, Party $party, NotificationEvent $event, NotificationRequestBuilder $builder, NotificationSender $sender, NotificationOutcomes $outcomes, NotificationSigner $signer): JsonResponse
    {
        $this->authorize('update', $party);

        $notification = new PartyNotification(['party_id' => $party->id, 'integration' => PartyNotification::INTEGRATION_WEBHOOK, 'event' => $event, 'url' => $request->validated('url')]);
        $notification->setRelation('party', $party);
        $newSecret = $notification->destination() === NotificationDestination::Json ? $signer->ensureSecret($party) : null;

        $status = null;
        try {
            $response = $sender->send($builder->build($notification, $event->sampleMessage($party), test: true));
            $status = $response->status();
            $ok = $response->successful();
            $message = $ok ? 'Test sent.' : $outcomes->describe($response);
        } catch (UnsafeEndpointException $exception) {
            [$ok, $message] = [false, $exception->getMessage()];
        } catch (ConnectionException) {
            [$ok, $message] = [false, NotificationOutcomes::CONNECTION_ERROR];
        }

        if ($newSecret !== null) {
            $message .= " A signing secret was generated, shown once: {$newSecret}";
        }

        return response()->json(['ok' => $ok, 'status' => $status, 'message' => $message]);
    }

    public function regenerateSecret(Request $request, Party $party, NotificationSigner $signer): RedirectResponse
    {
        $this->authorize('update', $party);

        $request->session()->flash('notificationSecret', $signer->regenerate($party));

        return redirect()->route('parties.edit', ['party' => $party->code, 'tab' => 'integrations']);
    }
}
