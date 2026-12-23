<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\Privacy\Services\RetentionPolicyInterface;
use App\Domain\Privacy\Enums\RetentionPeriodKey;
use App\Domain\Privacy\ValueObjects\RetentionPeriod;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Log;
use Modules\Memberships\Console\Commands\AnonymizeFormerMembers;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Infrastructure\Payments\FeePaymentSource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberRetention;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Privacy\FakeRetentionPolicy;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

final class AnonymizeFormerMembersTest extends ModuleTestCase
{
    use CreatesBlockedMembers;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-22T12:00:00+01:00'));
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults());
        $this->app->make(Kernel::class)->registerCommand($this->app->make(AnonymizeFormerMembers::class));
    }

    public function test_a_record_is_anonymized_the_day_its_period_ends_and_not_before(): void
    {
        $over = $this->memberWith(['status' => 'inactive', 'left_on' => '2020-12-22', 'user_id' => UserModel::factory()->create()->id]);
        $almost = $this->memberWith(['status' => 'expelled', 'left_on' => '2020-12-23']);

        $this->runCommand(Command::SUCCESS);

        $record = $this->stored($over);
        $this->assertSame('Socio/a nº '.$over->member_number, $record->full_name);
        $this->assertSame([null, null, null, null, null, null], [$record->email, $record->phone, $record->birth_date, $record->address, $record->notes, $record->user_id]);
        $this->assertSame(['regular', 'inactive', '2020-12-22'], [$record->member_type->value, $record->status->value, $record->left_on?->toDateString()]);
        $this->assertNotNull($record->anonymized_at);
        $this->assertSame('Lucía', $this->stored($almost)->first_name);
    }

    public function test_a_leap_day_ends_on_the_28th(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2024-02-29']);
        $this->travelTo(CarbonImmutable::parse('2030-02-27T12:00:00+01:00'));
        $this->runCommand(Command::SUCCESS);
        $this->assertNull($this->stored($member)->anonymized_at);

        $this->travelTo(CarbonImmutable::parse('2030-02-28T12:00:00+01:00'));
        $this->runCommand(Command::SUCCESS);
        $this->assertNotNull($this->stored($member)->anonymized_at);
    }

    public function test_a_current_or_suspended_member_is_never_anonymized(): void
    {
        $active = $this->memberWith(['joined_at' => '1990-01-01']);
        $suspended = $this->memberWith(['status' => 'suspended', 'joined_at' => '1990-01-01']);

        $this->runCommand(Command::SUCCESS);

        $this->assertNull($this->stored($active)->anonymized_at);
        $this->assertNull($this->stored($suspended)->anonymized_at);
    }

    /** Never too early: what is not known counts from the last time it was written, or from the deletion */
    public function test_one_who_left_before_the_day_was_kept_counts_from_the_record_itself(): void
    {
        $old = $this->memberWith(['status' => 'inactive']);
        $this->forgetLeavingDay($old, '2020-12-01 10:00:00');
        $recent = $this->memberWith(['status' => 'inactive', 'left_on' => null]);
        $this->forgetLeavingDay($recent, '2021-02-01 10:00:00');
        $deleted = $this->memberWith();
        $deleted->delete();
        MemberModel::everyRecord()->whereKey($deleted->id)->toBase()->update(['left_on' => null, 'deleted_at' => '2019-01-01 10:00:00']);

        $this->runCommand(Command::SUCCESS);

        $this->assertSame('2020-12-01', $this->stored($old)->left_on?->toDateString());
        $this->assertNotNull($this->stored($old)->anonymized_at);
        $this->assertNull($this->stored($recent)->anonymized_at);
        $this->assertNotNull($this->stored($deleted)->anonymized_at);
    }

    /** Creating or charging a membership does not write the record, so its last change may be much older */
    public function test_one_who_left_without_a_day_counts_from_the_end_of_their_last_membership_when_later(): void
    {
        $over = $this->memberWith(['status' => 'inactive']);
        $this->periodOf($over, '2020-01-01', '2020-12-22', 'expired');
        $inside = $this->memberWith(['status' => 'inactive']);
        $this->periodOf($inside, '2020-01-01', '2020-12-23', 'expired');
        $cancelled = $this->memberWith(['status' => 'inactive']);
        $this->periodOf($cancelled, '2025-01-01', '2025-12-31', 'cancelled');

        foreach ([$over, $inside, $cancelled] as $member) {
            $this->forgetLeavingDay($member, '2015-01-01 10:00:00');
        }

        $this->assertSame('2020-12-23', $this->stored($inside)->leftOn()?->format('Y-m-d'));

        $this->runCommand(Command::SUCCESS);

        $this->assertSame('2020-12-22', $this->stored($over)->left_on?->toDateString());
        $this->assertNotNull($this->stored($over)->anonymized_at);
        $this->assertNull($this->stored($inside)->anonymized_at);
        $this->assertNotNull($this->stored($cancelled)->anonymized_at);
    }

    public function test_nobody_with_a_membership_that_has_not_ended_is_anonymized(): void
    {
        $kept = [];

        foreach (['active', 'pending'] as $status) {
            $kept[] = $dated = $this->memberWith(['status' => 'inactive', 'left_on' => '2010-01-01']);
            $this->periodOf($dated, '2026-01-01', '2026-12-22', $status);
            $kept[] = $undated = $this->memberWith(['status' => 'expelled']);
            $this->periodOf($undated, '2026-01-01', '2027-12-31', $status);
            $this->forgetLeavingDay($undated, '2010-01-01 10:00:00');
            $this->assertSame('2026-12-22', $this->stored($undated)->leftOn()?->format('Y-m-d'), 'Never a day to come');
        }

        $ended = $this->memberWith(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $this->periodOf($ended, '2026-01-01', '2026-12-21');

        $this->runCommand(Command::SUCCESS);

        foreach ($kept as $member) {
            $this->assertNull($this->stored($member)->anonymized_at);
        }

        $this->assertNotNull($this->stored($ended)->anonymized_at);
    }

    public function test_the_site_chooses_the_period(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2025-12-22']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->with(RetentionPeriodKey::FormerMembers, 1));

        $this->runCommand(Command::SUCCESS);

        $this->assertNotNull($this->stored($member)->anonymized_at);
    }

    public function test_nothing_is_anonymized_when_the_period_cannot_be_read(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '1990-01-01']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::failing());

        $this->runCommand(Command::FAILURE);

        $this->assertNull($this->stored($member)->anonymized_at);
    }

    /** memberships#145: on purpose, so it is no failure either */
    public function test_nothing_is_anonymized_while_the_period_is_off_and_the_run_ends_well(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '1990-01-01']);
        $undated = $this->memberWith(['status' => 'expelled']);
        $this->forgetLeavingDay($undated, '1990-01-01 10:00:00');
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));
        $log = Log::spy();

        $this->runCommand(Command::SUCCESS);

        $this->assertNull($this->stored($member)->anonymized_at);
        $this->assertNull($this->stored($undated)->anonymized_at);
        $log->shouldNotHaveReceived('error');
        $log->shouldNotHaveReceived('warning');
    }

    /** Switched off once the run had begun */
    public function test_a_record_is_kept_when_the_period_goes_off_before_its_turn(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '1990-01-01']);
        $this->app->instance(RetentionPolicyInterface::class, FakeRetentionPolicy::defaults()->disabled(RetentionPeriodKey::FormerMembers));

        $this->assertFalse($this->app->make(FormerMemberAnonymizer::class)->anonymizeIfOver($member->id, $this->app->make(FormerMemberRetention::class)));
        $this->assertNull($this->stored($member)->anonymized_at);
    }

    public function test_one_that_fails_does_not_stop_the_rest_and_the_log_names_nobody(): void
    {
        $this->memberWith(['status' => 'inactive', 'left_on' => '1990-01-01']);
        $this->memberWith(['status' => 'inactive', 'left_on' => '1990-01-01']);
        // Read once for the batch and twice for each: the first one fails
        $this->app->instance(RetentionPolicyInterface::class, new class implements RetentionPolicyInterface
        {
            private int $calls = 0;

            public function formerMembers(): RetentionPeriod
            {
                throw new RuntimeException('Read with period(), which can say that it is off');
            }

            public function period(RetentionPeriodKey $key): ?RetentionPeriod
            {
                return ++$this->calls === 2 ? throw new RuntimeException('lucia@example.test') : FakeRetentionPolicy::defaults()->period($key);
            }

            public function guestAnonymization(): ?RetentionPeriod
            {
                return null;
            }

            public function accountInactivity(): ?RetentionPeriod
            {
                return null;
            }

            public function inactivityNotice(): RetentionPeriod
            {
                return FakeRetentionPolicy::defaults()->inactivityNotice();
            }

            public function deletionGrace(): RetentionPeriod
            {
                return FakeRetentionPolicy::defaults()->deletionGrace();
            }
        });
        $log = Log::spy();

        $this->runCommand(Command::FAILURE);

        $this->assertSame(1, MemberModel::everyRecord()->whereNotNull('anonymized_at')->count());
        $log->shouldHaveReceived('error')->once()->withArgs(static fn (string $message, array $context): bool => array_keys($context) === ['member_id', 'exception']
            && ! str_contains($message.json_encode($context), 'lucia'));
    }

    public function test_its_payments_still_count_and_the_record_never_comes_back(): void
    {
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2010-01-01']);
        $this->periodOf($member, '2009-01-01', '2009-12-31', fee: ['paid_at' => '2026-02-01 10:00:00', 'payment_method' => 'cash']);
        $fee = MembershipFeeModel::query()->withBlocked()->sole();
        $before = $this->app->make(FeePaymentSource::class)->payment($fee->id);

        $this->runCommand(Command::SUCCESS);
        $this->runCommand(Command::SUCCESS);

        $this->assertNotNull($before);
        $this->assertEquals($before, $this->app->make(FeePaymentSource::class)->payment($fee->id));

        $this->stored($member)->update(['status' => MemberStatus::Active]);
        $this->assertTrue($this->stored($member)->isBlocked());
        $this->assertNull(MemberModel::query()->find($member->id));
    }

    private function runCommand(int $exitCode): void
    {
        $this->assertSame($exitCode, $this->app->make(Kernel::class)->call('memberships:anonymize-former-members'));
    }
}
