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

    protected ?int $position = null;

    /** @var array{held: bool, random_order?: bool}|null */
    protected ?array $queueState = null;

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
        if ($this->position !== null) {
            $data['position'] = $this->position;
        }
        if ($this->queueState !== null) {
            $data += $this->queueState;
        }

        return $data;
    }

    /**
     * @param  array{held: bool, random_order?: bool}|null  $state
     */
    public function queueState(?array $state): void
    {
        $this->queueState = $state;
    }

    /**
     * @param  array{position: int, held: bool, random_order?: bool}|null  $placement
     */
    public function placement(?array $placement): void
    {
        $this->position = $placement['position'] ?? null;
        $this->queueState = $placement === null ? null : ['held' => $placement['held']] + (isset($placement['random_order']) ? ['random_order' => $placement['random_order']] : []);
    }

    public function augment(?object $data = null): void
    {
        $this->augmentedData = $data;
    }
}
