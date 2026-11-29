<?php

namespace App\Models;

use Database\Factories\PartyMemberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $role_id
 * @property int $party_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Party $party
 * @property-read PartyMemberRole $role
 * @property-read User $user
 *
 * @method static \Database\Factories\PartyMemberFactory factory($count = null, $state = [])
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember newModelQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember newQuery()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember query()
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember whereCreatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember whereId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember wherePartyId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember whereRoleId($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember whereUpdatedAt($value)
 * @method static \Illuminate\Database\Eloquent\Builder<static>|PartyMember whereUserId($value)
 *
 * @mixin \Eloquent
 */
#[Fillable(['party_id', 'user_id', 'role_id'])]
class PartyMember extends Model
{
    /** @use HasFactory<PartyMemberFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<PartyMemberRole, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(PartyMemberRole::class);
    }

    /** @return BelongsTo<Party, $this> */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function isBanned(): bool
    {
        return $this->role->code === 'banned';
    }

    public function isOwner(): bool
    {
        return $this->role->code === 'owner';
    }
}
