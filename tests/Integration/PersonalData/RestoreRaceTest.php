<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Memberships\Domain\Enums\MemberRestorationOutcome;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\MemberRestorer;
use Tests\Support\Modules\ModuleTestCase;

/**
 * Restoring a record while somebody else empties it, on two real connections (PostgreSQL only: SQLite has no
 * row locks). The restoration waits and then decides on what the other one committed (memberships#161).
 *
 * What both see is committed by the second connection and deleted at the end. The test's own connection stays
 * in its usual transaction.
 */
final class RestoreRaceTest extends ModuleTestCase
{
    private const string SECOND = 'memberships_restore_race';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    /** @var list<string> in the order of their ids */
    private array $ids;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        config(['database.connections.'.self::SECOND => config('database.connections.'.config('database.default'))]);
        $ids = [(string) Str::uuid(), (string) Str::uuid(), (string) Str::uuid()];
        sort($ids);
        $this->ids = $ids;

        foreach ($ids as $index => $id) {
            $this->second()->table('memberships_members')->insert([
                'id' => $id,
                'member_number' => $id,
                'first_name' => 'Ana',
                'last_name' => 'Prado',
                // The first and the last share it
                'email' => ($index === 1 ? 'sola' : 'casa')."-{$ids[0]}@example.test",
                'member_type' => 'regular',
                'status' => 'active',
                'joined_at' => '2009-01-10 10:00:00',
                'left_on' => '2010-01-01',
                'deleted_at' => '2010-01-01 10:00:00',
            ]);
        }

        // Once the test's own transaction is undone, which holds locks on these rows until then
        $this->beforeApplicationDestroyed(function (): void {
            $second = $this->second();

            while ($second->transactionLevel() > 0) {
                $second->rollBack();
            }

            $second->table('memberships_members')->whereIn('id', $this->ids)->delete();
            DB::purge(self::SECOND);
        });

        $this->actingAs(UserModel::factory()->admin()->create());
    }

    public function test_restoring_waits_for_whoever_is_emptying_the_record_and_changes_nothing_then(): void
    {
        $this->second()->beginTransaction();
        $this->empty($this->ids[1]);

        $this->assertWaits(fn (): MemberRestorationOutcome => $this->restore($this->ids[1]));

        $this->second()->commit();
        $this->assertSame(MemberRestorationOutcome::Anonymized, $this->restore($this->ids[1]));
        $record = $this->stored($this->ids[1]);
        $this->assertTrue($record->trashed());
        $this->assertSame('2010-01-01', $record->left_on?->toDateString());
    }

    /** Emptying one marks the others with its address: both take those rows first, in the order of their ids */
    public function test_it_waits_too_for_whoever_is_emptying_another_with_the_same_address(): void
    {
        $this->second()->beginTransaction();
        $this->second()->table('memberships_members')->whereIn('id', [$this->ids[0], $this->ids[2]])->orderBy('id')->lockForUpdate()->get(['id']);
        $this->empty($this->ids[0]);

        $this->assertWaits(fn (): MemberRestorationOutcome => $this->restore($this->ids[2]));

        $this->second()->commit();
        $this->assertSame(MemberRestorationOutcome::Restored, $this->restore($this->ids[2]));
        $this->assertFalse($this->stored($this->ids[2])->trashed());
    }

    /**
     * Inside a transaction what each one locks is kept until the end. Whoever restores the same ones the other
     * way round would wait for the first one while the first one waits for them: all are taken at once instead.
     */
    public function test_several_restored_in_one_transaction_are_all_held_before_the_first_changes(): void
    {
        // Somebody else has the last one: nothing is taken before waiting for it but what comes before
        $this->second()->beginTransaction();
        $this->second()->table('memberships_members')->where('id', $this->ids[2])->lockForUpdate()->get(['id']);
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $this->assertWaits(fn (): array => app(MemberRestorer::class)->restoreAll([$this->ids[2], $this->ids[1], $this->ids[0]], $this->actor()));

        $this->assertSame([], array_values(array_filter($queries, static fn (string $sql): bool => str_starts_with($sql, 'update "memberships_members"'))));
        $this->second()->commit();
        $this->assertSame(
            array_fill_keys($this->ids, MemberRestorationOutcome::Restored),
            app(MemberRestorer::class)->restoreAll([$this->ids[2], $this->ids[1], $this->ids[0]], $this->actor()),
        );
    }

    /** As the nightly run leaves it */
    private function empty(string $id): void
    {
        $this->second()->table('memberships_members')->where('id', $id)->update(['first_name' => 'Socio/a', 'email' => null, 'anonymized_at' => now()]);
    }

    private function restore(string $id): MemberRestorationOutcome
    {
        return app(MemberRestorer::class)->restore($id, $this->actor());
    }

    private function actor(): UserModel
    {
        $user = auth()->user();
        $this->assertInstanceOf(UserModel::class, $user);

        return $user;
    }

    private function stored(string $id): MemberModel
    {
        return MemberModel::everyRecord()->findOrFail($id);
    }

    private function second(): Connection
    {
        return DB::connection(self::SECOND);
    }

    /**
     * @param  \Closure(): mixed  $attempt
     */
    private function assertWaits(\Closure $attempt): void
    {
        try {
            DB::transaction(function () use ($attempt): void {
                DB::statement("SET LOCAL lock_timeout = '300ms'");
                $attempt();
            });
            $this->fail('It did not wait.');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', $exception->getCode());
        }

        DB::statement('SET LOCAL lock_timeout = 0');
    }
}
