<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Payments;

require_once __DIR__.'/../../Support/CreatesMemberFees.php';

use App\Domain\Payments\PaymentNotice;
use Closure;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Application\DTOs\RecordPaymentDTO;
use Modules\Memberships\Application\Services\MembershipFeeServiceInterface;
use Modules\Memberships\Application\Services\MembershipServiceInterface;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Domain\Exceptions\MembershipFeeNotFoundException;
use Modules\Memberships\Domain\Exceptions\MembershipHasPaymentsException;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Payments\FeePaymentSource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Payments\FakesPaymentEvents;

/**
 * What the module tells the core about its payments (core#1024), one test per path that records,
 * changes or annuls one.
 */
final class FeePaymentAnnouncementsTest extends ModuleTestCase
{
    use CreatesMemberFees;
    use FakesPaymentEvents;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private MemberModel $member;

    private MembershipModel $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useUtcStorage();
        $this->registerOnAdminPanel([MemberResource::class]);
        $this->actingAsPanelAdmin();
        $this->member = $this->createMember();
        $this->period = $this->createPeriod($this->member);
    }

    // Recorded

    public function test_a_fee_created_pending_announces_nothing(): void
    {
        $this->fakePaymentEvents();

        $this->fees()->createFee($this->period->id, 3000, 'EUR', '2027-01-31');

        $this->assertNoPaymentAnnounced();
    }

    public function test_recording_a_payment_through_the_service(): void
    {
        $fee = $this->fees()->createFee($this->period->id, 3000, 'EUR', '2027-01-31');
        $this->fakePaymentEvents();

        $this->fees()->recordPayment(new RecordPaymentDTO($fee->id, 'cash', paidAt: '2027-01-15'));

        $this->assertNotice($fee->id, PaymentNotice::Recorded);
    }

    public function test_recording_a_payment_of_nothing_announces_nothing(): void
    {
        $free = $this->fees()->createFee($this->period->id, 0, 'EUR', '2027-01-31');
        $foreign = $this->fees()->createFee($this->period->id, 3000, 'USD', '2027-01-31');
        $this->fakePaymentEvents();

        $this->fees()->recordPayment(new RecordPaymentDTO($free->id, 'cash', paidAt: '2027-01-15'));
        $this->fees()->recordPayment(new RecordPaymentDTO($foreign->id, 'cash', paidAt: '2027-01-15'));

        $this->assertNoPaymentAnnounced();
    }

    public function test_recording_a_payment_in_the_panel(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->fakePaymentEvents();

        $this->feesTab()
            ->callAction(TestAction::make('recordPayment')->table($fee), data: ['paid_on' => '2027-01-15', 'payment_method' => 'cash'])
            ->assertHasNoFormErrors();

        $this->assertNotice($fee->id, PaymentNotice::Recorded);
    }

    public function test_creating_a_fee_already_paid_in_the_panel(): void
    {
        $this->fakePaymentEvents();

        $this->feesTab()
            ->callAction(TestAction::make('create')->table(), data: [
                'membership_id' => $this->period->id,
                'amount' => '30',
                'currency' => 'EUR',
                'due_date' => '2027-01-31',
                'is_paid' => true,
                'paid_on' => '2027-01-15',
                'payment_method' => 'card',
            ])
            ->assertHasNoFormErrors();

        $this->assertNotice(MembershipFeeModel::query()->sole()->id, PaymentNotice::Recorded);
    }

    /**
     * @param  array<string, string>  $stored
     * @param  array<string, mixed>  $edited
     */
    #[DataProvider('editsThatStartAPayment')]
    public function test_editing_a_fee_into_a_payment_records_it(array $stored, array $edited): void
    {
        $fee = $this->createFee($this->period, ...$stored);
        $this->fakePaymentEvents();

        $this->edit($fee, $edited);

        $this->assertNotice($fee->id, PaymentNotice::Recorded);
    }

    /**
     * @return iterable<string, array{array<string, string|null>, array<string, mixed>}>
     */
    public static function editsThatStartAPayment(): iterable
    {
        yield 'marked as paid' => [['paidAt' => null], ['is_paid' => true, 'paid_on' => '2027-01-15', 'payment_method' => 'cash']];
        yield 'from 0 € to an amount' => [['amount' => '0.00'], ['amount' => '30']];
        yield 'from another currency to euros' => [['currency' => 'USD'], ['currency' => 'eur']];
    }

    // Changed

    /**
     * @param  array<string, mixed>  $edited
     */
    #[DataProvider('editsThatChangeAPayment')]
    public function test_editing_a_payment_changes_it(array $edited): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->edit($fee, $edited);

        $this->assertNotice($fee->id, PaymentNotice::Changed);
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function editsThatChangeAPayment(): iterable
    {
        yield 'amount' => [['amount' => '30.01']];
        yield 'day' => [['paid_on' => '2027-01-16']];
        yield 'method' => [['payment_method' => 'card']];
    }

    public function test_moving_a_payment_to_a_period_of_another_year_changes_its_concept(): void
    {
        $fee = $this->createFee($this->period);
        $next = $this->createPeriod($this->member, '2028-01-01', '2028-12-31');
        $this->fakePaymentEvents();

        $this->edit($fee, ['membership_id' => $next->id]);

        $this->assertNotice($fee->id, PaymentNotice::Changed);
    }

    public function test_moving_the_years_of_a_period_changes_the_concept_of_its_payments_only(): void
    {
        $paid = $this->createFee($this->period);
        $this->createFee($this->period, paidAt: null);
        $this->createFee($this->period, amount: '0.00');
        $this->createFee($this->createPeriod($this->member, '2026-01-01', '2026-12-31'));
        $this->fakePaymentEvents();

        $this->period->update(['start_date' => '2028-01-01', 'end_date' => '2028-12-31']);

        $this->assertNotice($paid->id, PaymentNotice::Changed);
        $this->assertSame(1, $this->announcedInAll());
    }

    public function test_moving_a_period_within_its_years_announces_nothing(): void
    {
        $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->period->update(['start_date' => '2027-02-01', 'status' => 'expired']);

        $this->assertNoPaymentAnnounced();
    }

    /**
     * @param  array<string, mixed>  $edited
     */
    #[DataProvider('editsThatSayNothing')]
    public function test_editing_what_a_payment_does_not_tell_announces_nothing(array $edited): void
    {
        // Paid in the middle of the day: the form keeps the day alone, which is still the same one
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->edit($fee, $edited);

        $this->assertNoPaymentAnnounced();
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function editsThatSayNothing(): iterable
    {
        yield 'nothing' => [[]];
        yield 'notes' => [['notes' => 'Pagó su hermana']];
        yield 'due date' => [['due_date' => '2027-02-28']];
        yield 'reference' => [['transaction_reference' => 'TR-1']];
    }

    // Withdrawn

    /**
     * @param  array<string, mixed>  $edited
     */
    #[DataProvider('editsThatAnnulAPayment')]
    public function test_editing_a_payment_into_something_else_withdraws_it(array $edited): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->edit($fee, $edited);

        $this->assertNotice($fee->id, PaymentNotice::Withdrawn);
        $this->assertNull($this->app->make(FeePaymentSource::class)->payment($fee->id));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function editsThatAnnulAPayment(): iterable
    {
        yield 'no longer paid' => [['is_paid' => false]];
        yield '0 €' => [['amount' => '0']];
        yield 'another currency' => [['currency' => 'usd']];
    }

    public function test_deleting_a_payment_in_the_panel(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->feesTab()
            ->callAction(TestAction::make('delete')->table($fee), data: ['confirmation' => true])
            ->assertHasNoFormErrors();

        $this->assertNotice($fee->id, PaymentNotice::Withdrawn);
    }

    public function test_deleting_a_payment_through_the_service(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->fees()->delete($fee->id);

        $this->assertNotice($fee->id, PaymentNotice::Withdrawn);
        $this->assertFalse(MembershipFeeModel::query()->whereKey($fee->id)->exists());
    }

    public function test_deleting_a_fee_that_is_no_payment_announces_nothing(): void
    {
        $pending = $this->createFee($this->period, paidAt: null);
        $free = $this->createFee($this->period, amount: '0.00');
        $this->fakePaymentEvents();

        $this->fees()->delete($pending->id);
        $this->fees()->delete($free->id);

        $this->assertNoPaymentAnnounced();
    }

    /** Deleting asks what was stored, not what a copy was about to save */
    public function test_a_copy_with_unsaved_changes_still_withdraws_what_was_stored(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $fee->amount = '0.00';
        $fee->delete();

        $this->assertNotice($fee->id, PaymentNotice::Withdrawn);
    }

    /** A value an older version stored must not stop anybody from annulling the payment */
    public function test_a_payment_with_an_unknown_method_can_be_deleted_and_is_withdrawn(): void
    {
        $fee = $this->createFee($this->period);
        $this->storeRaw($fee, 'payment_method', 'paypal');
        $this->fakePaymentEvents();

        $this->fees()->delete($fee->id);

        $this->assertNotice($fee->id, PaymentNotice::Withdrawn);
    }

    public function test_a_change_that_rolls_back_is_never_announced(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        try {
            DB::transaction(function () use ($fee): never {
                $this->fees()->delete($fee->id);

                throw new RuntimeException('undone');
            });
        } catch (RuntimeException) {
        }

        $this->assertNoPaymentAnnounced();
    }

    /** The daily command marks overdue fees in their notes */
    public function test_the_overdue_mark_announces_nothing(): void
    {
        $this->travelTo('2027-03-10 12:00:00');
        $this->createFee($this->period);
        $overdue = $this->createFee($this->period, paidAt: null);
        $this->fakePaymentEvents();

        // The module is enabled after the console kernel has loaded its commands
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));
        $this->assertSame(0, $this->app->make(Kernel::class)->call('memberships:process-expired'));

        $this->assertStringContainsString('OVERDUE_NOTIFIED', (string) $overdue->refresh()->notes);
        $this->assertNoPaymentAnnounced();
    }

    // The member goes, the money was received

    public function test_deleting_and_restoring_a_member_announces_nothing(): void
    {
        $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->member->delete();
        $this->member->restore();

        $this->assertNoPaymentAnnounced();
    }

    public function test_deleting_a_member_for_good_withdraws_nothing(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->member->forceDelete();

        $this->assertNoPaymentAnnounced();
        $this->assertFalse(MembershipFeeModel::query()->whereKey($fee->id)->exists());
        $this->assertNull($this->app->make(FeePaymentSource::class)->payment($fee->id));
    }

    // A period with payments is not deleted, or they would go with it

    public function test_the_service_refuses_to_delete_a_period_with_payments(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        try {
            $this->app->make(MembershipServiceInterface::class)->delete($this->period->id);
            $this->fail('A period with payments was deleted.');
        } catch (MembershipHasPaymentsException) {
        }

        $this->assertTrue(MembershipModel::query()->whereKey($this->period->id)->exists());
        $this->assertTrue(MembershipFeeModel::query()->whereKey($fee->id)->exists());
        $this->assertNoPaymentAnnounced();
    }

    /** What a bulk action, or anything else that deletes the model, goes through */
    #[DataProvider('paidFees')]
    public function test_the_model_refuses_to_be_deleted_with_payments(string $amount, string $currency): void
    {
        $this->createFee($this->period, $amount, $currency);

        $this->expectException(MembershipHasPaymentsException::class);

        $this->period->delete();
    }

    /**
     * Whatever is marked as paid counts, also what is no payment for the core.
     *
     * @return iterable<string, array{string, string}>
     */
    public static function paidFees(): iterable
    {
        yield 'a payment' => ['30.00', 'EUR'];
        yield '0 €' => ['0.00', 'EUR'];
        yield 'another currency' => ['30.00', 'USD'];
    }

    /** The payment is recorded by somebody else once the period is on the screen */
    public function test_a_payment_recorded_meanwhile_is_seen_when_deleting_its_period(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->period->load('fees');
        $this->storeRaw($fee, 'paid_at', '2027-01-15 10:00:00');

        $this->expectException(MembershipHasPaymentsException::class);

        $this->period->delete();
    }

    /**
     * Whichever of the two comes second waits for the other: a period being deleted holds its row (which
     * a new fee needs) and its fees, and recording, editing or deleting a payment holds the fee.
     */
    public function test_deleting_a_period_and_saving_a_payment_lock_the_same_rows(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $fee = $this->createFee($this->period, paidAt: null);
        $deleted = $this->createFee($this->period, paidAt: null);
        $deletedInPanel = $this->createFee($this->period, paidAt: null);

        $this->assertSame(['memberships_fees'], $this->tablesLockedBy(fn () => $this->fees()->recordPayment(new RecordPaymentDTO($fee->id, 'cash', paidAt: '2027-01-15'))));
        $this->assertContains('memberships_fees', $this->tablesLockedBy(fn () => $this->edit($fee, ['is_paid' => false])));
        $this->assertSame(['memberships_fees'], $this->tablesLockedBy(fn () => $this->fees()->delete($deleted->id)));
        // The panel deletes through the service, not the copy it shows
        $this->assertContains('memberships_fees', $this->tablesLockedBy(fn () => $this->feesTab()
            ->callAction(TestAction::make('delete')->table($deletedInPanel), data: ['confirmation' => true])));
        $this->assertFalse(MembershipFeeModel::query()->whereKey($deletedInPanel->id)->exists());
        $this->assertSame(
            ['memberships_memberships', 'memberships_fees'],
            $this->tablesLockedBy(fn () => $this->app->make(MembershipServiceInterface::class)->delete($this->period->id)),
        );
    }

    public function test_a_payment_on_a_fee_that_is_gone_is_refused_not_announced(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->app->make(MembershipServiceInterface::class)->delete($this->period->id);
        $this->fakePaymentEvents();

        try {
            $this->fees()->recordPayment(new RecordPaymentDTO($fee->id, 'cash', paidAt: '2027-01-15'));
            $this->fail('A payment was recorded on a fee that is gone.');
        } catch (MembershipFeeNotFoundException) {
        }

        $this->assertNoPaymentAnnounced();
    }

    public function test_the_panel_refuses_to_delete_a_period_with_payments_and_says_why(): void
    {
        $this->createFee($this->period);

        $this->periodsTab()
            ->callAction(TestAction::make('delete')->table($this->period))
            ->assertNotified('No se puede borrar la cuota');

        $this->assertTrue(MembershipModel::query()->whereKey($this->period->id)->exists());
    }

    public function test_a_period_is_deleted_once_its_payments_are(): void
    {
        $fee = $this->createFee($this->period);
        $pending = $this->createFee($this->period, paidAt: null);
        $this->fees()->delete($fee->id);

        $this->periodsTab()->callAction(TestAction::make('delete')->table($this->period))->assertNotified();

        $this->assertFalse(MembershipModel::query()->whereKey($this->period->id)->exists());
        $this->assertFalse(MembershipFeeModel::query()->whereKey($pending->id)->exists());
    }

    private function fees(): MembershipFeeServiceInterface
    {
        return $this->app->make(MembershipFeeServiceInterface::class);
    }

    /**
     * @return Testable<FeesRelationManager>
     */
    private function feesTab(): Testable
    {
        return Livewire::test(FeesRelationManager::class, ['ownerRecord' => $this->member, 'pageClass' => EditMember::class]);
    }

    /**
     * @return Testable<MembershipsRelationManager>
     */
    private function periodsTab(): Testable
    {
        return Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->member, 'pageClass' => EditMember::class]);
    }

    /**
     * Opens «Editar» on the fee, changes only these fields and saves.
     *
     * @param  array<string, mixed>  $data
     */
    private function edit(MembershipFeeModel $fee, array $data): void
    {
        $this->feesTab()
            ->callAction(TestAction::make('edit')->table($fee), data: $data)
            ->assertHasNoFormErrors();
    }

    /**
     * @param  Closure(): mixed  $change
     * @return list<string> in the order they were locked
     */
    private function tablesLockedBy(Closure $change): array
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $change();
        DB::disableQueryLog();

        $tables = [];

        foreach (DB::getQueryLog() as ['query' => $sql]) {
            if (str_ends_with($sql, 'for update') && preg_match('/from "(memberships_\w+)"/', $sql, $table) === 1) {
                $tables[] = $table[1];
            }
        }

        return $tables;
    }

    private function assertNotice(string $feeId, PaymentNotice $notice): void
    {
        $this->assertPaymentAnnounced('memberships.fee', $feeId, $notice);
    }

    /** How many notices went out, whatever the payment */
    private function announcedInAll(): int
    {
        return MembershipFeeModel::query()->pluck('id')
            ->sum(fn (string $id): int => count($this->announcedPaymentNotices('memberships.fee', $id)));
    }
}
