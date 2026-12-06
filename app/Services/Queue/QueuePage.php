<?php

namespace App\Services\Queue;

use Illuminate\Pagination\LengthAwarePaginator;

/**
 * @extends LengthAwarePaginator<int, mixed>
 */
class QueuePage extends LengthAwarePaginator
{
    /**
     * Metadata only: the resource collection serialises the rows itself, and the framework discards this `data`.
     *
     * @return array<int, mixed>
     */
    public function toArray(): array
    {
        return [ // @phpstan-ignore return.type
            'current_page' => $this->currentPage(),
            'data' => [],
            'first_page_url' => $this->url(1),
            'from' => $this->firstItem(),
            'last_page' => $this->lastPage(),
            'last_page_url' => $this->url($this->lastPage()),
            'links' => $this->linkCollection()->toArray(),
            'next_page_url' => $this->nextPageUrl(),
            'path' => $this->path(),
            'per_page' => $this->perPage(),
            'prev_page_url' => $this->previousPageUrl(),
            'to' => $this->lastItem(),
            'total' => $this->total(),
        ];
    }
}
