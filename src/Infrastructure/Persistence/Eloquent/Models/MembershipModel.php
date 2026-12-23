<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Modules\Memberships\Domain\Enums\MembershipPeriodType;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\HidesBlockedMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\TellsWhetherItChanged;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;

/**
 * @property string $id
 * @property string $member_id
 * @property MembershipPeriodType $period_type
 * @property Carbon $start_date
 * @property Carbon $end_date
 * @property MembershipStatus $status
 * @property Carbon|null $activated_at
 * @property Carbon|null $cancelled_at
 * @property Carbon|null $expired_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon $updated_at
 * @property-read MemberModel $member
 * @property-read Collection<int, MembershipFeeModel> $fees
 */
final class MembershipModel extends Model
{
    use HasUuids;
    use HidesBlockedMembers;
    use StoresInstantsInStorageTimezone;
    use TellsWhetherItChanged;

    protected $table = 'memberships_memberships';

    protected $keyType = 'string';

    public $incrementing = false;

    protected static function booted(): void
    {
        self::creating(function (MembershipModel $membership): void {
            $membership->status ??= MembershipStatus::Pending;

            // Set activated_at if creating with Active status
            if ($membership->status === MembershipStatus::Active && $membership->activated_at === null) {
                $membership->activated_at = now();
            }
        });

        self::updating(function (MembershipModel $membership): void {
            // Set activated_at when status changes to Active
            if ($membership->isDirty('status') && $membership->status === MembershipStatus::Active && $membership->activated_at === null) {
                $membership->activated_at = now();
            }

            // Set expired_at when status changes to Expired: the day it became expired (by hand,
            // or by the daily command after its end), which years as a member count up to;
            // reactivating one clears it
            if ($membership->isDirty('status') && $membership->status === MembershipStatus::Expired && $membership->expired_at === null) {
                $membership->expired_at = now();
            }

            if ($membership->isDirty('status') && $membership->status === MembershipStatus::Active) {
                $membership->expired_at = null;
            }

            // Set cancelled_at when status changes to Cancelled
            if ($membership->isDirty('status') && $membership->status === MembershipStatus::Cancelled && $membership->cancelled_at === null) {
                $membership->cancelled_at = now();
            }
        });
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'member_id',
        'period_type',
        'start_date',
        'end_date',
        'status',
        'activated_at',
        'cancelled_at',
        'expired_at',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'period_type' => MembershipPeriodType::class,
            'start_date' => 'date',
            'end_date' => 'date',
            'status' => MembershipStatus::class,
            'activated_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    /**
     * Null for a blocked record, unless it is asked for: the name is in there.
     *
     * @return BelongsTo<MemberModel, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(MemberModel::class, 'member_id');
    }

    /**
     * @return HasMany<MembershipFeeModel, $this>
     */
    public function fees(): HasMany
    {
        return $this->hasMany(MembershipFeeModel::class, 'membership_id')->withoutGlobalScope(WithoutBlockedMembers::class);
    }

    /**
     * In force on a day of the display zone: active, and between its first and last days, both included.
     * What makes somebody a member, for the association role and for the member count alike.
     *
     * @param  Builder<MembershipModel>  $query
     */
    public function scopeInForceOn(Builder $query, DateTimeInterface $day): void
    {
        $query
            ->where('status', MembershipStatus::Active->value)
            ->whereDate('start_date', '<=', $day->format('Y-m-d'))
            ->whereDate('end_date', '>=', $day->format('Y-m-d'));
    }

    /** What scopeInForceOn() asks the database, of a membership already read */
    public function isInForceOn(DateTimeInterface $day): bool
    {
        return $this->status === MembershipStatus::Active
            && $this->start_date->toDateString() <= $day->format('Y-m-d')
            && $this->end_date->toDateString() >= $day->format('Y-m-d');
    }

    /**
     * Leave out the memberships of members of the given types, deleted members included.
     *
     * @param  Builder<MembershipModel>  $query
     * @param  list<MemberType>  $types
     */
    public function scopeExcludingMemberTypes(Builder $query, array $types): void
    {
        if ($types === []) {
            return;
        }

        $query->whereDoesntHave('member', fn (Builder $member): Builder => $member
            ->withTrashed()
            ->withBlocked()
            ->whereIn('member_type', array_map(fn (MemberType $type): string => $type->value, $types)));
    }
}
