<?php

namespace App\Models;

use App\Enums\NotificationDestination;
use App\Enums\NotificationEvent;
use Database\Factories\PartyNotificationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Notification: a Party's address and on/off switch for one event.
 *
 * @property int $id
 * @property int $party_id
 * @property string $integration
 * @property NotificationEvent $event
 * @property string|null $url
 * @property bool $enabled
 * @property string|null $disabled_reason
 * @property Carbon|null $last_sent_at
 * @property string|null $last_error
 * @property Carbon|null $last_error_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Party $party
 */
#[Fillable(['party_id', 'integration', 'event', 'url', 'enabled', 'disabled_reason', 'last_sent_at', 'last_error', 'last_error_at'])]
class PartyNotification extends Model
{
    /** @use HasFactory<PartyNotificationFactory> */
    use HasFactory;

    public const string INTEGRATION_WEBHOOK = 'webhook';

    protected $hidden = ['url'];

    protected function casts(): array
    {
        return [
            'event' => NotificationEvent::class,
            'url' => 'encrypted',
            'enabled' => 'boolean',
            'last_sent_at' => 'datetime',
            'last_error_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function destination(): ?NotificationDestination
    {
        return $this->url === null || $this->url === '' ? null : NotificationDestination::detect($this->url);
    }

    public function isDeliverable(): bool
    {
        return $this->enabled && $this->url !== null && $this->url !== '';
    }
}
