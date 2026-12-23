<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\PersonalData\PersonalDataErasureOutcome;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

/**
 * Two records with an address written at the same time, on two real connections (PostgreSQL only: SQLite
 * has no row locks). Whoever comes second waits (it gives up after a moment, which proves it waited) and
 * then works on what the first one committed (memberships#139).
 *
 * What both see is committed by the second connection and deleted at the end. The test's own connection
 * stays in its usual transaction.
 */
final class SharedAddressRaceTest extends ModuleTestCase
{
    private const string SECOND = 'memberships_race';

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private string $marta;

    private string $lucia;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Row locks need PostgreSQL');
        }

        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        config(['database.connections.'.self::SECOND => config('database.connections.'.config('database.default'))]);
        [$this->marta, $this->lucia] = [(string) Str::uuid(), (string) Str::uuid()];

        foreach ([$this->marta => 'inactive', $this->lucia => 'active'] as $id => $status) {
            $this->second()->table('memberships_members')->insert([
                'id' => $id,
                'member_number' => $id,
                'first_name' => 'Ana',
                'last_name' => 'Prado',
                'email' => $this->email(),
                'member_type' => 'regular',
                'status' => $status,
                'joined_at' => '2009-01-10 10:00:00',
                'left_on' => $status === 'inactive' ? '2010-01-01' : null,
            ]);
        }

        // Once the test's own transaction is undone, which holds locks on these rows until then
        $this->beforeApplicationDestroyed(function (): void {
            $second = $this->second();

            while ($second->transactionLevel() > 0) {
                $second->rollBack();
            }

            $second->table('memberships_members')->whereIn('id', [$this->marta, $this->lucia])->delete();
            DB::purge(self::SECOND);
        });
    }

    /** Who shares the address is only known once the other one is saved */
    public function test_anonymizing_one_waits_for_whoever_is_saving_the_other(): void
    {
        $anonymize = fn (): bool => app(FormerMemberAnonymizer::class)->anonymizeIfOver($this->marta, app(FormerMemberRetention::class));
        $this->second()->beginTransaction();
        $this->second()->table('memberships_members')->where('id', $this->lucia)->update(['email' => 'lucia@example.test']);

        $this->assertWaits($anonymize);

        $this->second()->commit();
        $this->assertTrue($anonymize());
        $this->assertFalse($this->stored($this->lucia)->email_is_shared, 'It had left the address already');
    }

    /** Never between the two writes, when the one left would look like the only one */
    public function test_an_erasure_waits_for_the_other_to_be_anonymized_and_finds_the_mark(): void
    {
        $erase = fn (): PersonalDataErasureOutcome => app(MemberPersonalDataSource::class)->eraseFor(PersonalDataSubject::forEmail($this->email()))->outcome;
        $this->second()->beginTransaction();
        $this->second()->table('memberships_members')->where('id', $this->lucia)->update(['email_is_shared' => true]);
        $this->second()->table('memberships_members')->where('id', $this->marta)->update(['email' => null, 'anonymized_at' => now()]);

        $this->assertWaits($erase);
        // Without waiting, what is committed: still the two of them
        $this->assertSame(['notice'], array_keys(app(MemberPersonalDataSource::class)->exportFor(PersonalDataSubject::forEmail($this->email()))->data));

        $this->second()->commit();
        $this->assertSame(PersonalDataErasureOutcome::RetainedByLaw, $erase());
        $this->assertSame(['notice'], array_keys(app(MemberPersonalDataSource::class)->exportFor(PersonalDataSubject::forEmail($this->email()))->data));
    }

    private function stored(string $id): MemberModel
    {
        return MemberModel::everyRecord()->findOrFail($id);
    }

    private function email(): string
    {
        return "{$this->marta}@example.test";
    }

    private function second(): Connection
    {
        return DB::connection(self::SECOND);
    }

    /**
     * @param  Closure(): mixed  $attempt
     */
    private function assertWaits(Closure $attempt): void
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
