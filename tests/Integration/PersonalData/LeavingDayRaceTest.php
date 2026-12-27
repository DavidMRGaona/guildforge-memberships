<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Memberships\Domain\Enums\LeavingDayCorrectionOutcome;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\LeavingDayCorrector;
use Modules\Memberships\Tests\Support\RacesWithAnotherProcess;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

require_once __DIR__.'/../../Support/RacesWithAnotherProcess.php';

/**
 * Correcting the day somebody left while another process changes their record: it waits, and decides on what the
 * other one committed (memberships#154).
 */
final class LeavingDayRaceTest extends ModuleTestCase
{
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

    /** @return iterable<string, array{array<string, string>, LeavingDayCorrectionOutcome}> */
    public static function whatTheOtherDoes(): iterable
    {
        yield 'reactivates' => [['status' => 'active'], LeavingDayCorrectionOutcome::StillMember];
        yield 'deletes' => [['deleted_at' => '2026-01-01 10:00:00'], LeavingDayCorrectionOutcome::Deleted];
        yield 'empties' => [['anonymized_at' => '2026-01-01 10:00:00'], LeavingDayCorrectionOutcome::Anonymized];
        yield 'corrects it first' => [['left_on' => '2025-01-20'], LeavingDayCorrectionOutcome::Changed];
    }
}
