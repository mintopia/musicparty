<?php

namespace App\Jobs;

use App\Enums\NotificationResult;
use App\Metrics\OperationalMetrics;
use App\Models\PartyNotification;
use App\Services\Notifications\NotificationOutcomes;
use App\Services\Notifications\NotificationRequestBuilder;
use App\Services\Notifications\NotificationSender;
use App\Support\Outbound\UnsafeEndpointException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use RuntimeException;

class DeliverNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public bool $deleteWhenMissingModels = true;

    public int $maxExceptions = 5;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120, 300];
    }

    /**
     * Bounded by time, not a try count, so rate-limit releases do not use up retries.
     */
    public function retryUntil(): \DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(public PartyNotification $notification, public int $subjectId, public array $context = [])
    {
        $this->onQueue('default');
    }

    public function handle(NotificationRequestBuilder $builder, NotificationSender $sender, NotificationOutcomes $outcomes, OperationalMetrics $metrics): void
    {
        $notification = $this->notification->fresh(['party']);
        if ($notification === null || ! $notification->isDeliverable()) {
            return;
        }

        $message = $notification->event->message($notification->party, $this->subjectId, $this->context);
        if (! $message->isCurrent()) {
            return;
        }

        try {
            $response = $sender->send($builder->build($notification, $message));
        } catch (UnsafeEndpointException $e) {
            $metrics->notificationDelivery($notification->event, NotificationResult::Failed);
            $outcomes->failed($notification, $e->getMessage());

            return;
        } catch (ConnectionException $e) {
            $metrics->notificationDelivery($notification->event, NotificationResult::Failed);
            $outcomes->failed($notification, NotificationOutcomes::CONNECTION_ERROR);

            throw $e;
        }

        if ($response->successful()) {
            $metrics->notificationDelivery($notification->event, NotificationResult::Sent);
            $outcomes->sent($notification);

            return;
        }

        $metrics->notificationDelivery($notification->event, NotificationResult::Failed);
        $outcomes->failed($notification, $outcomes->describe($response), $response);
        if ($outcomes->isGone($notification, $response)) {
            return;
        }

        if ($response->status() === 429) {
            $this->release($outcomes->retryAfter($response));

            return;
        }

        throw new RuntimeException($outcomes->describe($response));
    }
}
