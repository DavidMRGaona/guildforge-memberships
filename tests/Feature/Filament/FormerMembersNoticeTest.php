<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Filament;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Filament\Pages\Settings\PrivacySettings;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Modules\Memberships\Filament\Resources\FeeStructureResource;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/** The list says that former members are not in it, and their record until when it is kept (memberships#145). */
final class FormerMembersNoticeTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    private const array SECRETARY = ['memberships:members.view_any', 'memberships:members.view', 'memberships:members.update'];

    private const array GUARDIAN = [...self::SECRETARY, 'memberships:members.view_blocked'];

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->registerOnAdminPanel([MemberResource::class, FeeStructureResource::class]);
        $this->travelTo('2026-12-23 12:00:00');
        $this->policy(FakeRetentionPolicy::defaults());
    }

    public function test_whoever_cannot_see_them_reads_what_happens_but_not_how_many(): void
    {
        $this->threeLeft();

        $this->list(self::SECRETARY)
            ->assertSee(['En esta lista no están todos los socios', 'Se conservan 6 años desde la baja', 'no se puede deshacer', 'Las lleva la administración'])
            ->assertDontSee(['Ahora hay', 'Ver las fichas de baja', 'Abrir Privacidad']);
    }

    /** A filter forged in the address says nothing either */
    public function test_a_forged_filter_changes_nothing_for_whoever_cannot_see_them(): void
    {
        $this->threeLeft();
        $this->actingAs($this->viewerWith(self::SECRETARY));

        Livewire::withQueryParams(['filters' => ['blocked' => ['value' => '1']]])->test(ListMembers::class)
            ->assertSee('En esta lista no están todos los socios')
            ->assertDontSee(['Ahora hay', 'Ocultar las fichas de baja']);
    }

    public function test_whoever_may_see_them_reads_how_many_and_gets_there(): void
    {
        [$deleted, $expelled, $empty] = $this->threeLeft();
        $stays = $this->memberWith(['first_name' => 'Inés', 'email' => 'ines@example.test']);

        $this->list(self::GUARDIAN)
            ->assertSee(['Ahora hay 3', 'Ver las fichas de baja'])
            ->assertSeeHtml(e(MemberResource::getUrl('index', ['filters' => ['blocked' => ['value' => '1']]])))
            ->assertDontSee(['Las lleva la administración', 'Abrir Privacidad']);

        // The button's own address
        Livewire::withQueryParams(['filters' => ['blocked' => ['value' => '1']]])->test(ListMembers::class)
            ->assertCanSeeTableRecords([$this->stored($deleted), $expelled, $this->stored($empty)])
            ->assertCanNotSeeTableRecords([$stays])
            ->assertCountTableRecords(3)
            ->assertSee(['La lista muestra ahora fichas de baja', 'Ocultar las fichas de baja'])
            ->assertDontSee('En esta lista no están todos los socios');
    }

    public function test_with_nobody_gone_it_says_so(): void
    {
        $this->memberWith();

        $this->list(self::GUARDIAN)->assertSee('Ahora no hay ninguna')->assertDontSee('Ver las fichas de baja');
    }

    public function test_only_whoever_may_change_the_period_gets_the_way_to_it(): void
    {
        $this->actingAsPanelAdmin();

        Livewire::test(ListMembers::class)->assertSee('Abrir Privacidad')->assertSeeHtml(PrivacySettings::getUrl());
    }

    public function test_it_says_the_period_the_site_has_now(): void
    {
        $this->policy(FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $this->list(self::SECRETARY)->assertSee('Se conservan 1 año desde la baja');

        $this->policy(FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $this->list(self::SECRETARY)->assertSee('Se conservan sin fecha de fin')->assertDontSee('no se puede deshacer');

        // No figure, and never taken for a period that is off
        $this->policy(FakeRetentionPolicy::failing());
        $this->list(self::SECRETARY)
            ->assertSee(['no se puede leer si tienen un plazo', 'Si lo tienen'])
            ->assertDontSee(['sin fecha de fin', '6 años']);
    }

    public function test_a_blocked_record_says_when_it_loses_its_data(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2024-02-29']);
        $this->actingAs($this->viewerWith(self::GUARDIAN));
        $page = fn (): Testable => Livewire::test(EditMember::class, ['record' => $member->getRouteKey()]);

        $page()->assertSee('Perderá sus datos personales el 28/02/2030');

        $this->policy(FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $page()->assertSee('en la próxima revisión nocturna');

        $this->policy(FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $page()->assertSee('Se conserva sin fecha de fin');

        $this->policy(FakeRetentionPolicy::failing());
        $page()->assertSee('no se puede leer si tiene una fecha de fin')->assertDontSee('sin fecha de fin');

        // A membership that has not ended puts it off
        $this->policy(FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));
        $this->periodOf($member, '2026-01-01', '2026-12-31');
        $page()->assertSee('Perderá sus datos personales el 01/01/2027')->assertDontSee('próxima revisión nocturna');
    }

    public function test_a_member_and_an_empty_record_say_nothing_of_it(): void
    {
        $empty = $this->threeLeft()[2];
        $this->actingAs($this->viewerWith(self::GUARDIAN));

        foreach ([$this->memberWith(), $empty] as $member) {
            Livewire::test(EditMember::class, ['record' => $member->getRouteKey()])->assertDontSee(['Perderá sus datos', 'sin fecha de fin']);
        }
    }

    private function policy(FakeRetentionPolicy $policy): void
    {
        $this->app->instance(RetentionPolicyInterface::class, $policy);
    }

    /**
     * @param  list<string>  $permissions
     * @return Testable<ListMembers>
     */
    private function list(array $permissions): Testable
    {
        $this->actingAs($this->viewerWith($permissions));

        return Livewire::test(ListMembers::class);
    }

    /** @return array{MemberModel, MemberModel, MemberModel} deleted, expelled and already without data */
    private function threeLeft(): array
    {
        $deleted = $this->memberWith(['email' => 'borrada@example.test']);
        $deleted->delete();
        $expelled = $this->memberWith(['email' => 'expulsada@example.test', 'status' => 'expelled']);
        $empty = $this->memberWith(['email' => null, 'status' => 'inactive']);
        $empty->forceFill(['anonymized_at' => now()])->saveQuietly();

        return [$deleted, $expelled, $empty];
    }
}
