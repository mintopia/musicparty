<?php

namespace App\Services\Notifications\Messages;

use App\Models\Album;
use App\Models\Artist;
use App\Models\Song;
use App\Models\UpcomingSong;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Unsaved records that let the real messages render a made-up Request for Send test.
 */
final class SampleRecords
{
    public static function request(): UpcomingSong
    {
        $song = (new Song)->forceFill(['name' => 'Sample Track', 'provider_id' => 'sample', 'provider_track_id' => 'sample-track', 'length' => 180000]);
        $song->setRelation('album', (new Album)->forceFill(['name' => 'Sample Album', 'image_url' => '']));
        $song->setRelation('artists', new Collection([(new Artist)->forceFill(['name' => 'Sample Artist'])]));

        $request = (new UpcomingSong)->forceFill(['flag_reason' => 'Sample reason']);
        $request->setRelation('song', $song);
        $request->setRelation('user', self::user('Sample Guest'));

        return $request;
    }

    public static function user(string $nickname): User
    {
        return (new User)->forceFill(['nickname' => $nickname]);
    }
}
