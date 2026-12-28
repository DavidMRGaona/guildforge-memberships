<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\ListMembers;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\LeavingDayCorrector;
use Modules\Memberships\Tests\Support\RacesWithAnotherProcess;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

require_once __DIR__.'/../../Support/RacesWithAnotherProcess.php';

/**
 * The day somebody left while another process changes their record: whoever corrects it, deletes the record or
 * reactivates them waits, and decides on what the other one committed (memberships#154).
 */
final class LeavingDayRaceTest extends ModuleTestCase
{
    use InteractsWithModulePanel;
    use RacesWithAnotherProcess;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private string $id;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $this->openSecondConnection();
        $this->id = (string) Str::uuid();
        $this->second()->table('memberships_members')->insert([
            'id' => $this->id,
            'member_number' => $this->id,
            'first_name' => 'Ana',
            'last_name' => 'Prado',
            'member_type' => 'regular',
            'status' => 'inactive',
            'joined_at' => '2009-01-10 10:00:00',
            'updated_at' => '2025-02-01 10:00:00',
        ]);
        // Once the test's own transaction is undone, which holds a lock on the row until then
        $this->beforeApplicationDestroyed(function (): void {
            $this->closeSecondConnection(fn (Connection $second) => $second->table('memberships_members')->where('id', $this->id)->delete());
        });
        $this->actingAs(UserModel::factory()->admin()->create());
    }

    /**
     * @param  array<string, string>  $written
     */
    #[DataProvider('whatTheOtherDoes')]
    public function test_it_waits_and_then_decides_on_what_the_other_one_committed(array $written, LeavingDayCorrectionOutcome $expected): void
    {
        $actor = auth()->user();
        $this->assertInstanceOf(UserModel::class, $actor);

        $outcome = $this->whileAnother(
            fn (Connection $other) => $other->table('memberships_members')->where('id', $this->id)->update($written),
            fn (): LeavingDayCorrectionOutcome => $this->app->make(LeavingDayCorrector::class)->correct($this->id, new DateTimeImmutable('2025-01-15'), false, null, $actor),
        );

        $this->assertSame($expected, $outcome);
        $this->assertSame($written['left_on'] ?? null, MemberModel::everyRecord()->findOrFail($this->id)->left_on?->toDateString());
    }

    /** Several are deleted at once with the copies read before */
    public function test_deleting_never_writes_over_the_day_somebody_is_giving(): void
    {
        $read = MemberModel::everyRecord()->findOrFail($this->id);

        $this->whileAnother(
            fn (Connection $other) => $other->table('memberships_members')->where('id', $this->id)->update(['left_on' => '2025-01-20']),
            static fn (): ?bool => $read->delete(),
        );

        $stored = MemberModel::everyRecord()->findOrFail($this->id);
        $this->assertSame(['2025-01-20', null, true], [$stored->left_on?->toDateString(), $stored->left_by, $stored->trashed()]);
    }

    /** Reading the record again without its lock would still find it as it was, and bring back one that names nobody */
    public function test_reactivating_waits_for_whoever_is_emptying_the_record(): void
    {
        $this->registerOnAdminPanel([MemberResource::class]);
        $list = Livewire::test(ListMembers::class)
            ->filterTable('blocked', '1')
            ->mountAction(TestAction::make('reactivate')->table(MemberModel::everyRecord()->findOrFail($this->id)));

        $this->whileAnother(
            fn (Connection $other) => $other->table('memberships_members')->where('id', $this->id)->update(['anonymized_at' => '2026-01-01 10:00:00']),
            static fn () => $list->callMountedAction(),
        );

        $list->assertNotified('La ficha no se ha reactivado');
        $this->assertSame('inactive', MemberModel::everyRecord()->findOrFail($this->id)->status->value);
    }

    /** @return iterable<string, array{array<string, string>, LeavingDayCorrectionOutcome}> */
    public static function whatTheOtherDoes(): iterable
    {
        yield 'reactivates' => [['status' => 'active'], LeavingDayCorrectionOutcome::StillMember];
        yield 'deletes' => [['deleted_at' => '2026-01-01 10:00:00'], LeavingDayCorrectionOutcome::Deleted];
        yield 'empties' => [['anonymized_at' => '2026-01-01 10:00:00'], LeavingDayCorrectionOutcome::Anonymized];
        yield 'corrects it first' => [['left_on' => '2025-01-20'], LeavingDayCorrectionOutcome::Changed];
    }
}
