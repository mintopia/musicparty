<?php

use App\Services\Music\Data\AlbumRef;
use App\Services\Music\Data\AlbumSummary;
use App\Services\Music\Data\Artist;
use App\Services\Music\Data\ArtistRef;
use App\Services\Music\Data\Track;
use App\Services\Search\TopResultPicker;

function pickTrack(string $name, string ...$artists): Track
{
    return new Track('spotify', 'id-'.md5($name.implode('', $artists)), $name, 1000, false, true, new AlbumRef('al', 'Album', null), array_map(fn (string $a): ArtistRef => new ArtistRef('ar-'.md5($a), $a), $artists));
}

function pickArtist(string $name): Artist
{
    return new Artist(new ArtistRef('ar-'.md5($name), $name), null);
}

function pickAlbum(string $name): AlbumSummary
{
    return new AlbumSummary(new AlbumRef('al-'.md5($name), $name, null), 'album', [], null);
}

it('picks the top result from tracks, albums and artists', function (string $query, array $tracks, array $albums, array $artists, ?string $expected) {
    $pick = TopResultPicker::pick($query, $tracks, $albums, $artists);

    expect($pick === null ? null : $pick['type']->value.':'.$pick['index'])->toBe($expected);
})->with(function () {
    $hotel = pickTrack('Hotel California - 2013 Remaster', 'Eagles');
    $covers = pickTrack('Hotel California', 'Gipsy Kings');
    $one = pickTrack('One', 'Metallica');
    $other = pickTrack('Nothing Else Matters', 'Metallica');
    $wham = pickTrack('Last Christmas', 'Wham!');
    $cover = pickTrack('Last Christmas', 'Some Cover Band');

    return [
        'artist name only' => ['eagles', [$hotel, pickTrack('Take It Easy', 'Eagles')], [], [pickArtist('Eagles Tribute'), pickArtist('Eagles')], 'artist:1'],
        'artist with article, case and accents' => ['the EAGLES', [$hotel], [], [pickArtist('Eagles')], 'artist:0'],
        'metallica' => ['metallica', [$one, $other], [], [pickArtist('Metallica')], 'artist:0'],
        'title and artist words stay a track' => ['one metallica', [$other, $one], [], [pickArtist('Metallica')], 'track:1'],
        'title equal to the artist query stays a track' => ['hotel california', [$covers, $hotel], [], [pickArtist('Hotel California')], 'track:0'],
        'remaster noise ignored' => ['hotel california', [pickTrack('Take It Easy', 'Eagles'), $hotel], [], [], 'track:1'],
        'provider order kept on equal matches' => ['hotel california', [$covers, $hotel], [], [], 'track:0'],
        'title then artist' => ['hotel california eagles', [$covers, $hotel], [], [], 'track:1'],
        'artist then title' => ['eagles hotel california', [$covers, $hotel], [], [], 'track:1'],
        'wham last christmas' => ['last christmas wham', [$cover, $wham], [], [], 'track:1'],
        'start of title beats contains' => ['california', [pickTrack('Hotel California', 'Eagles'), pickTrack('California Dreamin', 'The Mamas')], [], [], 'track:1'],
        'defaults to the first track' => ['zzz', [$one, $other], [], [pickArtist('Metallica')], 'track:0'],
        'album with exact name and no matching track' => ['black album', [$one], [pickAlbum('The Black Album')], [], 'album:0'],
        'album loses to a track titled the same' => ['closing time', [pickTrack('Closing Time', 'Semisonic')], [pickAlbum('Closing Time')], [], 'track:0'],
        'artist wins over album' => ['semisonic', [$one], [pickAlbum('Semisonic')], [pickArtist('Semisonic')], 'artist:0'],
        'feat noise ignored' => ['glory', [pickTrack('Other', 'X'), pickTrack('Glory (feat. Someone)', 'Y')], [], [], 'track:1'],
        'radio edit ignored' => ['sandstorm', [pickTrack('Other', 'X'), pickTrack('Sandstorm - Radio Edit', 'Darude')], [], [], 'track:1'],
        'no tracks but an exact artist' => ['eagles', [], [], [pickArtist('Eagles')], 'artist:0'],
        'no tracks and no exact match' => ['eagles', [], [pickAlbum('Other')], [pickArtist('Other')], null],
        'nothing at all' => ['eagles', [], [], [], null],
        'punctuation-only query' => ['!!!', [$one], [], [], 'track:0'],
    ];
});

it('normalises case, accents, punctuation, articles and title noise', function (string $input, string $expected) {
    expect(TopResultPicker::normalise($input))->toBe($expected);
})->with([
    ['The Beatles', 'beatles'],
    ['Beyoncé', 'beyonce'],
    ["Don't Stop!", 'dont stop'],
    ['Hotel California - 2013 Remaster', 'hotel california'],
    ['Hotel California (Remastered)', 'hotel california'],
    ['Song [feat. Someone]', 'song'],
    ['Sandstorm - Radio Edit', 'sandstorm'],
]);
