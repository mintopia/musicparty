<?php

namespace App\Http\Resources\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\PaginatedResourceResponse;
use Illuminate\Pagination\LengthAwarePaginator;

class QueuePageResponse extends PaginatedResourceResponse
{
    /**
     * The framework calls the paginator's toArray(), which serialises every row only to discard it.
     *
     * @param  Request  $request
     * @return array{links: array<string, string|null>, meta: array<string, mixed>}
     */
    protected function paginationInformation($request)
    {
        /** @var LengthAwarePaginator<int, mixed> $page */
        $page = $this->resource->resource;

        $paginated = [
            'current_page' => $page->currentPage(),
            'first_page_url' => $page->url(1),
            'from' => $page->firstItem(),
            'last_page' => $page->lastPage(),
            'last_page_url' => $page->url($page->lastPage()),
            'links' => $page->linkCollection()->toArray(),
            'next_page_url' => $page->nextPageUrl(),
            'path' => $page->path(),
            'per_page' => $page->perPage(),
            'prev_page_url' => $page->previousPageUrl(),
            'to' => $page->lastItem(),
            'total' => $page->total(),
        ];

        return [
            'links' => $this->paginationLinks($paginated),
            'meta' => $this->meta($paginated),
        ];
    }
}
