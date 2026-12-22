<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Database\Query\Builder as QueryBuilder;
use LogicException;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Keeps the record of whoever left the association out of every query (memberships#122, art. 32
 * LOPDGDD), with its periods and fees: the only place that says which records are blocked. One that
 * left (inactive or expelled), was deleted or is anonymized.
 *
 * It fails closed: a query that says nothing never sees them. Whoever needs them asks with
 * withBlocked(), and shows them only to whoever holds `memberships:members.view_blocked`.
 *
 * @implements Scope<Model>
 */
final class WithoutBlockedMembers implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        match (true) {
            $model instanceof MemberModel => self::visible($builder->getQuery(), $model->getTable().'.'),
            $model instanceof MembershipModel => $builder->whereIn($model->qualifyColumn('member_id'), self::visibleMembers(...)),
            $model instanceof MembershipFeeModel => $builder->whereIn($model->qualifyColumn('membership_id'), static fn (QueryBuilder $periods): QueryBuilder => $periods
                ->select('id')
                ->from('memberships_memberships')
                ->whereIn('member_id', self::visibleMembers(...))),
            default => throw new LogicException('Not a record of a member: '.$model::class),
        };
    }

    /**
     * On a query that asked for them, leaves them out again.
     *
     * @param  Builder<MemberModel>  $query
     * @return Builder<MemberModel>
     */
    public function leaveOut(Builder $query): Builder
    {
        $this->apply($query, $query->getModel());

        return $query;
    }

    /** Only the blocked ones, on a query that already asked for them with withBlocked() */
    public static function only(QueryBuilder $query): void
    {
        $query->where(static fn (QueryBuilder $blocked): QueryBuilder => $blocked
            ->whereIn('status', MemberStatus::leftValues())
            ->orWhereNotNull('deleted_at')
            ->orWhereNotNull('anonymized_at'));
    }

    private static function visibleMembers(QueryBuilder $members): void
    {
        self::visible($members->select('id')->from('memberships_members'));
    }

    private static function visible(QueryBuilder $members, string $table = ''): void
    {
        $members
            ->whereNotIn($table.'status', MemberStatus::leftValues())
            ->whereNull($table.'deleted_at')
            ->whereNull($table.'anonymized_at');
    }
}
