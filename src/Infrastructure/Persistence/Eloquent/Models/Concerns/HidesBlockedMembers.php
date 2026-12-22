<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;

/**
 * @phpstan-require-extends Model
 */
trait HidesBlockedMembers
{
    protected static function bootHidesBlockedMembers(): void
    {
        static::addGlobalScope(new WithoutBlockedMembers);
    }

    /**
     * What belongs to blocked records too (deleted ones besides need withTrashed()). Never for a list
     * or a page that does not check `memberships:members.view_blocked`.
     *
     * @param  Builder<static>  $query
     */
    public function scopeWithBlocked(Builder $query): void
    {
        $query->withoutGlobalScope(WithoutBlockedMembers::class);
    }
}
