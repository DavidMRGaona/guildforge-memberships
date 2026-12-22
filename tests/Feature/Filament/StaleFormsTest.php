<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

require_once __DIR__.'/../../Support/CreatesMemberFees.php';

use App\Domain\Payments\PaymentNotice;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Application\DTOs\RecordPaymentDTO;
use Modules\Memberships\Application\Services\MembershipFeeServiceInterface;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\PaymentMethod;
use Modules\Memberships\Domain\Exceptions\PaymentNotRecordedException;
use Modules\Memberships\Filament\RelationManagers\FeesRelationManager;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Payments\FakesPaymentEvents;

/**
 * A dialog opened before somebody else changed the payment or the period it shows never undoes what
 * they did (memberships#127): nothing is saved, it says so, and what was written stays.
 */
final class StaleFormsTest extends ModuleTestCase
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

    public function test_editing_a_fee_never_undoes_a_payment_recorded_meanwhile(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->fakePaymentEvents();
        $dialog = $this->feesTab()->mountAction(TestAction::make('edit')->table($fee));
        $this->somebodyRecordsThePaymentOf($fee);

        $dialog->fillForm(['notes' => 'Paga en dos veces'])
            ->callMountedAction()
            ->assertNotified('El pago ha cambiado')
            ->assertActionHalted(TestAction::make('edit')->table($fee))
            ->assertSchemaStateSet(['notes' => 'Paga en dos veces']);

        $this->assertPaidBySomebodyElse($fee);
        $this->assertNull($fee->refresh()->notes);
    }

    public function test_insisting_on_the_same_dialog_is_refused_again_and_opening_it_again_saves(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $tab = $this->feesTab()->mountAction(TestAction::make('edit')->table($fee));
        $this->somebodyRecordsThePaymentOf($fee);

        $tab->fillForm(['notes' => 'Una nota'])->callMountedAction()->callMountedAction()->assertNotified('El pago ha cambiado');
        $this->assertNull($fee->refresh()->notes);

        $tab->unmountAction()
            ->callAction(TestAction::make('edit')->table($fee), data: ['notes' => 'Una nota'])
            ->assertHasNoFormErrors();
        $this->assertSame('Una nota', $fee->refresh()->notes);
        $this->assertSame(PaymentMethod::Card, $fee->payment_method);
    }

    /** Also what is no payment: somebody's notes would be lost just the same */
    public function test_editing_a_fee_never_undoes_the_notes_of_somebody_else(): void
    {
        $fee = $this->createFee($this->period);
        $dialog = $this->feesTab()->mountAction(TestAction::make('edit')->table($fee));
        MembershipFeeModel::query()->findOrFail($fee->id)->update(['notes' => 'Pagó su hermana']);

        $dialog->fillForm(['amount' => '40'])->callMountedAction()->assertNotified('El pago ha cambiado');

        $this->assertSame('Pagó su hermana', $fee->refresh()->notes);
        $this->assertSame('30.00', $fee->amount);
    }

    public function test_deleting_a_pending_fee_never_takes_a_payment_recorded_meanwhile(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->fakePaymentEvents();
        $dialog = $this->feesTab()->mountAction(TestAction::make('delete')->table($fee));
        $this->somebodyRecordsThePaymentOf($fee);

        $dialog->fillForm(['confirmation' => true])->callMountedAction()->assertNotified('El pago ha cambiado');

        $this->assertPaidBySomebodyElse($fee);
    }

    public function test_recording_a_payment_somebody_else_has_just_recorded_says_so(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->fakePaymentEvents();
        $dialog = $this->feesTab()->mountAction(TestAction::make('recordPayment')->table($fee));
        $this->somebodyRecordsThePaymentOf($fee);

        $dialog->fillForm(['paid_on' => '2027-02-02', 'payment_method' => 'cash'])
            ->callMountedAction()
            ->assertNotified('Este pago ya está cobrado')
            ->assertNotNotified('Pago registrado');

        $this->assertPaidBySomebodyElse($fee);
    }

    /** What was collected may not be what the fee says now */
    public function test_recording_the_payment_of_a_fee_whose_amount_changed_is_refused(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $dialog = $this->feesTab()->mountAction(TestAction::make('recordPayment')->table($fee));
        MembershipFeeModel::query()->findOrFail($fee->id)->update(['amount' => '40.00']);

        $dialog->fillForm(['paid_on' => '2027-02-02', 'payment_method' => 'cash'])
            ->callMountedAction()
            ->assertNotified('El pago ha cambiado')
            ->assertActionHalted(TestAction::make('recordPayment')->table($fee));

        $this->assertNull($fee->refresh()->paid_at);
    }

    public function test_the_service_never_records_a_payment_over_another(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $this->somebodyRecordsThePaymentOf($fee);

        try {
            $this->fees()->recordPayment(new RecordPaymentDTO($fee->id, 'cash', paidAt: '2027-02-02'));
            $this->fail('A payment was recorded over another.');
        } catch (PaymentNotRecordedException $refused) {
            $this->assertSame('already_paid', $refused->reason);
        }

        $this->assertSame(PaymentMethod::Card, $fee->refresh()->payment_method);
    }

    /** One stored before the form checked it: its payment would read as recorded and reach nobody */
    public function test_a_fee_in_a_currency_that_is_none_is_not_charged(): void
    {
        $fee = $this->createFee($this->period, currency: '€', paidAt: null);

        $this->feesTab()
            ->callAction(TestAction::make('recordPayment')->table($fee), data: ['paid_on' => '2027-02-02', 'payment_method' => 'cash'])
            ->assertNotified('No se ha registrado el pago')
            ->assertNotNotified('Pago registrado');

        $this->assertNull($fee->refresh()->paid_at);
    }

    public function test_editing_a_period_never_undoes_what_somebody_else_changed(): void
    {
        $fee = $this->createFee($this->period);
        $dialog = $this->periodsTab()->mountAction(TestAction::make('edit')->table($this->period));
        MembershipModel::query()->findOrFail($this->period->id)->update(['status' => 'cancelled', 'start_date' => '2028-01-01', 'end_date' => '2028-12-31']);
        $this->fakePaymentEvents();

        $dialog->fillForm(['notes' => 'Una nota'])
            ->callMountedAction()
            ->assertNotified('La cuota ha cambiado')
            ->assertActionHalted(TestAction::make('edit')->table($this->period))
            ->assertSchemaStateSet(['notes' => 'Una nota']);

        $this->period->refresh();
        $this->assertSame(MembershipStatus::Cancelled, $this->period->status);
        $this->assertSame('2028-01-01', $this->period->start_date->toDateString());
        $this->assertNull($this->period->notes);
        $this->assertPaymentNotAnnounced('memberships.fee', $fee->id);
    }

    public function test_a_period_nobody_changed_is_edited(): void
    {
        $this->periodsTab()
            ->callAction(TestAction::make('edit')->table($this->period), data: ['status' => 'cancelled', 'notes' => 'Se da de baja'])
            ->assertHasNoFormErrors();

        $this->period->refresh();
        $this->assertSame(MembershipStatus::Cancelled, $this->period->status);
        $this->assertSame('Se da de baja', $this->period->notes);
    }

    public function test_editing_a_period_deleted_meanwhile_says_so(): void
    {
        $id = $this->period->id;
        $dialog = $this->periodsTab()->mountAction(TestAction::make('edit')->table($this->period));
        $gone = false;
        DB::connection()->beforeStartingTransaction(static function () use ($id, &$gone): void {
            if (! $gone) {
                $gone = true;
                DB::table('memberships_memberships')->where('id', $id)->delete();
            }
        });

        $dialog->fillForm(['notes' => 'Una nota'])->callMountedAction()->assertNotified('La cuota ya no existe');

        $this->assertSame(0, MembershipModel::query()->count());
    }

    /** By card on 15 January, through another request */
    private function somebodyRecordsThePaymentOf(MembershipFeeModel $fee): void
    {
        $this->fees()->recordPayment(new RecordPaymentDTO($fee->id, 'card', 'TR-9', '2027-01-15'));
    }

    private function assertPaidBySomebodyElse(MembershipFeeModel $fee): void
    {
        $stored = MembershipFeeModel::query()->find($fee->id);

        $this->assertInstanceOf(MembershipFeeModel::class, $stored);
        $this->assertSame('2027-01-14 23:00:00', $stored->getRawOriginal('paid_at'));
        $this->assertSame(PaymentMethod::Card, $stored->payment_method);
        $this->assertSame('TR-9', $stored->transaction_reference);
        $this->assertPaymentAnnounced('memberships.fee', $fee->id, PaymentNotice::Recorded);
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
}
