<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;

class RequestFlaggedMessage implements NotificationMessage
{
    use DescribesTrack;

    public const int COLOUR = 0xF59F00;

    private ?UpcomingSong $request = null;

    public function __construct(private readonly Party $party, private readonly int $requestId) {}

    public function isCurrent(): bool
    {
        $request = UpcomingSong::query()->find($this->requestId);

        return $request !== null && $request->flagged_at !== null && $request->queued_at === null;
    }

    public function discord(): array
    {
        $request = $this->request();
        $artists = implode(', ', $this->artistNames($request->song));

        return [
            'embeds' => [array_filter([
                'title' => $request->song->name,
                'url' => $this->trackUrl($request->song),
                'description' => "{$artists}\nRequested by {$this->requesterName()}\nFlagged: {$request->flag_reason}\nReview it in [Moderation]({$this->moderationUrl()})",
                'color' => self::COLOUR,
                'author' => ['name' => 'Request Flagged'],
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ], fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        $request = $this->request();

        return [
            'track' => [
                'id' => $request->song->provider_track_id,
                'name' => $request->song->name,
                'url' => $this->trackUrl($request->song),
                'artists' => $this->artistNames($request->song),
            ],
            'requested_by' => $this->requesterName(),
            'reason' => $request->flag_reason,
            'moderation_url' => $this->moderationUrl(),
        ];
    }

    private function request(): UpcomingSong
    {
        return $this->request ??= UpcomingSong::query()->with(['song.artists', 'user'])->findOrFail($this->requestId);
    }

    private function requesterName(): string
    {
        $user = $this->request()->user;

        return $user instanceof User ? $user->nickname : 'Unknown';
    }

    private function moderationUrl(): string
    {
        return route('parties.flagged.index', $this->party->code);
    }
}
