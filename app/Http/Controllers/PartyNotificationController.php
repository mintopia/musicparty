<?php

namespace App\Http\Controllers;

use App\Enums\NotificationEvent;
use App\Models\Party;
use App\Models\PartyNotification;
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
}
