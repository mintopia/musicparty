<?php

namespace App\Http\Resources\V1;

use App\Models\PlayedSong;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin PlayedSong
 */
class PlayedSongResource extends JsonResource
{
    protected ?object $augmentedData = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->toApi();
        $data['rated'] = $this->augmentedData->rating->value ?? null;

        return $data;
    }

    public function augment(?object $data = null): void
    {
        $this->augmentedData = $data;
    }
}
