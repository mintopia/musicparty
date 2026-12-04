<?php

namespace App\Http\Resources;

use App\Services\Artwork\ArtworkUrls;
use App\Services\Music\Data\ArtistRef;
use App\Services\Requests\TrackAnnotation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property TrackAnnotation $resource
 */
class TrackAnnotationResource extends JsonResource
{
    public static $wrap;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $annotation = $this->resource;
        $track = $annotation->track;

        return [
            'provider_id' => $track->providerId,
            'id' => $track->id,
            'name' => $track->name,
            'duration_ms' => $track->durationMs,
            'explicit' => $track->explicit,
            'external_url' => $annotation->externalUrl,
            'provider_name' => $annotation->providerName,
            'album' => [
                'id' => $track->album->id,
                'name' => $track->album->name,
                'image_url' => app(ArtworkUrls::class)->url($track->album->imageUrl),
            ],
            'artists' => array_map(
                fn (ArtistRef $artist): array => ['id' => $artist->id, 'name' => $artist->name],
                $track->artists,
            ),
            'queue' => [
                'in_queue' => $annotation->upcoming,
                'upcoming_id' => $annotation->upcomingId,
                'score' => $annotation->score,
                'vote' => $annotation->vote,
                'requested_by' => $annotation->user,
                'requested_by_you' => $annotation->requestedByViewer,
                'requested_ago' => $annotation->requestedAgo,
                'others_voted' => $annotation->othersVoted,
            ],
            'eligibility' => [
                'allowed' => $annotation->allowed,
                'outcome' => $annotation->flagged ? 'flag' : ($annotation->allowed ? 'allow' : 'reject'),
                'reason' => $annotation->reason,
            ],
            'awaiting_approval' => $annotation->awaitingApproval,
            'decoration' => $annotation->decoration,
        ];
    }
}
