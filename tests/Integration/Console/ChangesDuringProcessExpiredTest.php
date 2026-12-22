<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Console;

use App\Domain\Payments\PaymentNotice;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Event;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Events\FeePaymentOverdue;
use Modules\Memberships\Domain\Events\MembershipExpired;
use Modules\Memberships\Domain\Events\MembershipExpiring;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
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

    private function processExpired(): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));

        $this->assertSame(0, $this->app->make(Kernel::class)->call('memberships:process-expired'));
    }
}
