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
 * @property Carbon|null $left_on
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
                $member->left_on ??= $member->dayOfLeaving();
            } else {
                $member->left_on = null;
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
                $member->left_on = $member->dayOfLeaving();
                $member->newQueryWithoutScopes()->whereKey($member->getKey())->update(['left_on' => $member->left_on->toDateString()]);
                $member->syncOriginalAttribute('left_on');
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

    /** What to save as the day they left: today, or for a record that had left already, that day */
    private function dayOfLeaving(): Carbon
    {
        $stored = $this->exists ? MemberStatus::tryFrom((string) $this->getRawOriginal('status')) : null;
        $hadLeft = ($stored?->hasLeft() ?? false) || ($this->exists && $this->getRawOriginal('deleted_at') !== null);

        return Carbon::parse(($hadLeft ? $this->dayItHadLeft() : CalendarDate::today())->format('Y-m-d'));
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
        $written = $this->getOriginal('deleted_at') ?? $this->getOriginal('updated_at');
        $lastEnd = $this->lastMembershipEnd();
        $day = $written instanceof DateTimeInterface ? CalendarDate::of($written) : CalendarDate::today();

        return $lastEnd !== null ? max($day, CalendarDate::parse($lastEnd)) : $day;
    }

    /** The end of its last membership that was not cancelled, without a query when they are loaded */
    private function lastMembershipEnd(): ?string
    {
        $end = $this->relationLoaded('memberships')
            ? $this->memberships
                ->reject(static fn (MembershipModel $membership): bool => $membership->status === MembershipStatus::Cancelled)
                ->max(static fn (MembershipModel $membership): string => $membership->end_date->toDateString())
            : $this->memberships()->where('status', '!=', MembershipStatus::Cancelled->value)->max('end_date');

        return is_string($end) ? $end : null;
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
