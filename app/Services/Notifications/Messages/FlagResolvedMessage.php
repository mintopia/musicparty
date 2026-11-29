<?php

namespace App\Services\Notifications\Messages;

use App\Models\Party;
use App\Models\UpcomingSong;
use App\Models\User;

/**
 * Built from a snapshot taken at resolution, because a rejected Request is deleted before the message is sent.
 */
class FlagResolvedMessage implements NotificationMessage
{
    use DescribesTrack;

    public const string APPROVED = 'approved';

    public const string REJECTED = 'rejected';

    /**
     * @param  array<string, mixed>  $context  As produced by snapshot()
     */
    public function __construct(private readonly Party $party, private readonly array $context) {}

    /**
     * @return array<string, mixed>
     */
    public static function snapshot(UpcomingSong $request, string $outcome, ?User $moderator): array
    {
        $request->loadMissing(['song.artists', 'user']);
        $message = new self($request->party, []);

        return [
            'track' => [
                'id' => $request->song->provider_track_id,
                'name' => $request->song->name,
                'url' => $message->trackUrl($request->song),
                'artists' => $message->artistNames($request->song),
            ],
            'requested_by' => $request->user->nickname ?? 'Unknown',
            'outcome' => $outcome,
            'resolved_by' => $moderator->nickname ?? 'Unknown',
        ];
    }

    public function isCurrent(): bool
    {
        return true;
    }

    public function discord(): array
    {
        $approved = $this->context['outcome'] === self::APPROVED;
        $outcome = $approved ? 'Approved' : 'Rejected';
        $artists = implode(', ', $this->context['track']['artists']);

        return [
            'embeds' => [array_filter([
                'title' => $this->context['track']['name'],
                'url' => $this->context['track']['url'],
                'description' => "{$artists}\nRequested by {$this->context['requested_by']}\n{$outcome} by {$this->context['resolved_by']}",
                'color' => $approved ? 0x2FB344 : 0xD63939,
                'author' => ['name' => "Flag Resolved: {$outcome}"],
                'footer' => ['text' => "{$this->party->name} · {$this->party->code}"],
            ], fn (mixed $value): bool => $value !== null)],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    public function data(): array
    {
        return $this->context;
    }
}
