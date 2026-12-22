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
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\HidesBlockedMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\Concerns\TellsWhetherItChanged;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Scopes\WithoutBlockedMembers;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * @property string $id
 * @property string $member_number
 * @property string $first_name
 * @property string $last_name
 * @property string|null $email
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

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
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
     * The day the retention period counts from, null while it is not blocked. A record that left
     * before the day was kept counts from the last time it was written: never too early.
     */
    public function leftOn(): ?DateTimeImmutable
    {
        if (! $this->isBlocked()) {
            return null;
        }

        return $this->left_on !== null
            ? CalendarDate::parse($this->left_on->toDateString())
            : CalendarDate::of($this->deleted_at ?? $this->updated_at);
    }

    /** Today, or for a record that had left already, the last day it was written */
    private function dayOfLeaving(): Carbon
    {
        $stored = $this->exists ? MemberStatus::tryFrom((string) $this->getRawOriginal('status')) : null;
        $hadLeft = ($stored?->hasLeft() ?? false) || ($this->exists && $this->getRawOriginal('deleted_at') !== null);
        $written = $this->getOriginal('deleted_at') ?? $this->getOriginal('updated_at');
        $day = $hadLeft && $written instanceof DateTimeInterface ? CalendarDate::of($written) : CalendarDate::today();

        return Carbon::parse($day->format('Y-m-d'));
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
