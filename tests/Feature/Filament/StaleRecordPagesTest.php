<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

require_once __DIR__.'/../../Support/CreatesMemberFees.php';

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Filament\RelationManagers\MembershipsRelationManager;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\FeeStructureResource\Pages\EditFeeStructure;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The page of a member or of a fee structure opened before somebody else changed the record never
 * undoes what they did (memberships#128): nothing is saved, it says so, and what was written stays.
 */
final class StaleRecordPagesTest extends ModuleTestCase
{
    use CreatesMemberFees;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private MemberModel $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
        $this->actingAsPanelAdmin();
        $this->member = $this->createMember();
    }

    public function test_correcting_the_phone_never_brings_back_the_status_somebody_else_changed(): void
    {
        $page = $this->memberPage();
        $this->somebodyChangesTheMember(['status' => 'inactive']);

        $page->fillForm(['phone' => '600999999'])
            ->call('save')
            ->assertNotified('La ficha ha cambiado')
            ->assertNoRedirect()
            ->assertSchemaStateSet(['phone' => '600999999']);

        $this->member->refresh();
        $this->assertSame(MemberStatus::Inactive, $this->member->status);
        $this->assertSame('600123123', $this->member->phone);
    }

    /**
     * @param  array<string, non-empty-string>  $change
     */
    #[DataProvider('whatSomebodyElseChanges')]
    public function test_nothing_somebody_else_wrote_is_lost(array $change): void
    {
        $page = $this->memberPage();
        $this->somebodyChangesTheMember($change);

        $page->fillForm(['address' => 'Calle Menor 2'])->call('save')->assertNotified('La ficha ha cambiado');

        $stored = (array) DB::table('memberships_members')->where('id', $this->member->id)->first();
        foreach ($change as $column => $value) {
            $this->assertStringStartsWith($value, (string) $stored[$column]);
        }
        $this->assertSame('Calle Mayor 1', $stored['address']);
    }

    /**
     * @return iterable<string, array{array<string, non-empty-string>}>
     */
    public static function whatSomebodyElseChanges(): iterable
    {
        yield 'type' => [['member_type' => 'honorary']];
        yield 'contact' => [['email' => 'nueva@example.com']];
        yield 'notes' => [['notes' => 'Llamar por la tarde']];
        yield 'birth date' => [['birth_date' => '1990-05-04']];
        yield 'joined' => [['joined_at' => '2024-03-02 10:00:00']];
    }

    public function test_the_association_role_does_not_come_back(): void
    {
        RoleModel::firstOrCreate(['name' => 'socio'], ['display_name' => 'Socio']);
        config()->set('modules.settings.memberships.enable_role_assignment', true);
        config()->set('modules.settings.memberships.permanent_member_types', ['honorary']);
        $user = UserModel::factory()->create();
        $this->member->update(['member_type' => 'honorary', 'user_id' => $user->id]);
        $this->assertTrue($this->holdsTheRole($user));
        $page = $this->memberPage();
        $this->somebodyChangesTheMember(['status' => 'suspended']);
        $this->assertFalse($this->holdsTheRole($user));

        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha ha cambiado');

        $this->assertFalse($this->holdsTheRole($user));
    }

    public function test_the_account_somebody_else_unlinked_is_not_linked_again(): void
    {
        $this->member->update(['user_id' => UserModel::factory()->create()->id]);
        $page = $this->memberPage();
        $this->somebodyChangesTheMember(['user_id' => null]);

        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha ha cambiado');

        $this->assertNull($this->member->refresh()->user_id);
    }

    public function test_insisting_is_refused_again_and_opening_the_page_again_saves(): void
    {
        $page = $this->memberPage();
        $this->somebodyChangesTheMember(['status' => 'suspended']);

        $page->fillForm(['phone' => '600999999'])->call('save')->call('save')->assertNotified('La ficha ha cambiado');
        $this->assertSame('600123123', $this->member->refresh()->phone);

        $this->memberPage()
            ->fillForm(['phone' => '600999999'])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified('La ficha ha cambiado')
            ->assertRedirect(MemberResource::getUrl('index'));

        $this->member->refresh();
        $this->assertSame('600999999', $this->member->phone);
        $this->assertSame(MemberStatus::Suspended, $this->member->status);
    }

    public function test_a_field_corrected_after_an_error_is_saved(): void
    {
        $this->memberPage()
            ->fillForm(['first_name' => ''])->call('save')->assertHasFormErrors(['first_name'])
            ->fillForm(['first_name' => 'Eva', 'member_type' => 'student'])->call('save')->assertHasNoFormErrors();

        $this->member->refresh();
        $this->assertSame('Eva', $this->member->first_name);
        $this->assertSame(MemberType::Student, $this->member->member_type);
    }

    /** The button works until the list opens: a second click is nobody else's change */
    public function test_saving_twice_is_not_somebody_elses_change(): void
    {
        $this->memberPage()
            ->fillForm(['phone' => '600999999', 'birth_date' => '1990-05-04'])->call('save')
            ->fillForm(['notes' => 'Llamar por la tarde'])->call('save')
            ->assertHasNoFormErrors()
            ->assertNotNotified('La ficha ha cambiado');
        $this->member->refresh();
        $this->assertSame('600999999', $this->member->phone);
        $this->assertSame('Llamar por la tarde', $this->member->notes);

        $structure = $this->feeStructure();
        $this->feeStructurePage($structure)
            ->fillForm(['amount' => '31'])->call('save')
            ->fillForm(['description' => 'Curso completo'])->call('save')
            ->assertNotNotified('La tarifa ha cambiado');
        $this->assertSame('31.00', $structure->refresh()->amount);
        $this->assertSame('Curso completo', $structure->description);
    }

    public function test_what_somebody_else_changes_after_a_save_is_not_undone_either(): void
    {
        $page = $this->memberPage()->fillForm(['phone' => '600999999'])->call('save');
        $this->somebodyChangesTheMember(['status' => 'inactive']);

        $page->call('save')->assertNotified('La ficha ha cambiado');

        $this->assertSame(MemberStatus::Inactive, $this->member->refresh()->status);
    }

    /** They are other records: the page says nothing about them */
    public function test_a_period_changed_in_the_other_tab_does_not_stop_the_page(): void
    {
        $period = $this->createPeriod($this->member);
        $page = $this->memberPage();
        Livewire::test(MembershipsRelationManager::class, ['ownerRecord' => $this->member, 'pageClass' => EditMember::class])
            ->callAction(TestAction::make('edit')->table($period), data: ['notes' => 'Una nota'])
            ->assertHasNoFormErrors();

        $page->fillForm(['phone' => '600999999'])->call('save')->assertHasNoFormErrors();

        $this->assertSame('600999999', $this->member->refresh()->phone);
    }

    public function test_saving_a_member_deleted_meanwhile_says_so(): void
    {
        $page = $this->memberPage();
        MemberModel::query()->findOrFail($this->member->id)->delete();

        $page->set('data.phone', '600999999')->call('save')->assertNotified('La ficha está borrada')->assertNoRedirect();

        $this->assertSame('600123123', $this->member->refresh()->phone);
        $this->assertTrue($this->member->trashed());
    }

    /** Between the page reading the record again and locking it */
    public function test_a_member_changed_or_deleted_at_the_last_moment_is_not_saved(): void
    {
        $page = $this->memberPage();
        $this->atTheLastMoment('memberships_members', ['status' => 'suspended']);
        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha ha cambiado');
        $this->assertSame(MemberStatus::Suspended, $this->member->refresh()->status);

        $page = $this->memberPage();
        $this->atTheLastMoment('memberships_members', ['deleted_at' => '2027-01-01 10:00:00']);
        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha está borrada');
        $this->assertSame('600123123', $this->member->refresh()->phone);
    }

    // Fee structures

    public function test_describing_a_fee_structure_never_brings_back_the_amount_somebody_else_changed(): void
    {
        $structure = $this->feeStructure();
        $page = $this->feeStructurePage($structure);
        FeeStructureModel::query()->findOrFail($structure->id)->update(['amount' => '45.00']);

        $page->fillForm(['description' => 'Curso completo'])
            ->call('save')
            ->assertNotified('La tarifa ha cambiado')
            ->assertNoRedirect()
            ->assertSchemaStateSet(['description' => 'Curso completo']);

        $structure->refresh();
        $this->assertSame('45.00', $structure->amount);
        $this->assertNull($structure->description);

        $this->feeStructurePage($structure)->fillForm(['description' => 'Curso completo'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Curso completo', $structure->refresh()->description);
        $this->assertSame('45.00', $structure->amount);
    }

    public function test_a_fee_structure_never_takes_back_the_default_somebody_else_moved(): void
    {
        $old = $this->feeStructure(isDefault: true);
        $new = $this->feeStructure();
        $page = $this->feeStructurePage($old);
        FeeStructureModel::query()->findOrFail($new->id)->update(['is_default' => true]);

        $page->fillForm(['description' => 'La de antes'])
            ->call('save')
            ->assertNotified('La tarifa ha cambiado')
            ->assertNotNotified('Tarifa por defecto cambiada');

        $this->assertTrue($new->refresh()->is_default);
        $this->assertFalse($old->refresh()->is_default);
    }

    public function test_a_fee_structure_deleted_at_the_last_moment_says_so(): void
    {
        $structure = $this->feeStructure();
        $page = $this->feeStructurePage($structure);
        $this->atTheLastMoment('memberships_fee_structures', null);

        $page->fillForm(['description' => 'Curso completo'])->call('save')->assertNotified('La tarifa ya no existe')->assertNoRedirect();

        $this->assertSame(0, FeeStructureModel::query()->count());
    }

    /** There is no page left to answer: the one in the browser stays, and it knows what a 404 means */
    public function test_the_page_of_a_fee_structure_deleted_long_before_knows_what_to_say(): void
    {
        $structure = $this->feeStructure();
        $page = $this->feeStructurePage($structure);
        $this->assertSame('La tarifa ya no existe', $page->instance()->getErrorNotifications()[404]['title'] ?? null);
        FeeStructureModel::query()->findOrFail($structure->id)->delete();

        $page->call('save')->assertNotFound();
    }

    public function test_the_browser_cannot_change_what_was_read(): void
    {
        $page = $this->memberPage();

        $this->expectException(CannotUpdateLockedPropertyException::class);

        $page->set('read', 'forged');
    }

    /**
     * @return Testable<EditMember>
     */
    private function memberPage(): Testable
    {
        return Livewire::test(EditMember::class, ['record' => $this->member->getRouteKey()]);
    }

    /**
     * @return Testable<EditFeeStructure>
     */
    private function feeStructurePage(FeeStructureModel $structure): Testable
    {
        return Livewire::test(EditFeeStructure::class, ['record' => $structure->getRouteKey()]);
    }

    /**
     * Through another copy, as another request would.
     *
     * @param  array<string, string|null>  $change
     */
    private function somebodyChangesTheMember(array $change): void
    {
        MemberModel::query()->findOrFail($this->member->id)->update($change);
    }

    /**
     * Changes every row of the table, or deletes them, once: when the save begins its transaction.
     *
     * @param  array<string, string>|null  $change
     */
    private function atTheLastMoment(string $table, ?array $change): void
    {
        $done = false;
        DB::connection()->beforeStartingTransaction(static function () use ($table, $change, &$done): void {
            if ($done) {
                return;
            }

            $done = true;
            $change === null ? DB::table($table)->delete() : DB::table($table)->update($change);
        });
    }

    private function feeStructure(bool $isDefault = false): FeeStructureModel
    {
        return FeeStructureModel::create([
            'member_type' => 'regular',
            'period_type' => 'calendar_year',
            'amount' => '30.00',
            'currency' => 'EUR',
            'valid_from' => '2026-01-01',
            'is_default' => $isDefault,
        ]);
    }

    private function holdsTheRole(UserModel $user): bool
    {
        return $this->app->make(AuthorizationServiceInterface::class)->hasRole($user, 'socio');
    }
}
