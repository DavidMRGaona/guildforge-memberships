<?php

declare(strict_types=1);

namespace Modules\Memberships\Console\Commands;

use Closure;
use DateTimeImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Domain\Entities\Membership;
use Modules\Memberships\Domain\Entities\MembershipFee;
use Modules\Memberships\Domain\Events\FeePaymentOverdue;
use Modules\Memberships\Domain\Events\MembershipExpiring;
use Modules\Memberships\Domain\Exceptions\MembershipFeeNotFoundException;
use Modules\Memberships\Domain\Exceptions\MembershipNotFoundException;
use Modules\Memberships\Domain\Repositories\MembershipFeeRepositoryInterface;
use Modules\Memberships\Domain\Repositories\MembershipRepositoryInterface;
use Modules\Memberships\Domain\ValueObjects\MembershipFeeId;
use Modules\Memberships\Domain\ValueObjects\MembershipId;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\MemberRoleSynchronizer;
use Modules\Memberships\Infrastructure\Services\MembershipSettingsReader;
use Throwable;

/**
 * The daily pass over what is due. Each list is read at once and gone through one by one, so every
 * record is read again with its row locked before anything is decided or saved (memberships#123):
 * what somebody changed meanwhile, a payment taken in the panel for one, is never written over. One
 * that fails is reported and undone alone: the rest go on, and the command says so at the end.
 */
final class ProcessExpiredMemberships extends Command
{
    private const int MISSED_DAYS = 7;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'memberships:process-expired';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Process expired memberships and send notifications';

    private int $failed = 0;

    public function __construct(
        private readonly MembershipRepositoryInterface $membershipRepository,
        private readonly MembershipFeeRepositoryInterface $membershipFeeRepository,
        private readonly Dispatcher $eventDispatcher,
        private readonly MembershipSettingsReader $settings,
        private readonly MemberRoleSynchronizer $roles,
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->failed = 0;
        $this->components->info('Processing expired memberships...');

        $expiredCount = $this->processExpiredMemberships();
        $this->giveRolesOfStartedMemberships();
        $expiringCount = $this->processExpiringMemberships();
        $overdueCount = $this->processOverdueFees();

        $this->newLine();
        $this->components->info('Summary:');
        $this->components->bulletList([
            "Memberships marked as expired: {$expiredCount}",
            "Expiring notifications sent: {$expiringCount}",
            "Overdue fee events dispatched: {$overdueCount}",
        ]);

        return $this->outcome();
    }

    private function outcome(): int
    {
        if ($this->failed === 0) {
            return self::SUCCESS;
        }

        $this->components->error("Records that failed and are tried again tomorrow: {$this->failed}");

        return self::FAILURE;
    }

    /**
     * Find and mark expired memberships.
     */
    private function processExpiredMemberships(): int
    {
        $this->components->task('Processing expired memberships', function () use (&$count): void {
            $count = 0;
            $today = CalendarDate::today();

            // Get all active memberships that have expired (end_date < today)
            $memberships = $this->membershipRepository->findActiveExpiredBefore($today);

            // Permanent members' memberships expire too: their role does not depend on them
            foreach ($memberships as $membership) {
                $count += (int) $this->withMembership($membership->id, function (Membership $current) use ($today): bool {
                    if (! $current->isActive() || $current->endDate >= $today) {
                        return false;
                    }

                    // Mark as expired: MembershipModelObserver dispatches MembershipExpired
                    $current->expire();
                    $this->membershipRepository->save($current);

                    return true;
                }, ofBlockedMembers: true);
            }
        });

        return $count ?? 0;
    }

    /**
     * Memberships activated ahead give the association role on their first day. A few days back, so a
     * night the scheduler missed is made up.
     */
    private function giveRolesOfStartedMemberships(): void
    {
        $this->components->task('Giving the role of memberships that begin', function (): void {
            foreach ($this->roles->accountsStartedSince(CalendarDate::today()->modify('-'.self::MISSED_DAYS.' days')) as $userId) {
                $this->alone(function () use ($userId): bool {
                    $this->roles->grantIfQualified($userId);

                    return true;
                });
            }
        });
    }

    /**
     * Find memberships expiring soon and send notifications.
     */
    private function processExpiringMemberships(): int
    {
        $this->components->task('Processing expiring memberships', function () use (&$count): void {
            $count = 0;
            $warningDays = $this->settings->expirationWarningDays();
            $today = CalendarDate::today();

            // Permanent members (honorary by default) are never warned about expiry
            $expiringMemberships = $this->membershipRepository->getExpiringMemberships(
                $warningDays,
                $this->settings->permanentMemberTypes(),
            );

            $lastDay = $today->modify("+{$warningDays} days");

            foreach ($expiringMemberships as $membership) {
                // Most were warned already: no need to lock those
                if ($this->hasBeenNotified($membership, $warningDays)) {
                    continue;
                }

                $count += (int) $this->withMembership($membership->id, function (Membership $current) use ($warningDays, $today, $lastDay): bool {
                    if (! $current->isActive() || $current->endDate < $today || $current->endDate > $lastDay || $this->hasBeenNotified($current, $warningDays)) {
                        return false;
                    }

                    $this->eventDispatcher->dispatch(
                        MembershipExpiring::create($current, $this->calculateDaysUntilExpiration($current->endDate, $today))
                    );

                    // Mark as notified by updating notes
                    $this->markAsNotified($current);

                    return true;
                });
            }
        });

        return $count ?? 0;
    }

    /**
     * Find overdue fees and dispatch events.
     */
    private function processOverdueFees(): int
    {
        $this->components->task('Processing overdue fees', function () use (&$count): void {
            $count = 0;

            // Fees of permanent members are never reported overdue
            $overdueFees = $this->membershipFeeRepository->getOverdueFees($this->settings->permanentMemberTypes());

            foreach ($overdueFees as $fee) {
                // Most were chased already this month: no need to lock those
                if ($this->hasOverdueEventDispatched($fee)) {
                    continue;
                }

                $count += (int) $this->chase($fee->id);
            }
        });

        return $count ?? 0;
    }

    /**
     * Raise the overdue event of a fee and mark it, unless it was paid, moved or deleted meanwhile.
     */
    private function chase(MembershipFeeId $id): bool
    {
        return $this->alone(function () use ($id): bool {
            try {
                $fee = $this->membershipFeeRepository->findForUpdate($id);
            } catch (MembershipFeeNotFoundException) {
                return false;
            }

            if (! $fee->isOverdue(CalendarDate::today()) || $this->hasOverdueEventDispatched($fee)) {
                return false;
            }

            $this->eventDispatcher->dispatch(FeePaymentOverdue::create($fee));
            $this->markFeeOverdueNotified($fee);

            return true;
        });
    }

    /**
     * @param  Closure(Membership): bool  $process  gets the membership as it is now, its row locked
     */
    private function withMembership(MembershipId $id, Closure $process, bool $ofBlockedMembers = false): bool
    {
        return $this->alone(function () use ($id, $process, $ofBlockedMembers): bool {
            try {
                return $process($this->membershipRepository->findForUpdate($id, $ofBlockedMembers));
            } catch (MembershipNotFoundException) {
                return false;
            }
        });
    }

    /**
     * One record, in a transaction of its own.
     *
     * @param  Closure(): bool  $process
     */
    private function alone(Closure $process): bool
    {
        try {
            return DB::transaction($process);
        } catch (Throwable $exception) {
            report($exception);
            $this->failed++;

            return false;
        }
    }

    /**
     * Check if the expiring notification has been sent for this expiry date.
     *
     * The mark carries the expiry date, so a warning window that crosses new year is still
     * one warning, and a renewal (new expiry date) is warned again. Marks saved before this
     * (`[EXPIRING_NOTIFIED:YYYY]`, the year the warning went out) count for the current
     * expiry when that year is not before the year the warning window opened.
     */
    private function hasBeenNotified(Membership $membership, int $warningDays): bool
    {
        if ($membership->notes === null) {
            return false;
        }

        if (str_contains($membership->notes, $this->expiringMarker($membership))) {
            return true;
        }

        $windowOpenedIn = (int) $membership->endDate->modify("-{$warningDays} days")->format('Y');

        if (preg_match_all('/\[EXPIRING_NOTIFIED:(\d{4})\]/', $membership->notes, $matches) < 1) {
            return false;
        }

        return array_any($matches[1], fn ($year) => (int) $year >= $windowOpenedIn);
    }

    /**
     * Mark membership as notified about expiration.
     */
    private function markAsNotified(Membership $membership): void
    {
        $marker = $this->expiringMarker($membership);

        $notes = $membership->notes ?? '';
        if (! str_contains($notes, $marker)) {
            $membership->notes = trim($notes.' '.$marker);
            $this->membershipRepository->save($membership);
        }
    }

    private function expiringMarker(Membership $membership): string
    {
        return '[EXPIRING_NOTIFIED:'.$membership->endDate->format('Y-m-d').']';
    }

    /**
     * Check if an overdue event has been dispatched for this fee.
     */
    private function hasOverdueEventDispatched(MembershipFee $fee): bool
    {
        if ($fee->notes === null) {
            return false;
        }

        $currentMonth = CalendarDate::today()->format('Y-m');

        return str_contains($fee->notes, "[OVERDUE_NOTIFIED:{$currentMonth}]");
    }

    /**
     * Mark fee as having had an overdue event dispatched.
     */
    private function markFeeOverdueNotified(MembershipFee $fee): void
    {
        $currentMonth = CalendarDate::today()->format('Y-m');
        $marker = "[OVERDUE_NOTIFIED:{$currentMonth}]";

        $notes = $fee->notes ?? '';
        if (! str_contains($notes, $marker)) {
            $fee->notes = trim($notes.' '.$marker);
            $this->membershipFeeRepository->save($fee);
        }
    }

    /**
     * Calculate days until expiration.
     */
    private function calculateDaysUntilExpiration(DateTimeImmutable $endDate, DateTimeImmutable $today): int
    {
        $diff = $today->diff($endDate);

        return $diff->invert ? 0 : $diff->days;
    }
}
