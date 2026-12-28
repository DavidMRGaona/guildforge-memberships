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
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Number;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * The member's record, with its memberships and payments, for the core's personal data contract
 * (memberships#122). Blocked records too: they are the person's as long as they are kept.
 *
 * The law makes the association keep it (LO 1/2002, art. 14, and its accounts), so erasing never
 * deletes it. Closing the web account never ends the membership, paid up or not, which only the
 * association does: the record only loses its link to the account. That of who had left already stays
 * blocked, and it is anonymized once the period of former members is over.
 */
final readonly class MemberPersonalDataSource implements PersonalDataSourceInterface
{
    private const string TEXTS = 'memberships::memberships.personal_data.';

    public function __construct(
        private FormerMemberRetention $retention,
        private FormerMemberAnonymizer $anonymizer,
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
        $members = $this->recordsOf($subject);

        if ($members->isEmpty()) {
            return PersonalDataExportDTO::nothing();
        }

        if ($this->areSomebodyElses($members, $subject)) {
            $this->warnOfShared('copy', $subject, $members->count());
            $notice = __(self::TEXTS.'shared.copy');

            return PersonalDataExportDTO::needsReview(
                $notice,
                new PersonalDataRecordDTO($this->label(), [__(self::TEXTS.'notice') => $notice]),
                $this->noteOfShared($members),
            );
        }

        $members->load('memberships.fees');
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
        $members = $this->recordsOf($subject, lock: true);

        if ($this->areSomebodyElses($members, $subject)) {
            // Once it is done: this also runs for a preview that is rolled back
            DB::afterCommit(fn () => $this->warnOfShared('erasure', $subject, $members->count()));

            // The month the association has to answer whoever asks (art. 12.3 GDPR)
            return PersonalDataErasureDTO::needsReview(
                CarbonImmutable::instance(CalendarDate::today())->addMonthNoOverflow(),
                __(self::TEXTS.'shared.erasure'),
                $this->noteOfShared($members),
            );
        }

        $until = null;
        $isKept = false;
        $hasEnd = true;
        $isMember = false;
        $anonymized = false;

        foreach ($members as $member) {
            // The account is going. A record with no link to lose is not written on: found by the address
            // alone, once the account has lost its own, it may be of somebody else
            if ($member->user_id !== null && strtolower($member->user_id) === $subject->userId()) {
                if ($member->isBlocked()) {
                    // Kept before anything is written, which would move the day of a record that has none
                    $member->keepDayOfLeaving();
                }

                $member->user_id = null;
                $member->email_is_shared = $member->email_is_shared || SharedAddresses::isOfSomebodyElse($member->email, $subject->email());
                // Quietly: it also runs for a preview, and the account loses its roles by itself
                $member->saveQuietly();
            }

            // Also one found by the address alone, whoever it is of: the nightly run would do it anyway
            $day = $this->retention->endsForRecord($member);

            if ($member->isBlocked() && $this->retention->hasCome($day)) {
                $this->anonymizer->anonymize($member);
                $anonymized = true;

                continue;
            }

            $isMember = $isMember || ! $member->isBlocked();
            // From here the day, if any, is still to come
            $isKept = true;
            // Switched off by the association: there is no day to tell, and none is made up
            $hasEnd = $hasEnd && $day instanceof DateTimeImmutable;
            $until = max($until, $day);
        }

        return match (true) {
            $isKept && ! $hasEnd => PersonalDataErasureDTO::retainedIndefinitely(__(self::TEXTS.'retained_no_end.'.($isMember ? 'member' : 'former'))),
            // Counted as if they left today: whatever record gives the day, it may be later (memberships#155)
            $until instanceof DateTimeImmutable && $isMember => PersonalDataErasureDTO::retainedAtLeastUntil($until, __(self::TEXTS.'retained.member')),
            $until instanceof DateTimeImmutable => PersonalDataErasureDTO::retainedByLaw($until, __(self::TEXTS.'retained.former')),
            $anonymized => PersonalDataErasureDTO::anonymized(),
            default => PersonalDataErasureDTO::erased(),
        };
    }

    /**
     * Found by the address alone, and nobody can tell that it is of who asks: several records have it, or
     * had it and one is left with the mark (memberships#139), or the only one is of an account that never
     * proved the address was its own, such as a child's with that of a parent (memberships#143). None is
     * handed over nor touched, and whoever asks is told the same in every case.
     *
     * @param  Collection<int, MemberModel>  $members
     */
    private function areSomebodyElses(Collection $members, PersonalDataSubject $subject): bool
    {
        $byAddress = $members->reject(static fn (MemberModel $member): bool => $member->user_id !== null && strtolower($member->user_id) === $subject->userId());

        return $byAddress->isNotEmpty()
            && ($members->count() > 1
                || $members->contains('email_is_shared', true)
                || $byAddress->contains($this->isOfAnAccountThatNeverProvedIt(...)));
    }

    private function isOfAnAccountThatNeverProvedIt(MemberModel $member): bool
    {
        return $member->user_id !== null && SharedAddresses::neverProvedBy($member->user_id, $member->email);
    }

    /**
     * Only for whoever answers the request (memberships#155): how many records there are, where, and what to
     * do with each, never whose they are. Each case has its own way out: one of an account is found from it,
     * marked or not, and taking the mark off several changes nothing.
     *
     * @param  Collection<int, MemberModel>  $members
     */
    private function noteOfShared(Collection $members): string
    {
        $case = match (true) {
            $members->count() > 1 => 'several',
            $members->contains($this->isOfAnAccountThatNeverProvedIt(...)) => 'of_account',
            default => 'marked',
        };

        return __(self::TEXTS.'shared.staff.'.$case, ['count' => $members->count()]);
    }

    /**
     * Those linked to the account or, when it has none, all those with its address, the ones of other
     * accounts included: they tell that the address is shared, see areSomebodyElses(). When every one is
     * of another account, none is of who asks. With no account, all those with the address.
     *
     * @return Collection<int, MemberModel>
     */
    private function recordsOf(PersonalDataSubject $subject, bool $lock = false): Collection
    {
        $records = MemberModel::everyRecord()->whereNull('anonymized_at')->orderBy('id');

        if ($lock) {
            if ($subject->isAccount()) {
                // One that is anonymized marks those that share its address
                SharedAddresses::lockTogether((clone $records)->where('user_id', $subject->userId())->get(['id'])
                    ->map(static fn (MemberModel $member): string => $member->id)->all());
            }

            $records->lockForUpdate();
        }

        if ($subject->isAccount()) {
            $linked = (clone $records)->where('user_id', $subject->userId())->get();

            if ($linked->isNotEmpty() || $subject->email() === null) {
                return $linked;
            }
        }

        $sharing = $records->whereRaw('LOWER(TRIM(email)) = ?', [$subject->email()])->get();

        return $subject->isAccount() && ! $sharing->contains(static fn (MemberModel $member): bool => $member->user_id === null)
            ? new Collection
            : $sharing;
    }

    /** For whoever keeps the records to look into: never whose address it is */
    private function warnOfShared(string $asked, PersonalDataSubject $subject, int $records): void
    {
        Log::warning('Memberships: the address of a personal data request may be of several people, and no member record was handed over nor changed', [
            'asked' => $asked,
            'user_id' => $subject->userId(),
            'records' => $records,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function memberData(MemberModel $member): array
    {
        $kept = $member->isBlocked() ? $this->keptUntil($member) : null;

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
            // Nobody kept the day itself: it is the latest it may have been
            'left_on_is_estimated' => $member->isBlocked() ? $member->isLeavingDayEstimated() : null,
            'blocked' => $member->isBlocked(),
            'blocked_reason' => $member->isBlocked() ? __(self::TEXTS.'blocked_reason') : null,
            'kept_until' => $kept instanceof DateTimeImmutable ? $kept->format('Y-m-d') : null,
            // Null when it cannot be read, which is not the same as having no end
            'kept_without_end' => $kept === null ? null : $kept === false,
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
            'left_on' => $this->leftOnNote($member),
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

    private function leftOnNote(MemberModel $member): ?string
    {
        $day = $member->leftOn()?->format('d/m/Y');

        return $member->isLeavingDayEstimated() ? (string) __(self::TEXTS.'estimated_day', ['day' => $day]) : $day;
    }

    private function blockedNote(MemberModel $member): string
    {
        $until = $this->keptUntil($member);

        return __(self::TEXTS.'blocked_reason').' '.match (true) {
            $until instanceof DateTimeImmutable => __(self::TEXTS.'blocked_until', ['day' => $until->format('d/m/Y')]),
            $until === false => __(self::TEXTS.'blocked_without_end'),
            default => __(self::TEXTS.'blocked_until_unknown'),
        };
    }

    /**
     * False when it has no end, since the period is switched off. Null when the period cannot be read: the
     * rest is handed over all the same.
     */
    private function keptUntil(MemberModel $member): DateTimeImmutable|false|null
    {
        try {
            return $this->retention->endsForRecord($member) ?? false;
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
