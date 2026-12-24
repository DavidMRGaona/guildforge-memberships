<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Console;

use App\Domain\Payments\PaymentNotice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Notification;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Events\FeePaymentOverdue;
use Modules\Memberships\Domain\Events\MembershipExpired;
use Modules\Memberships\Domain\Events\MembershipExpiring;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Notifications\PaymentOverdueNotification;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Payments\FakesPaymentEvents;

require_once dirname(__DIR__, 2).'/Support/CreatesMemberFees.php';

/**
 * The daily command reads what is due at once and goes through it one by one. What somebody changes
 * in the meantime (a payment taken in the panel, a renewal) stays as they left it (memberships#123).
 * Each test changes the second record while the first one is being dealt with.
 */
final class ChangesDuringProcessExpiredTest extends ModuleTestCase
{
    use CreatesMemberFees;
    use FakesPaymentEvents;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2027-02-10 12:00:00'));
    }

    public function test_a_payment_taken_meanwhile_is_kept_and_not_chased(): void
    {
        $period = $this->createPeriod($this->numberedMember());
        $fees = [$this->createFee($period, paidAt: null), $this->createFee($period, paidAt: null)];
        $chased = [];
        $this->fakePaymentEvents();
        Event::listen(FeePaymentOverdue::class, function (FeePaymentOverdue $event) use ($fees, &$chased): void {
            $chased[] = $event->feeId;
            foreach ($fees as $fee) {
                if (count($chased) === 1 && $fee->id !== $event->feeId) {
                    MembershipFeeModel::query()->findOrFail($fee->id)->update([
                        'paid_at' => '2027-02-10 11:59:00', 'payment_method' => 'cash', 'transaction_reference' => 'R-7',
                    ]);
                }
            }
        });
        $this->processExpired();

        $this->assertCount(1, $chased);
        $paid = MembershipFeeModel::query()->where('id', '!=', $chased[0])->sole();
        $this->assertNotNull($paid->paid_at);
        $this->assertSame('cash', $paid->payment_method?->value);
        $this->assertSame('R-7', $paid->transaction_reference);
        $this->assertNull($paid->notes);
        // Taken once and never withdrawn: the treasury keeps the money it was told about
        $this->assertPaymentAnnounced('memberships.fee', $paid->id, PaymentNotice::Recorded);
    }

    public function test_notes_written_meanwhile_are_kept_next_to_the_mark(): void
    {
        $period = $this->createPeriod($this->numberedMember());
        $fees = [$this->createFee($period, paidAt: null), $this->createFee($period, paidAt: null)];
        $first = null;
        Event::listen(FeePaymentOverdue::class, function (FeePaymentOverdue $event) use ($fees, &$first): void {
            if ($first !== null) {
                return;
            }
            $first = $event->feeId;
            foreach ($fees as $fee) {
                if ($fee->id !== $first) {
                    MembershipFeeModel::query()->findOrFail($fee->id)->update(['notes' => 'Paga en mano']);
                }
            }
        });

        $this->processExpired();

        $this->assertSame('Paga en mano [OVERDUE_NOTIFIED:2027-02]', MembershipFeeModel::query()->where('id', '!=', $first)->sole()->notes);
    }

    public function test_a_membership_cancelled_meanwhile_stays_cancelled_and_is_not_warned(): void
    {
        $periods = [
            $this->createPeriod($this->numberedMember(), '2026-02-20', '2027-02-19', 'rolling'),
            $this->createPeriod($this->numberedMember(), '2026-02-20', '2027-02-19', 'rolling'),
        ];
        $warned = [];
        Event::listen(MembershipExpiring::class, function (MembershipExpiring $event) use ($periods, &$warned): void {
            $warned[] = $event->membershipId;
            $this->changeTheOther($periods, $event->membershipId, count($warned) === 1, ['status' => 'cancelled']);
        });

        $this->processExpired();

        $this->assertCount(1, $warned);
        $this->assertSame(MembershipStatus::Cancelled, MembershipModel::query()->where('id', '!=', $warned[0])->sole()->status);
    }

    public function test_a_membership_extended_meanwhile_does_not_expire(): void
    {
        $periods = [
            $this->createPeriod($this->numberedMember(), '2026-01-01', '2026-12-31'),
            $this->createPeriod($this->numberedMember(), '2026-01-01', '2026-12-31'),
        ];
        $expired = [];
        Event::listen(MembershipExpired::class, function (MembershipExpired $event) use ($periods, &$expired): void {
            $expired[] = $event->membershipId;
            $this->changeTheOther($periods, $event->membershipId, count($expired) === 1, ['end_date' => '2027-12-31']);
        });

        $this->processExpired();

        $this->assertCount(1, $expired);
        $extended = MembershipModel::query()->where('id', '!=', $expired[0])->sole();
        $this->assertSame(MembershipStatus::Active, $extended->status);
        $this->assertSame('2027-12-31', $extended->end_date->toDateString());
    }

    private function numberedMember(): MemberModel
    {
        $member = $this->createMember();
        $member->update(['member_number' => sprintf('2027-%04d', MemberModel::count())]);

        return $member;
    }

    public function test_each_record_is_read_with_its_row_locked(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Only PostgreSQL locks rows: SQLite has none, and the query does not ask for it.');
        }

        $this->createFee($this->createPeriod($this->numberedMember()), paidAt: null);
        $this->createPeriod($this->numberedMember(), '2026-01-01', '2026-12-31');
        DB::enableQueryLog();

        $this->processExpired();

        $locked = array_column(array_filter(DB::getQueryLog(), static fn (array $entry): bool => str_ends_with($entry['query'], 'for update')), 'query');
        $this->assertNotEmpty(preg_grep('/from "memberships_fees"/', $locked));
        $this->assertNotEmpty(preg_grep('/from "memberships_memberships"/', $locked));
    }

    public function test_a_record_that_fails_is_undone_alone_and_the_rest_go_on(): void
    {
        Exceptions::fake();
        $period = $this->createPeriod($this->numberedMember());
        $this->createFee($period, paidAt: null);
        $this->createFee($period, paidAt: null);
        $failed = null;
        Event::listen(FeePaymentOverdue::class, static function (FeePaymentOverdue $event) use (&$failed): void {
            if ($failed === null) {
                $failed = $event->feeId;

                throw new RuntimeException('The notice cannot be prepared');
            }
        });

        $this->processExpired(exitCode: 1);

        $this->assertNull(MembershipFeeModel::query()->findOrFail($failed)->notes);
        $this->assertSame('[OVERDUE_NOTIFIED:2027-02]', MembershipFeeModel::query()->where('id', '!=', $failed)->sole()->notes);
        Exceptions::assertReported(RuntimeException::class);
    }

    public function test_the_notices_wait_until_the_change_is_saved(): void
    {
        config()->set('modules.settings.memberships.send_overdue_email', true);
        Notification::fake();
        $this->createFee($this->createPeriod($this->numberedMember()), paidAt: null);

        $this->processExpired();

        Notification::assertSentOnDemand(PaymentOverdueNotification::class, static fn (PaymentOverdueNotification $notice): bool => $notice->afterCommit === true);
    }

    /**
     * @param  list<MembershipModel>  $periods
     * @param  array<string, string>  $changes
     */
    private function changeTheOther(array $periods, string $current, bool $now, array $changes): void
    {
        foreach ($periods as $period) {
            if ($now && $period->id !== $current) {
                MembershipModel::query()->findOrFail($period->id)->update($changes);
            }
        }
    }

    private function processExpired(int $exitCode = 0): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));

        $this->assertSame($exitCode, $this->app->make(Kernel::class)->call('memberships:process-expired'));
    }
}
