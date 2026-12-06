<?php

namespace App\Services\Demo;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Party;
use App\Models\PartyMember;
use App\Models\PartyMemberRole;
use App\Models\PlayedSong;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use App\Models\Vote;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Builds the screenshot Party. Every row is looked up before it is created, so a second run converges on the same state.
 */
class DemoParty
{
    public const string CODE = 'DEMO42';

    private const string OWNER = 'Aria';

    /** @var array<string, string> nickname => role code */
    private const array MEMBERS = [
        self::OWNER => 'owner',
        'Bex' => 'moderator',
        'Cato' => 'vip',
        'Dune' => 'user',
        'Ember' => 'user',
        'Fenn' => 'user',
        'Gus' => 'user',
        'Halo' => 'banned',
    ];

    /** @var list<array{track: string, requester: string, up: list<string>, down: list<string>}> */
    private const array QUEUE = [
        ['track' => 'Clutch', 'requester' => 'Dune', 'up' => ['Aria', 'Bex', 'Cato', 'Ember', 'Fenn', 'Gus'], 'down' => []],
        ['track' => 'Silicon Lottery', 'requester' => 'Ember', 'up' => ['Aria', 'Cato', 'Dune', 'Gus'], 'down' => ['Fenn']],
        ['track' => '56k Modem', 'requester' => 'Cato', 'up' => ['Bex', 'Dune', 'Fenn'], 'down' => []],
        ['track' => 'Final Circle', 'requester' => 'Fenn', 'up' => ['Gus', 'Ember'], 'down' => ['Dune']],
        ['track' => 'Patch Panel', 'requester' => 'Gus', 'up' => ['Aria'], 'down' => []],
        ['track' => 'Hold Music', 'requester' => 'Bex', 'up' => [], 'down' => ['Aria', 'Cato']],
    ];

    private const string FLAGGED_TRACK = 'Gg No Re';

    private const string FLAGGED_REQUESTER = 'Gus';

    private const string SCHEDULED_TRACK = 'Overtime';

    private const string SCHEDULED_REQUESTER = 'Aria';

    /** @var list<string> */
    private const array PLAYED = ['Ping of Death', 'Ten Seconds', 'Stock Cooler', 'Crossover', 'Busy Signal', 'Quick Load'];

    public function __construct(private readonly DemoCatalogue $catalogue) {}

    public function build(): Party
    {
        return Model::unguarded(fn (): Party => DB::transaction(function (): Party {
            $users = $this->users();
            $party = $this->party($users[self::OWNER]);
            $this->members($party, $users);
            $this->queue($party, $users);
            $this->history($party, $users);

            return $party;
        }));
    }

    /**
     * @return array<string, User>
     */
    private function users(): array
    {
        $existing = Party::query()->where('code', self::CODE)->first();
        $known = $existing === null ? collect() : User::query()
            ->whereIn('id', PartyMember::query()->where('party_id', $existing->id)->select('user_id'))
            ->get()
            ->keyBy('nickname');

        $users = [];
        foreach (array_keys(self::MEMBERS) as $nickname) {
            $users[$nickname] = $known->get($nickname) ?? User::query()->create(['nickname' => $nickname, 'first_login' => false]);
        }

        return $users;
    }

    private function party(User $owner): Party
    {
        $party = Party::query()->firstOrNew(['code' => self::CODE]);
        $party->forceFill([
            'name' => 'Friday Night LAN',
            'user_id' => $owner->id,
            'active' => true,
            'allow_requests' => true,
            'downvotes' => true,
            'flag_requests' => true,
            'show_qrcode' => true,
        ])->save();

        return $party;
    }

    /**
     * @param  array<string, User>  $users
     */
    private function members(Party $party, array $users): void
    {
        foreach (self::MEMBERS as $nickname => $roleCode) {
            PartyMember::query()->updateOrCreate(
                ['party_id' => $party->id, 'user_id' => $users[$nickname]->id],
                ['role_id' => PartyMemberRole::query()->where('code', $roleCode)->firstOrFail()->id],
            );
        }
    }

    /**
     * @param  array<string, User>  $users
     */
    private function queue(Party $party, array $users): void
    {
        $order = now()->subMinutes(30);
        foreach (self::QUEUE as $entry) {
            $request = $this->request($party, $entry['track'], $users[$entry['requester']], $order->copy()->addMinutes(count(self::QUEUE)));
            $order = $order->addMinute();
            foreach (['up' => 1, 'down' => -1] as $direction => $value) {
                foreach ($entry[$direction] as $voter) {
                    Vote::query()->updateOrCreate(['upcoming_song_id' => $request->id, 'user_id' => $users[$voter]->id], ['value' => $value]);
                }
            }
            $request->updateScore();
        }

        $flagged = $this->request($party, self::FLAGGED_TRACK, $users[self::FLAGGED_REQUESTER], now()->subMinutes(5));
        $flagged->forceFill(['flagged_at' => $flagged->flagged_at ?? now()->subMinutes(4)])->save();

        $scheduled = $this->request($party, self::SCHEDULED_TRACK, $users[self::SCHEDULED_REQUESTER], now()->subMinutes(10));
        $scheduled->forceFill(['scheduled_for' => $scheduled->scheduled_for ?? now()->addMinutes(20)])->save();
    }

    /**
     * @param  array<string, User>  $users
     */
    private function history(Party $party, array $users): void
    {
        $requesters = array_values(array_filter(array_keys($users), fn (string $nickname): bool => self::MEMBERS[$nickname] !== 'banned'));
        foreach (self::PLAYED as $index => $name) {
            $song = $this->song($name);
            $playedAt = now()->subMinutes((count(self::PLAYED) - $index) * 4);
            $played = PlayedSong::query()->firstOrNew(['party_id' => $party->id, 'song_id' => $song->id]);
            if (! $played->exists) {
                $request = UpcomingSong::query()->firstOrCreate(
                    ['party_id' => $party->id, 'song_id' => $song->id],
                    ['user_id' => $users[$requesters[$index % count($requesters)]]->id, 'queued_at' => $playedAt],
                );
                $played->forceFill(['played_at' => $playedAt, 'upcoming_song_id' => $request->id])->save();
            }
        }
    }

    private function request(Party $party, string $trackName, User $requester, \DateTimeInterface $createdAt): UpcomingSong
    {
        $song = $this->song($trackName);
        $request = UpcomingSong::query()->firstOrNew(['party_id' => $party->id, 'song_id' => $song->id]);
        if (! $request->exists) {
            $request->forceFill(['user_id' => $requester->id, 'created_at' => $createdAt])->save();
        }

        return $request;
    }

    private function song(string $name): Song
    {
        $track = $this->catalogue->track($name);
        $provider = DemoCatalogue::PROVIDER_ID;

        $artist = Artist::query()->firstOrCreate(['provider_id' => $provider, 'provider_artist_id' => $track->artistId], ['name' => $track->artistName]);
        $album = Album::query()->firstOrCreate(['provider_id' => $provider, 'provider_album_id' => $track->albumId], ['name' => $track->albumName, 'image_url' => $track->coverUrl]);
        $song = Song::query()->firstOrCreate(
            ['provider_id' => $provider, 'provider_track_id' => $track->id],
            ['name' => $track->name, 'length' => $track->durationMs, 'album_id' => $album->id],
        );
        $song->artists()->syncWithoutDetaching([$artist->id]);

        return $song;
    }
}
