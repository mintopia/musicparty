<?php

use App\Models\Party;
use App\Models\User;
use App\Mods\PartyMods;
use App\Mods\Trust\TrustScores;
use App\Services\Queue\QueueListing;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Cookie\CookieValuePrefix;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

mt_srand(552);
$now = now();
$ts = fn ($c) => $c->format('Y-m-d H:i:s');
$rid = fn ($n = 22) => substr(str_replace(['+', '/', '='], '', base64_encode(random_bytes(32))), 0, $n);
$word = fn () => ['Neon', 'Echo', 'Velvet', 'Static', 'Golden', 'Midnight', 'Paper', 'Electric', 'Silent', 'Wild', 'Broken', 'Ocean', 'Fire', 'Glass', 'Summer'][mt_rand(0, 14)];

const LOAD_CLIENT_SESSIONS = 60;

$roles = DB::table('party_member_roles')->pluck('id', 'code');

if (! Party::whereCode('SLAN')->exists()) {
    DB::transaction(function () use ($now, $ts, $rid, $word, $roles): void {
        $users = [];
        for ($i = 0; $i < 248; $i++) {
            $users[] = ['nickname' => "player{$i}", 'first_login' => 0, 'terms_agreed_at' => $ts($now->copy()->subDays(3)), 'last_login' => $ts($now), 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        DB::table('users')->insert($users);
        $userIds = DB::table('users')->where('nickname', 'like', 'player%')->orderBy('id')->pluck('id')->all();

        $artistRows = [];
        for ($i = 0; $i < 400; $i++) {
            $artistRows[] = ['provider_id' => 'spotify', 'provider_artist_id' => $rid(), 'name' => $word().' '.$word().' '.$i, 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        DB::table('artists')->insert($artistRows);
        $artistIds = DB::table('artists')->orderBy('id')->pluck('id')->all();

        $albums = [];
        for ($i = 0; $i < 900; $i++) {
            $albums[] = ['provider_id' => 'spotify', 'provider_album_id' => $rid(), 'name' => $word().' '.$word(), 'image_url' => 'https://i.scdn.co/image/'.$rid(40), 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        DB::table('albums')->insert($albums);
        $albumIds = DB::table('albums')->orderBy('id')->pluck('id')->all();

        $songs = [];
        for ($i = 0; $i < 1300; $i++) {
            $songs[] = ['provider_id' => 'spotify', 'provider_track_id' => $rid(), 'name' => $word().' '.$word().' '.$word(), 'length' => mt_rand(120000, 300000), 'album_id' => $albumIds[$i % 900], 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        foreach (array_chunk($songs, 500) as $chunk) {
            DB::table('songs')->insert($chunk);
        }
        $songIds = DB::table('songs')->orderBy('id')->pluck('id')->all();
        $pivot = [];
        foreach ($songIds as $i => $songId) {
            $pivot[] = ['artist_id' => $artistIds[$i % 400], 'song_id' => $songId, 'created_at' => $ts($now), 'updated_at' => $ts($now)];
            if ($i % 4 === 0) {
                $pivot[] = ['artist_id' => $artistIds[($i * 7 + 13) % 400], 'song_id' => $songId, 'created_at' => $ts($now), 'updated_at' => $ts($now)];
            }
        }
        foreach (array_chunk($pivot, 500) as $chunk) {
            DB::table('artist_song')->insert($chunk);
        }

        $partyId = DB::table('parties')->insertGetId(['code' => 'SLAN', 'name' => 'StratLAN 2026', 'user_id' => $userIds[0], 'active' => 1, 'song_id' => $songIds[1299], 'song_started_at' => $ts($now->copy()->subMinute()), 'provider_id' => 'spotify', 'allow_requests' => 1, 'downvotes' => 1, 'created_at' => $ts($now->copy()->subDays(3)), 'updated_at' => $ts($now)]);
        $members = [];
        foreach ($userIds as $i => $userId) {
            $members[] = ['user_id' => $userId, 'party_id' => $partyId, 'role_id' => $i < 6 ? $roles['owner'] : $roles['user'], 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        DB::table('party_members')->insert($members);

        $played = [];
        for ($i = 0; $i < 1000; $i++) {
            $played[] = ['song_id' => $songIds[200 + ($i % 1099)], 'party_id' => $partyId, 'played_at' => $ts($now->copy()->subMinutes(4 * (1000 - $i))), 'likes' => 0, 'dislikes' => 0, 'created_at' => $ts($now), 'updated_at' => $ts($now)];
        }
        foreach (array_chunk($played, 500) as $chunk) {
            DB::table('played_songs')->insert($chunk);
        }
        $playedIds = DB::table('played_songs')->where('party_id', $partyId)->pluck('id')->all();
        $ratings = [];
        foreach ($playedIds as $playedId) {
            foreach (array_rand(array_flip($userIds), mt_rand(2, 6)) as $userId) {
                $ratings[] = ['played_song_id' => $playedId, 'user_id' => $userId, 'value' => mt_rand(1, 100) <= 85 ? 1 : -1, 'created_at' => $ts($now), 'updated_at' => $ts($now)];
            }
        }
        foreach (array_chunk($ratings, 1000) as $chunk) {
            DB::table('song_ratings')->insert($chunk);
        }

        for ($i = 0; $i < 190; $i++) {
            $created = $now->copy()->subMinutes(mt_rand(5, 600));
            $requester = $userIds[mt_rand(0, 247)];
            $usId = DB::table('upcoming_songs')->insertGetId(['party_id' => $partyId, 'song_id' => $songIds[$i], 'user_id' => $requester, 'score' => 0, 'upvotes' => 0, 'downvotes' => 0, 'created_at' => $ts($created), 'updated_at' => $ts($created)]);
            $votes = [];
            foreach ((array) array_rand(array_flip($userIds), mt_rand(1, 12)) as $voter) {
                $votes[] = ['upcoming_song_id' => $usId, 'user_id' => $voter, 'value' => mt_rand(1, 100) <= 92 ? 1 : -1, 'created_at' => $ts($created), 'updated_at' => $ts($created)];
            }
            DB::table('votes')->insert($votes);
            $up = count(array_filter($votes, fn ($v) => $v['value'] > 0));
            DB::table('upcoming_songs')->where('id', $usId)->update(['upvotes' => $up, 'downvotes' => count($votes) - $up, 'score' => $up - (count($votes) - $up)]);
        }
    });

}

$party = Party::whereCode('SLAN')->firstOrFail();
app(PartyMods::class)->enable($party, 'trust');
try {
    app(PartyMods::class)->enable($party, 'whamageddon');
} catch (Throwable $e) {
    echo 'whamageddon onEnable: '.$e->getMessage()."\n";
}
app(TrustScores::class)->recalculate($party);
QueueListing::forget($party->id);

$cookieName = config('session.cookie');
$out = [];
foreach (User::where('nickname', 'like', 'player%')->orderBy('id')->limit(LOAD_CLIENT_SESSIONS)->get() as $user) {
    $session = app('session')->driver();
    $session->setId(null);
    $session->start();
    $session->put(Auth::guard('web')->getName(), $user->id);
    $session->save();
    $value = Crypt::encrypt(CookieValuePrefix::create($cookieName, Crypt::getKey()).$session->getId(), false);
    $out[] = ['user_id' => $user->id, 'token' => $session->token(), 'cookie' => $cookieName.'='.urlencode($value)];
}
file_put_contents('/perf/sessions.json', json_encode($out));
echo "party {$party->id} code {$party->code}, sessions ".count($out)."\n";
