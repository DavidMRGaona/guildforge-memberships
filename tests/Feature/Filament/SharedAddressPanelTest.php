<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Domain\Impersonation\Enums\ImpersonationMode;
use App\Infrastructure\Impersonation\ImpersonationContext;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Filament\Actions\Testing\TestAction;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\CreateMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** The mark of an address that several people use, in the panel (memberships#139). */
final class SharedAddressPanelTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const string EMAIL = 'familia@example.test';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private MemberModel $marta;

    private MemberModel $lucia;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class]);
        $this->actingAsPanelAdmin();
        $this->marta = $this->memberWith(['first_name' => 'Marta', 'email' => self::EMAIL]);
        $this->lucia = $this->memberWith(['email' => self::EMAIL]);
    }

    public function test_the_box_marks_and_unmarks_a_record(): void
    {
        $this->page($this->lucia)
            ->assertSchemaStateSet(['email_is_shared' => false])
            ->fillForm(['email_is_shared' => true])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);

        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    public function test_a_new_record_can_be_marked(): void
    {
        $new = ['first_name' => 'Ana', 'last_name' => 'Ruiz', 'member_type' => 'regular', 'status' => 'active', 'joined_at' => '2026-01-10 10:00:00'];

        Livewire::test(CreateMember::class)->fillForm([...$new, 'email' => 'ana@example.test', 'email_is_shared' => true])->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateMember::class)->fillForm([...$new, 'email' => 'eva@example.test'])->call('create')->assertHasNoFormErrors();

        $this->assertTrue(MemberModel::query()->where('email', 'ana@example.test')->sole()->email_is_shared);
        $this->assertFalse(MemberModel::query()->where('email', 'eva@example.test')->sole()->email_is_shared);
    }

    public function test_changing_the_address_marks_the_other_and_keeps_its_own_box(): void
    {
        $this->marta->update(['email_is_shared' => true]);

        $this->page($this->marta)->fillForm(['email' => 'marta@example.test'])->call('save')->assertHasNoFormErrors();

        $this->assertSame(['marta@example.test', true], [$this->stored($this->marta)->email, $this->stored($this->marta)->email_is_shared]);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_taking_the_account_off_marks_a_record_with_another_address(): void
    {
        $account = UserModel::factory()->create(['email' => 'lucia@example.test', 'email_verified_at' => now()]);
        $this->lucia->update(['user_id' => $account->id]);

        $this->page($this->lucia)->fillForm(['user_id' => null])->call('save')->assertHasNoFormErrors();
        $this->assertSame([null, true], [$this->stored($this->lucia)->user_id, $this->stored($this->lucia)->email_is_shared]);

        $this->page($this->lucia)->fillForm(['email_is_shared' => false])->call('save')->assertHasNoFormErrors();
        $this->assertFalse($this->stored($this->lucia)->email_is_shared, 'Whoever looked into it may take it off');
    }

    public function test_deleting_one_marks_the_other(): void
    {
        Livewire::test(ListMembers::class)->callAction(TestAction::make('delete')->table($this->marta))->assertHasNoActionErrors();

        $this->assertSoftDeleted($this->marta);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    public function test_deleting_several_at_once_marks_the_one_left(): void
    {
        $ana = $this->memberWith(['first_name' => 'Ana', 'email' => self::EMAIL]);

        Livewire::test(ListMembers::class)
            ->selectTableRecords([$this->marta->id, $ana->id])
            ->callAction(TestAction::make('delete')->table()->bulk())
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($this->marta);
        $this->assertSoftDeleted($ana);
        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
    }

    /** The form knows nothing of the mark that came meanwhile, and would take it off */
    public function test_a_form_open_before_the_mark_never_takes_it_off(): void
    {
        $page = $this->page($this->lucia);
        $this->stored($this->marta)->delete();

        $page->fillForm(['phone' => '600999999'])->call('save')->assertNotified('La ficha ha cambiado');

        $this->assertTrue($this->stored($this->lucia)->email_is_shared);
        $this->assertSame('600123123', $this->stored($this->lucia)->phone);
    }

    public function test_saving_locks_every_record_with_the_address_in_order(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $page = $this->page($this->marta)->fillForm(['email' => 'marta@example.test']);
        DB::enableQueryLog();
        $page->call('save')->assertHasNoFormErrors();

        $lock = (string) collect(DB::getQueryLog())->pluck('query')->first(static fn (string $query): bool => str_ends_with($query, 'for update'));
        $this->assertStringContainsString('LOWER(TRIM(email)) = ?', $lock);
        $this->assertStringContainsString('order by "id" asc', $lock);
    }

    public function test_nothing_is_marked_while_impersonating_in_read_only_mode(): void
    {
        $target = $this->actingAsPanelAdmin();
        app(ImpersonationContext::class)->activate(UserModel::factory()->admin()->create(), $target, ImpersonationMode::ReadOnly, 'log-id');

        $this->page($this->lucia)->fillForm(['email_is_shared' => true])->call('save');

        $this->assertFalse($this->stored($this->lucia)->email_is_shared);
    }

    /**
     * @return Testable<Component>
     */
    private function page(MemberModel $member): Testable
    {
        return Livewire::test(EditMember::class, ['record' => $member->getRouteKey()]);
    }
}
