<?php

namespace App\Http\Controllers;

use App\Enums\NotificationEvent;
use App\Models\Party;
use App\Models\PartyNotification;
use App\Services\Notifications\NotificationOutcomes;
use App\Services\Notifications\NotificationRequestBuilder;
use App\Services\Notifications\NotificationSender;
use App\Services\Notifications\NotificationSigner;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PartyNotificationController extends Controller
{
    public function update(Request $request, Party $party, NotificationEvent $event): RedirectResponse
    {
        $this->authorize('update', $party);

        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'url' => [Rule::requiredIf($request->boolean('enabled')), 'nullable', 'string', 'max:2000', 'url:https'],
        ]);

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
        $notification->fill(['url' => $url, 'enabled' => $enabled])->save();

        return redirect()->to(url()->previous(route('parties.edit', ['party' => $party->code, 'tab' => 'integrations'])));
    }

    /**
     * Posts a sample event to the address typed in the form, saved or not, through the same builder, sender and guard as real sends.
     */
    public function test(Request $request, Party $party, NotificationEvent $event, NotificationRequestBuilder $builder, NotificationSender $sender, NotificationOutcomes $outcomes): JsonResponse
    {
        $this->authorize('update', $party);

        $validated = $request->validate(['url' => ['required', 'string', 'max:2000', 'url:https']]);

        $notification = new PartyNotification(['party_id' => $party->id, 'integration' => PartyNotification::INTEGRATION_WEBHOOK, 'event' => $event, 'url' => $validated['url']]);
        $notification->setRelation('party', $party);

        try {
            $response = $sender->send($builder->build($notification, $event->sampleMessage($party), test: true));
        } catch (UnsafeEndpointException $exception) {
            return response()->json(['ok' => false, 'status' => null, 'message' => $exception->getMessage()]);
        } catch (ConnectionException) {
            return response()->json(['ok' => false, 'status' => null, 'message' => 'Could not connect to the address.']);
        }

        $message = $response->successful() ? 'Test sent.' : $outcomes->describe($response);

        return response()->json(['ok' => $response->successful(), 'status' => $response->status(), 'message' => $message]);
    }

    public function regenerateSecret(Request $request, Party $party, NotificationSigner $signer): RedirectResponse
    {
        $this->authorize('update', $party);

        $request->session()->flash('notificationSecret', $signer->regenerate($party));

        return redirect()->route('parties.edit', ['party' => $party->code, 'tab' => 'integrations']);
    }
}
