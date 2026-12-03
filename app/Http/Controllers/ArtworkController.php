<?php

namespace App\Http\Controllers;

use App\Services\Artwork\ArtworkFetcher;
use App\Services\Artwork\ArtworkUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ArtworkController extends Controller
{
    public function __invoke(Request $request, ArtworkUrls $urls, ArtworkFetcher $fetcher, string $signature, string $encoded): Response|RedirectResponse|StreamedResponse
    {
        $source = $urls->resolve($signature, $encoded);
        if ($source === null || ! $urls->isAllowed($source)) {
            return response('', 404);
        }
        if (! $urls->enabled()) {
            return redirect()->away($source);
        }

        $path = $fetcher->path($source);
        if ($path === null) {
            return redirect()->away($source);
        }

        $etag = '"'.ArtworkFetcher::key($source).'"';
        $headers = [
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($request->header('If-None-Match') === $etag) {
            return response('', 304, $headers);
        }

        return $fetcher->disk()->response($path, null, $headers);
    }
}
