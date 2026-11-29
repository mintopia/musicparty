<?php

namespace App\Http\Resources\V1;

use App\Models\UpcomingSong;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UpcomingSong
 */
class UpcomingSongResource extends JsonResource
{
    protected ?object $augmentedData = null;

    /** @var array{position: int, held: bool, random_order?: bool}|null */
    protected ?array $placement = null;

    /**
     * @param  array{position: int, held: bool, random_order?: bool}|null  $placement
     */
    public static function forQueue(UpcomingSong $song, ?array $placement, ?object $augmented = null): self
    {
        $resource = new self($song);
        $resource->placement = $placement;
        $resource->augmentedData = $augmented;

        return $resource;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->toApi();
        $data['id'] = $this->id;
        $data['created_at'] = $this->created_at?->toIso8601String();
        $data['updated_at'] = $this->updated_at?->toIso8601String();
        $data['vote'] = $this->augmentedData->vote->value ?? null;
        $data['user'] = $this->user->nickname ?? null;

        return $data + ($this->placement ?? []);
    }

    public function augment(?object $data = null): void
    {
        $this->augmentedData = $data;
    }
}
