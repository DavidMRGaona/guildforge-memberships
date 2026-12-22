<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

require_once __DIR__.'/../../Support/CreatesMemberFees.php';

use App\Domain\Payments\PaymentNotice;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Application\DTOs\RecordPaymentDTO;
use Modules\Memberships\Application\Services\MembershipFeeServiceInterface;
use Modules\Memberships\Application\Services\MembershipServiceInterface;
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
use PHPUnit\Framework\Attributes\DataProvider;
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

    // The dialog says which fee it is and how it is now: the table behind may be older

    public function test_the_dialog_to_delete_a_fee_paid_after_the_table_was_drawn_says_it_is_paid(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $tab = $this->feesTab();
        $this->somebodyRecordsThePaymentOf($fee);

        $tab->mountAction(TestAction::make('delete')->table($fee));

        $this->assertSame('30,00 € · Año natural 2027 · Pagado el 15/01/2027. Este pago está cobrado: al borrarlo se anula el cobro.', $this->shownIn($tab));
    }

    public function test_the_dialogs_say_which_fee_they_are_about(): void
    {
        $this->travelTo('2027-01-20 12:00:00');
        $pending = $this->createFee($this->createPeriod($this->member, '2026-09-01', '2027-08-31', 'academic_year'), amount: '1234.50', currency: 'USD', paidAt: null);
        $wrong = $this->createFee($this->period, currency: '€', paidAt: null);

        $this->assertSame('1.234,50 US$ · Año académico 2026–2027 · Pendiente, vence el 31/01/2027', $this->shownIn($this->feesTab()->mountAction(TestAction::make('recordPayment')->table($pending))));
        $this->assertSame('30,00 € · Año natural 2027 · Pendiente, vence el 31/01/2027', $this->shownIn($this->feesTab()->mountAction(TestAction::make('delete')->table($wrong))));

        $this->travelTo('2027-02-01 12:00:00');
        $this->assertSame('30,00 € · Año natural 2027 · Venció el 31/01/2027', $this->shownIn($this->feesTab()->mountAction(TestAction::make('delete')->table($wrong))));
    }

    /** Whoever sees it is paid and deletes it does annul the payment */
    public function test_a_fee_shown_as_paid_is_deleted(): void
    {
        $fee = $this->createFee($this->period);
        $this->fakePaymentEvents();

        $this->feesTab()->callAction(TestAction::make('delete')->table($fee), data: ['confirmation' => true])->assertHasNoFormErrors();

        $this->assertPaymentAnnounced('memberships.fee', $fee->id, PaymentNotice::Withdrawn);
    }

    // Gone while the dialog was open, long before it is sent

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('feeDialogs')]
    public function test_a_fee_deleted_with_its_dialog_open_says_so(string $action, array $data): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $dialog = $this->feesTab()->mountAction(TestAction::make($action)->table($fee))->fillForm($data);
        $this->fees()->delete($fee->id);

        $dialog->call('callMountedAction')
            ->assertNotified('El pago ya no existe')
            ->assertNotNotified('Pago registrado');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function feeDialogs(): iterable
    {
        yield 'edit' => ['edit', ['notes' => 'Una nota']];
        yield 'record the payment' => ['recordPayment', ['paid_on' => '2027-02-02', 'payment_method' => 'cash']];
        yield 'delete' => ['delete', ['confirmation' => true]];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    #[DataProvider('periodDialogs')]
    public function test_a_period_deleted_with_its_dialog_open_says_so(string $action, array $data): void
    {
        $dialog = $this->periodsTab()->mountAction(TestAction::make($action)->table($this->period));

        // The one to delete has no form
        if ($data !== []) {
            $dialog->fillForm($data);
        }

        $this->app->make(MembershipServiceInterface::class)->delete($this->period->id);

        $dialog->call('callMountedAction')->assertNotified('La cuota ya no existe');
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function periodDialogs(): iterable
    {
        yield 'edit' => ['edit', ['notes' => 'Una nota']];
        yield 'delete' => ['delete', []];
    }

    public function test_deleting_a_period_somebody_else_changed_is_refused(): void
    {
        $dialog = $this->periodsTab()->mountAction(TestAction::make('delete')->table($this->period));
        MembershipModel::query()->findOrFail($this->period->id)->update(['notes' => 'No borrar']);

        $dialog->callMountedAction()->assertNotified('La cuota ha cambiado');

        $this->assertTrue(MembershipModel::query()->whereKey($this->period->id)->exists());
    }

    // What is compared is what the open dialog read, and nothing else

    public function test_a_second_dialog_of_the_same_tab_compares_its_own_fee(): void
    {
        $first = $this->createFee($this->period, paidAt: null);
        $second = $this->createFee($this->period, amount: '45.00', paidAt: null);
        $tab = $this->feesTab()->mountAction(TestAction::make('edit')->table($first))->unmountAction();
        $this->fees()->delete($first->id);

        $tab->callAction(TestAction::make('edit')->table($second), data: ['notes' => 'La segunda'])->assertHasNoFormErrors();
        $this->assertSame('La segunda', $second->refresh()->notes);

        // Nor does a new fee ask for the one read before
        $tab->mountAction(TestAction::make('edit')->table($second))->unmountAction();
        $this->fees()->delete($second->id);
        $tab->callAction(TestAction::make('create')->table(), data: [
            'membership_id' => $this->period->id,
            'amount' => '10',
            'currency' => 'EUR',
            'due_date' => '2027-01-31',
        ])->assertHasNoFormErrors();
        $this->assertSame('10.00', MembershipFeeModel::query()->sole()->amount);
    }

    public function test_correcting_a_field_keeps_what_was_read(): void
    {
        $fee = $this->createFee($this->period, paidAt: null);
        $other = $this->createFee($this->period, paidAt: null);

        $this->feesTab()->mountAction(TestAction::make('edit')->table($fee))
            ->fillForm(['amount' => ''])->callMountedAction()->assertHasFormErrors(['amount'])
            ->fillForm(['amount' => '40'])->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame('40.00', $fee->refresh()->amount);

        $dialog = $this->feesTab()->mountAction(TestAction::make('edit')->table($other))
            ->fillForm(['amount' => ''])->callMountedAction()->assertHasFormErrors(['amount']);
        $this->fees()->recordPayment(new RecordPaymentDTO($other->id, 'card', 'TR-9', '2027-01-15'));
        $dialog->fillForm(['amount' => '40'])->callMountedAction()->assertNotified('El pago ha cambiado');

        $this->assertSame('30.00', $other->refresh()->amount);
        $this->assertSame(PaymentMethod::Card, $other->payment_method);
    }

    #[DataProvider('whatTheServerKeeps')]
    public function test_the_browser_cannot_change_what_was_read(string $property): void
    {
        $fee = $this->createFee($this->period);
        $dialog = $this->feesTab()->mountAction(TestAction::make('edit')->table($fee));

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $dialog->set($property, 'forged');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function whatTheServerKeeps(): iterable
    {
        yield 'fingerprint' => ['read'];
        yield 'record' => ['readId'];
        yield 'description' => ['shown'];
    }

    /**
     * The description of the open dialog, with plain spaces.
     *
     * @param  Testable<FeesRelationManager>  $dialog
     */
    private function shownIn(Testable $dialog): string
    {
        $description = $dialog->instance()->getMountedAction()?->getModalDescription();
        $this->assertIsString($description);

        return str_replace("\u{A0}", ' ', $description);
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
