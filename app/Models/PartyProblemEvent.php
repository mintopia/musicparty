<?php

namespace App\Models;

use App\Enums\ProblemState;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One Dashboard attention issue starting or clearing for a Party. The latest event per code is the last-known state.
 *
 * @property int $id
 * @property int $party_id
 * @property string $code
 * @property ProblemState $kind
 * @property string $fact
 * @property string $detail
 * @property Carbon|null $created_at
 * @property-read Party $party
 */
#[Fillable(['party_id', 'code', 'kind', 'fact', 'detail'])]
class PartyProblemEvent extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['kind' => ProblemState::class];
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }
}
