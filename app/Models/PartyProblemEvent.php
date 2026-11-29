<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Dashboard attention issue starting or clearing for a Party. The latest event per code is the last-known state.
 *
 * @property int $id
 * @property int $party_id
 * @property string $code
 * @property string $kind
 * @property string $fact
 * @property string $detail
 * @property Carbon|null $created_at
 * @property-read Party $party
 */
class PartyProblemEvent extends Model
{
    public const string STARTED = 'started';

    public const string CLEARED = 'cleared';

    public const UPDATED_AT = null;

    protected $fillable = ['party_id', 'code', 'kind', 'fact', 'detail'];

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
