<?php

namespace App\Core\Employees\Models;

use App\Core\Tenancy\BelongsToTenant;
use App\Core\Users\Models\Membership;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Link de primeiro acesso (PB13): a pessoa cria a própria senha. Uso único, com prazo.
 *
 * @property int $id
 * @property int $membership_id
 * @property Carbon $expires_at
 * @property Carbon|null $used_at
 * @property Carbon|null $revoked_at
 * @property-read Membership $membership
 */
#[Fillable(['membership_id', 'token_hash', 'expires_at', 'used_at', 'revoked_at', 'created_by'])]
#[Hidden(['token_hash'])]
class FirstAccessToken extends Model
{
    use BelongsToTenant;

    public function isOpen(): bool
    {
        return $this->used_at === null && $this->revoked_at === null && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }
}
