<?php

namespace App\Http\Resources\V1\Collections;

use App\Http\Resources\V1\QueuePageResponse;
use App\Http\Resources\V1\UpcomingSongResource;
use App\Models\UpcomingSong;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Support\Collection;

class UpcomingSongResourceCollection extends ResourceCollection
{
    /** @var Collection<int, UpcomingSong> */
    public $collection;

    /** @var array<int, object> */
    protected array $augmentedData = [];

    /** @var array<int, array{position: int, held: bool, random_order?: bool}> */
    protected array $placements = [];

    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'data' => $this->collection->map(fn (UpcomingSong $item) => UpcomingSongResource::forQueue($item, $this->placements[$item->id] ?? null, $this->augmentedData[$item->id] ?? null)),
        ];
    }

    /**
     * @param  Request  $request
     */
    protected function preparePaginatedResponse($request)
    {
        return new QueuePageResponse($this)->toResponse($request);
    }

    /**
     * @param  array<int, array{position: int, held: bool, random_order?: bool}>  $placements
     */
    public function placements(array $placements): void
    {
        $this->placements = $placements;
    }

    /**
     * @param  array<int, object>  $data
     */
    public function augment(array $data = []): void
    {
        $this->augmentedData = $data;
    }
}
