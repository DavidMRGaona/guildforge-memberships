<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Persistence\Eloquent\Models;

use App\Infrastructure\Persistence\Eloquent\Concerns\StoresInstantsInStorageTimezone;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Modules\Memberships\Application\Services\MemberNumberGeneratorInterface;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\HidesBlockedMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\TellsWhetherItChanged;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;
use Modules\Memberships\Infrastructure\Privacy\SharedAddresses;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * @property string $id
 * @property string $member_number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
 * @property bool $email_is_shared whether several people use the address
 * @property string|null $phone
 * @property Carbon|null $birth_date
 * @property string|null $address
 * @property MemberType $member_type
 * @property MemberStatus $status
 * @property string|null $user_id
 * @property string|null $notes
 * @property Carbon $joined_at
 * @property Carbon|null $left_on the day they left, or the latest it may have been when left_by is set
 * @property Carbon|null $left_by only when nobody kept the day they left: they had by this one
 * @property Carbon|null $anonymized_at
 * @property Carbon|null $created_at
 * @property Carbon $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string $full_name
 * @property-read UserModel|null $user
 * @property-read Collection<int, MembershipModel> $memberships
 */
final class MemberModel extends Model
{
    use HasUuids;
    use HidesBlockedMembers;
    use SoftDeletes;
    use StoresInstantsInStorageTimezone;
    use TellsWhetherItChanged;

    protected $table = 'memberships_members';

    protected $keyType = 'string';

    public $incrementing = false;

    /** While correctLeavingDay() saves: somebody says that the day is the real one, whichever it is */
    private bool $isLeavingDayGiven = false;

    protected static function booted(): void
    {
        self::creating(function (MemberModel $member): void {
            if ($member->getAttribute('member_number') === null) {
                /** @var MemberNumberGeneratorInterface $generator */
                $generator = app(MemberNumberGeneratorInterface::class);
                $member->member_number = $generator->generate()->value;
            }
        });

        // The day they left goes with the status that says so, and away with it
        self::saving(function (MemberModel $member): void {
            if ($member->isBlocked()) {
                $member->keepDayOfLeaving();
            } else {
                $member->left_on = null;
                $member->left_by = null;
            }
        });

        // Before it is written: if that failed, the others would only be marked for nothing
        self::updating(static function (MemberModel $member): void {
            $before = $member->getOriginal('email');

            if (SharedAddresses::key($before) !== SharedAddresses::key($member->email)) {
                SharedAddresses::leave($member->id, $before);
            }

            $account = $member->getOriginal('user_id');

            // Taken off or changed for another: linked by mistake, the next one proves nothing of it
            if ($account !== null && $member->isDirty('user_id')
                && SharedAddresses::neverProvedBy($account, $member->email)) {
                $member->email_is_shared = true;
            }
        });

        self::deleting(static fn (MemberModel $member) => SharedAddresses::leave($member->id, $member->getOriginal('email')));

        // Deleting writes its own columns only
        self::deleting(function (MemberModel $member): void {
            if (! $member->isForceDeleting() && $member->left_on === null) {
                $member->keepDayOfLeaving();
                // Only while the row has none: somebody may have given the real one since this copy was read
                $row = $member->newQueryWithoutScopes()->whereKey($member->getKey());
                $isWritten = (clone $row)->whereNull('left_on')->update([
                    'left_on' => $member->left_on?->toDateString(),
                    'left_by' => $member->left_by?->toDateString(),
                ]) > 0;

                if (! $isWritten) {
                    $stored = $row->first();
                    $member->left_on = $stored?->left_on;
                    $member->left_by = $stored?->left_by;
                }

                $member->syncOriginalAttributes(['left_on', 'left_by']);
            }
        });
    }

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'member_number',
        'first_name',
        'last_name',
        'email',
        'email_is_shared',
        'phone',
        'birth_date',
        'address',
        'member_type',
        'status',
        'user_id',
        'notes',
        'joined_at',
        'left_on',
        'anonymized_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = [
        'email_is_shared' => false,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_is_shared' => 'boolean',
            'birth_date' => 'date',
            'member_type' => MemberType::class,
            'status' => MemberStatus::class,
            'joined_at' => 'datetime',
            'left_on' => 'date',
            'left_by' => 'date',
            'anonymized_at' => 'datetime',
        ];
    }

    /**
     * Every record, blocked and deleted ones included: for what must count them all (numbers, accounts
     * already linked, roles), never for what somebody sees.
     *
     * @return Builder<self>
     */
    public static function everyRecord(): Builder
    {
        return self::withTrashed()->withBlocked();
    }

    /** Whether WithoutBlockedMembers leaves it out */
    public function isBlocked(): bool
    {
        return $this->status->hasLeft() || $this->trashed() || $this->anonymized_at !== null;
    }

    /**
     * The day they left, never one to come; null while it is not blocked. The only answer to that question:
     * what is shown, exported and saved as that day reads it from here. The retention period counts from
     * retentionCountsFrom(), which is another day for some records without `left_on`.
     */
    public function leftOn(): ?DateTimeImmutable
    {
        if (! $this->isBlocked()) {
            return null;
        }

        return $this->left_on !== null ? CalendarDate::parse($this->left_on->toDateString()) : $this->dayItHadLeft();
    }

    /**
     * The day the retention period of a blocked record counts from: the one they left. One from before that
     * day was kept counts from the end of its last membership, which may be still to come: leftOn() says
     * today until then, and that day once it has come.
     */
    public function retentionCountsFrom(): ?DateTimeImmutable
    {
        return $this->isBlocked() && $this->left_on === null ? $this->lastKnownDay() : $this->leftOn();
    }

    /**
     * The first day they were surely no longer a member; null while it is not blocked. The one they left when
     * it is known (knowsWhenTheyLeft()) and, when it is not, the one the record already said so.
     *
     * Deleting the record of a member is how they left: nothing later counts. Before left_by was kept, writing
     * on one of those filled left_on with the end of their last membership.
     */
    public function goneBy(): ?DateTimeImmutable
    {
        if (! $this->isBlocked()) {
            return null;
        }

        $kept = $this->left_by ?? $this->left_on;
        $day = $kept !== null ? CalendarDate::parse($kept->toDateString()) : $this->dayLastWritten();

        return $this->deleted_at !== null && ! $this->status->hasLeft()
            ? min($day, CalendarDate::of($this->deleted_at))
            : $day;
    }

    /**
     * Whether goneBy() is the day they left. Of a record deleted while its status was still that of a
     * member it always is: deleting it is how they left.
     */
    public function knowsWhenTheyLeft(): bool
    {
        return ! $this->status->hasLeft() || ($this->left_on !== null && $this->left_by === null);
    }

    /**
     * Whether the day of a blocked record that is shown, leftOn(), is only the latest it may have been. The
     * same rule as onlyEstimatedLeavingDays(), but for the anonymized ones. Of a record deleted while its status was still that of a
     * member it says so too, although goneBy() knows the day: what is shown is not that one.
     */
    public function isLeavingDayEstimated(): bool
    {
        return $this->isBlocked() && ($this->left_on === null || $this->left_by !== null);
    }

    /**
     * Only the records whose day is estimated and can still be corrected, which leaves out the anonymized ones,
     * on a query that already asked for the blocked ones with withBlocked().
     */
    public static function onlyEstimatedLeavingDays(QueryBuilder $query): void
    {
        WithoutBlockedMembers::only($query);
        $query->whereNull('anonymized_at')->where(static fn (QueryBuilder $day): QueryBuilder => $day->whereNull('left_on')->orWhereNotNull('left_by'));
    }

    /** The day they left as it is stored, when it is the day itself */
    public function realLeavingDay(): ?DateTimeImmutable
    {
        return $this->isLeavingDayEstimated() ? null : $this->leftOn();
    }

    /**
     * Saves the real day somebody who had left did (memberships#154), which may be the very one that was
     * estimated. Who may, on which records and which days is for the caller (LeavingDayCorrector).
     */
    public function correctLeavingDay(DateTimeImmutable $day): void
    {
        $this->isLeavingDayGiven = true;

        try {
            $this->left_on = Carbon::parse($day->format('Y-m-d'));
            $this->save();
        } finally {
            $this->isLeavingDayGiven = false;
        }
    }

    /**
     * Sets on a blocked record the day they left, before it is written: today when they are leaving now. When
     * they had left already and nobody kept the day, the latest it may have been, with left_by saying so, or
     * it would pass for the day itself (memberships#117). Giving another day makes it known, and
     * correctLeavingDay() any day.
     */
    public function keepDayOfLeaving(): void
    {
        if ($this->isLeavingDayGiven) {
            $this->left_by = null;

            return;
        }

        if (! $this->hadLeft()) {
            $this->left_on ??= Carbon::parse(CalendarDate::today()->format('Y-m-d'));
            $this->left_by = null;

            return;
        }

        if ($this->left_on !== null && $this->getRawOriginal('left_on') !== null) {
            $this->left_by = $this->isDirty('left_on') ? null : $this->left_by;

            return;
        }

        $latest = $this->dayItHadLeft()->format('Y-m-d');
        // The panel shows the latest day it may have been: getting it back is nobody giving the day
        $isGiven = $this->left_on !== null && $this->left_on->toDateString() !== $latest;

        if (! $isGiven) {
            $this->left_on = Carbon::parse($latest);
        }

        $this->left_by = $isGiven ? null : ($this->left_by ?? Carbon::parse($this->dayLastWritten()->format('Y-m-d')));
    }

    /** With a membership, active or waiting, that has not ended: nobody anonymizes them meanwhile */
    public function hasUnfinishedMembership(): bool
    {
        return $this->unfinishedMembershipEndsOn() instanceof DateTimeImmutable;
    }

    /** The last day of the membership, active or waiting, that ends last; null when none is left to end */
    public function unfinishedMembershipEndsOn(): ?DateTimeImmutable
    {
        $end = $this->memberships()
            ->whereIn('status', [MembershipStatus::Active->value, MembershipStatus::Pending->value])
            ->whereDate('end_date', '>=', CalendarDate::today()->format('Y-m-d'))
            ->max('end_date');

        return is_string($end) ? CalendarDate::parse($end) : null;
    }

    /** Whether the record, as it is stored, was already of somebody who had left */
    private function hadLeft(): bool
    {
        return $this->exists
            && ((MemberStatus::tryFrom((string) $this->getRawOriginal('status'))?->hasLeft() ?? false)
                || $this->getRawOriginal('deleted_at') !== null);
    }

    /** The day a record left before that day was kept, never a day to come */
    private function dayItHadLeft(): DateTimeImmutable
    {
        return min(CalendarDate::today(), $this->lastKnownDay());
    }

    /**
     * Never too early: the latest of when the record was deleted or else last written, as stored, and of the
     * end of its last membership that was not cancelled, which nobody writes on the record.
     */
    private function lastKnownDay(): DateTimeImmutable
    {
        $lastEnd = $this->memberships()->where('status', '!=', MembershipStatus::Cancelled->value)->max('end_date');
        $day = $this->dayLastWritten();

        return is_string($lastEnd) ? max($day, CalendarDate::parse($lastEnd)) : $day;
    }

    /** The day the record was deleted or else last written, as stored */
    private function dayLastWritten(): DateTimeImmutable
    {
        $written = $this->getOriginal('deleted_at') ?? $this->getOriginal('updated_at');

        return $written instanceof DateTimeInterface ? CalendarDate::of($written) : CalendarDate::today();
    }

    /**
     * Whoever has the record at hand was let see it, so its periods are not hidden again.
     *
     * @return HasMany<MembershipModel, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(MembershipModel::class, 'member_id')->withoutGlobalScope(WithoutBlockedMembers::class);
    }

    /**
     * The fees of all the member's memberships.
     *
     * @return HasManyThrough<MembershipFeeModel, MembershipModel, $this>
     */
    public function fees(): HasManyThrough
    {
        return $this->hasManyThrough(MembershipFeeModel::class, MembershipModel::class, 'member_id', 'membership_id')
            ->withoutGlobalScope(WithoutBlockedMembers::class);
    }

    /**
     * @return BelongsTo<UserModel, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(UserModel::class, 'user_id');
    }

    /**
     * @return Attribute<string, never>
     */
    protected function fullName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => "{$this->first_name} {$this->last_name}",
        );
    }
}
