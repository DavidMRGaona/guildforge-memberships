<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Privacy;

use App\Application\PersonalData\Contracts\PersonalDataSourceInterface;
use App\Application\PersonalData\DTOs\PersonalDataCategoryDTO;
use App\Application\PersonalData\DTOs\PersonalDataErasureDTO;
use App\Application\PersonalData\DTOs\PersonalDataExportDTO;
use App\Application\PersonalData\DTOs\PersonalDataRecordDTO;
use App\Domain\PersonalData\PersonalDataLegalBasis;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Domain\Privacy\Exceptions\RetentionPolicyUnavailableException;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Activity\AnnouncesMemberYears;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\MemberRoleSynchronizer;
use Modules\Memberships\Infrastructure\Services\MembershipSettingsReader;

/**
 * The member's record, with its memberships and payments, for the core's personal data contract
 * (memberships#122). Blocked records too: they are the person's as long as they are kept.
 *
 * The law makes the association keep it (LO 1/2002, art. 14, and its accounts), so erasing never
 * deletes it: closing the web account does not end the membership. The record of who is still a member
 * only loses its link to the account; that of who no longer is gets blocked, and it is anonymized once
 * the period of former members is over.
 */
final readonly class MemberPersonalDataSource implements PersonalDataSourceInterface
{
    private const string TEXTS = 'memberships::memberships.personal_data.';

    public function __construct(
        private FormerMemberRetention $retention,
        private FormerMemberAnonymizer $anonymizer,
        private MembershipSettingsReader $settings,
        private MemberRoleSynchronizer $roles,
        private AnnouncesMemberYears $years,
    ) {}

    public function key(): string
    {
        return 'memberships.member';
    }

    public function label(): string
    {
        return __(self::TEXTS.'label');
    }

    public function describe(): array
    {
        return array_map(
            static fn (string $category, PersonalDataLegalBasis $basis): PersonalDataCategoryDTO => new PersonalDataCategoryDTO(
                __(self::TEXTS."categories.{$category}.label"),
                __(self::TEXTS."categories.{$category}.purpose"),
                $basis,
            ),
            ['register', 'contact', 'fees'],
            [PersonalDataLegalBasis::LegalObligation, PersonalDataLegalBasis::Contract, PersonalDataLegalBasis::Contract],
        );
    }

    public function exportFor(PersonalDataSubject $subject): PersonalDataExportDTO
    {
        $members = $this->recordsOf($subject)->with('memberships.fees')->get();

        if ($members->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        if ($this->areSomebodyElses($members, $subject)) {
            $notice = __(self::TEXTS.'several');

            return new PersonalDataExportDTO(['notice' => $notice], [
                new PersonalDataRecordDTO($this->label(), [__(self::TEXTS.'notice') => $notice]),
            ]);
        }

        $data = [];
        $records = [];

        foreach ($members as $member) {
            $periods = $member->memberships->sortBy('start_date')->values();
            $data[] = [...$this->memberData($member), 'memberships' => $periods->map($this->periodData(...))->all()];
            $records[] = $this->memberRecord($member);

            foreach ($periods as $period) {
                $records[] = $this->periodRecord($period);

                foreach ($period->fees->sortBy('due_date') as $fee) {
                    $records[] = $this->feeRecord($fee);
                }
            }
        }

        return new PersonalDataExportDTO(['members' => $data], $records);
    }

    public function eraseFor(PersonalDataSubject $subject): PersonalDataErasureDTO
    {
        $members = $this->recordsOf($subject)->lockForUpdate()->get();

        if ($this->areSomebodyElses($members, $subject)) {
            return $this->retained($this->retention->endsOn(CalendarDate::today()), 'several');
        }

        $until = null;
        $isMember = false;
        $anonymized = false;

        foreach ($members as $member) {
            $staysMember = ! $member->isBlocked() && $this->isStillMember($member);

            if ($member->isBlocked()) {
                // Kept before anything is written, which would move the day of a record that has none
                $member->setAttribute('left_on', $member->leftOn()?->format('Y-m-d'));
            } elseif (! $staysMember) {
                $member->status = MemberStatus::Inactive;
                $member->setAttribute('left_on', CalendarDate::today()->format('Y-m-d'));
            }

            // The account is going
            if ($member->user_id !== null && strtolower($member->user_id) === $subject->userId()) {
                $member->user_id = null;
            }

            if ($member->isDirty('status') && $member->user_id !== null) {
                $this->tellOnceCommitted($member, $member->user_id);
            }

            // Quietly: it also runs for a preview, and the account loses its roles by itself
            $member->saveQuietly();

            if ($this->retention->isOverForRecord($member)) {
                $this->anonymizer->anonymize($member);
                $anonymized = true;

                continue;
            }

            $isMember = $isMember || $staysMember;
            $until = max($until, $this->retention->endsForRecord($member));
        }

        return match (true) {
            $until instanceof DateTimeImmutable => $this->retained($until, $isMember ? 'member' : 'former'),
            $anonymized => PersonalDataErasureDTO::anonymized(),
            default => PersonalDataErasureDTO::erased(),
        };
    }

    private function retained(DateTimeImmutable $until, string $reason): PersonalDataErasureDTO
    {
        return PersonalDataErasureDTO::retainedByLaw($until, __(self::TEXTS.'retained.'.$reason));
    }

    /**
     * Several records found by the address alone: a family shares it, and nobody can tell which one is
     * whose. None is handed over nor touched.
     *
     * @param  Collection<int, MemberModel>  $members
     */
    private function areSomebodyElses(Collection $members, PersonalDataSubject $subject): bool
    {
        return $members->count() > 1
            && $members->contains(static fn (MemberModel $member): bool => $member->user_id === null || strtolower($member->user_id) !== $subject->userId());
    }

    /**
     * Those linked to the account or, when it has none, those with its address that no account has. With
     * no account, all those with the address. See areSomebodyElses() for more than one of the latter.
     *
     * @return Builder<MemberModel>
     */
    private function recordsOf(PersonalDataSubject $subject): Builder
    {
        $records = MemberModel::everyRecord()->whereNull('anonymized_at')->orderBy('id');
        $linked = $subject->isAccount() ? (clone $records)->where('user_id', $subject->userId()) : null;

        if ($linked instanceof Builder && ($subject->email() === null || (clone $linked)->exists())) {
            return $linked;
        }

        return $records
            ->whereRaw('LOWER(TRIM(email)) = ?', [$subject->email()])
            ->when($subject->isAccount(), static fn (Builder $unlinked): Builder => $unlinked->whereNull('user_id'));
    }

    /** With a membership in force, or one waiting to begin or to be paid, or of a type that needs none */
    private function isStillMember(MemberModel $member): bool
    {
        return in_array($member->member_type, $this->settings->permanentMemberTypes(), true)
            || $member->memberships()
                ->whereIn('status', [MembershipStatus::Active->value, MembershipStatus::Pending->value])
                ->whereDate('end_date', '>=', CalendarDate::today()->format('Y-m-d'))
                ->exists();
    }

    /** An address with no account asked for it, and the record is linked to one that stays */
    private function tellOnceCommitted(MemberModel $member, string $userId): void
    {
        DB::afterCommit(function () use ($member, $userId): void {
            $this->roles->syncUser($userId);
            $this->years->member($member, $userId);
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function memberData(MemberModel $member): array
    {
        return [
            'member_number' => $member->member_number,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'email' => $member->email,
            'phone' => $member->phone,
            'birth_date' => $member->birth_date?->toDateString(),
            'address' => $member->address,
            'member_type' => $member->member_type->value,
            'status' => $member->status->value,
            'joined_on' => CalendarDate::of($member->joined_at)->format('Y-m-d'),
            'left_on' => $member->leftOn()?->format('Y-m-d'),
            'blocked' => $member->isBlocked(),
            'blocked_reason' => $member->isBlocked() ? __(self::TEXTS.'blocked_reason') : null,
            'kept_until' => $member->isBlocked() ? $this->keptUntil($member)?->format('Y-m-d') : null,
            'notes' => $this->written($member->notes),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function periodData(MembershipModel $period): array
    {
        return [
            'period_type' => $period->period_type->value,
            'start_date' => $period->start_date->toDateString(),
            'end_date' => $period->end_date->toDateString(),
            'status' => $period->status->value,
            'notes' => $this->written($period->notes),
            'fees' => $period->fees->sortBy('due_date')->values()->map(fn (MembershipFeeModel $fee): array => [
                'amount' => $fee->amount,
                'currency' => $fee->currency,
                'due_date' => $fee->due_date->toDateString(),
                'paid_on' => $fee->paid_at === null ? null : CalendarDate::of($fee->paid_at)->format('Y-m-d'),
                'payment_method' => $fee->payment_method?->value,
                'transaction_reference' => $fee->transaction_reference,
                'notes' => $this->written($fee->notes),
            ])->all(),
        ];
    }

    private function memberRecord(MemberModel $member): PersonalDataRecordDTO
    {
        return $this->record(__(self::TEXTS.'records.member', ['number' => $member->member_number]), [
            'member_number' => $member->member_number,
            'first_name' => $member->first_name,
            'last_name' => $member->last_name,
            'email' => $member->email,
            'phone' => $member->phone,
            'birth_date' => $member->birth_date?->format('d/m/Y'),
            'address' => $member->address,
            'member_type' => $member->member_type->label(),
            'status' => $member->status->label(),
            'joined_at' => CalendarDate::of($member->joined_at)->format('d/m/Y'),
            'left_on' => $member->leftOn()?->format('d/m/Y'),
            'blocked' => $member->isBlocked() ? $this->blockedNote($member) : null,
            'notes' => $this->written($member->notes),
        ]);
    }

    private function periodRecord(MembershipModel $period): PersonalDataRecordDTO
    {
        return $this->record(__(self::TEXTS.'records.period', [
            'start' => $period->start_date->format('d/m/Y'),
            'end' => $period->end_date->format('d/m/Y'),
        ]), [
            'period_type' => $period->period_type->label(),
            'status' => $period->status->label(),
            'notes' => $this->written($period->notes),
        ]);
    }

    private function feeRecord(MembershipFeeModel $fee): PersonalDataRecordDTO
    {
        return $this->record(__(self::TEXTS.'records.fee', ['due' => $fee->due_date->format('d/m/Y')]), [
            'amount' => Number::format((float) $fee->amount, precision: 2, locale: app()->getLocale()).' '.$fee->currency,
            'paid_at' => $fee->paid_at === null ? __(self::TEXTS.'unpaid') : CalendarDate::of($fee->paid_at)->format('d/m/Y'),
            'payment_method' => $fee->payment_method?->label(),
            'transaction_reference' => $fee->transaction_reference,
            'notes' => $this->written($fee->notes),
        ]);
    }

    /**
     * @param  array<string, string|null>  $fields  by the key of the panel's label; what is empty is left out
     */
    private function record(string $title, array $fields): PersonalDataRecordDTO
    {
        $labelled = [];

        foreach ($fields as $key => $value) {
            if ($value !== null && $value !== '') {
                $labelled[(string) __("memberships::memberships.fields.{$key}")] = $value;
            }
        }

        return new PersonalDataRecordDTO($title, $labelled);
    }

    private function blockedNote(MemberModel $member): string
    {
        $until = $this->keptUntil($member);

        return __(self::TEXTS.'blocked_reason').' '.($until instanceof DateTimeImmutable
            ? __(self::TEXTS.'blocked_until', ['day' => $until->format('d/m/Y')])
            : __(self::TEXTS.'blocked_until_unknown'));
    }

    /** Null when the period cannot be read: the rest is handed over all the same */
    private function keptUntil(MemberModel $member): ?DateTimeImmutable
    {
        try {
            return $this->retention->endsForRecord($member);
        } catch (RetentionPolicyUnavailableException) {
            return null;
        }
    }

    /** What somebody wrote, without the marks the nightly command leaves in the notes */
    private function written(?string $notes): ?string
    {
        $written = trim((string) preg_replace('/\s*\[(?:EXPIRING|OVERDUE)_NOTIFIED:[^\]]*\]/', '', (string) $notes));

        return $written === '' ? null : $written;
    }
}
