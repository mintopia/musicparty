<?php

namespace App\Services\Demo;

readonly class DemoTrack
{
    public function __construct(
        public string $id,
        public string $name,
        public int $durationMs,
        public string $albumId,
        public string $albumName,
        public string $artistId,
        public string $artistName,
        public string $coverUrl,
    ) {}
}
