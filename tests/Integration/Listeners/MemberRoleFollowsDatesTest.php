<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Listeners;

use App\Application\Authorization\Services\AssociationMemberCountInterface;
use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event as ScheduledTask;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Str;
use Mockery;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use RuntimeException;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The association member role follows the same dates as the member count (memberships#120): an
 * active membership gives it from its first day to its last one, both included, in the display zone.
 */
final class MemberRoleFollowsDatesTest extends ModuleTestCase
{
    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private UserModel $user;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.display_timezone' => 'Europe/Madrid']);
        config()->set('modules.settings.memberships.enable_role_assignment', true);
        config()->set('modules.settings.memberships.permanent_member_types', ['honorary']);
        $this->user = UserModel::factory()->create();
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));
    }

    public function test_a_membership_activated_ahead_gives_the_role_on_its_first_day(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2027-03-08', '2028-03-07');

        $this->assertFalse($this->holdsRole());
        $this->assertSame(0, $this->membersCounted());

        $this->on('2027-03-07 23:59');
        $this->processDay();
        $this->assertFalse($this->holdsRole());

        $this->on('2027-03-08 00:00');
        $this->processDay();
        $this->assertTrue($this->holdsRole());
        $this->assertSame(1, $this->membersCounted());
    }

    public function test_the_last_day_still_counts_and_the_next_one_takes_the_role_away(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2026-03-08', '2027-03-07');
        $this->assertTrue($this->holdsRole());

        $this->on('2027-03-07 23:59');
        $this->processDay();
        $this->assertTrue($this->holdsRole());

        $this->on('2027-03-08 00:00');
        $this->processDay();
        $this->assertFalse($this->holdsRole());
    }

    public function test_an_active_membership_past_its_last_day_no_longer_gives_the_role(): void
    {
        $this->on('2027-03-10 12:00');

        // Before the command marks it as expired
        $this->membership('2026-03-08', '2027-03-07');

        $this->assertFalse($this->holdsRole());
        $this->assertSame(0, $this->membersCounted());
    }

    public function test_a_day_the_scheduler_missed_is_made_up(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2027-03-08', '2028-03-07');

        $this->on('2027-03-11 00:00');
        $this->processDay();

        $this->assertTrue($this->holdsRole());
    }

    public function test_a_permanent_member_needs_no_membership_in_force(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2027-03-08', '2028-03-07', type: 'honorary');

        $this->assertTrue($this->holdsRole());
    }

    public function test_the_nightly_pass_leaves_alone_a_role_given_by_hand(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2026-01-01', '2026-12-31', status: 'expired');
        $this->authorization()->assignRole($this->user, 'socio');

        $this->processDay();

        $this->assertTrue($this->holdsRole());
    }

    public function test_the_nightly_pass_takes_no_role_away(): void
    {
        $this->on('2027-03-08 12:00');
        $this->membership('2027-03-08', '2028-03-07');
        MemberModel::query()->sole()->update(['status' => 'suspended']);
        // Given by hand to somebody suspended, after the record changed
        $this->authorization()->assignRole($this->user, 'socio');

        $this->on('2027-03-09 00:00');
        $this->processDay();

        $this->assertTrue($this->holdsRole());
    }

    public function test_a_renewal_that_begins_the_day_after_leaves_no_gap(): void
    {
        $this->on('2027-03-01 12:00');
        $this->membership('2026-03-08', '2027-03-07');
        $this->period(MemberModel::query()->sole(), '2027-03-08', '2028-03-07');
        $changes = DB::table('role_audit_log')->count();

        $this->on('2027-03-08 00:00');
        $this->processDay();

        $this->assertTrue($this->holdsRole());
        $this->assertSame($changes, DB::table('role_audit_log')->count());
    }

    public function test_an_account_that_fails_does_not_stop_the_night(): void
    {
        Exceptions::fake();
        $this->on('2027-03-01 12:00');
        $this->membership('2027-03-08', '2028-03-07');
        $overdue = MembershipFeeModel::create([
            'membership_id' => MembershipModel::query()->sole()->id, 'amount' => '30.00', 'currency' => 'EUR', 'due_date' => '2027-03-05',
        ]);
        $authorization = Mockery::mock(AuthorizationServiceInterface::class);
        $authorization->shouldReceive('assignRole')->andThrow(new RuntimeException('No room left'));
        $this->app->instance(AuthorizationServiceInterface::class, $authorization);
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));

        $this->on('2027-03-08 00:00');
        $this->assertSame(1, $this->app->make(Kernel::class)->call('memberships:process-expired'));

        Exceptions::assertReported(RuntimeException::class);
        $this->assertStringContainsString('OVERDUE_NOTIFIED', (string) $overdue->refresh()->notes);
    }

    public function test_the_command_runs_as_the_day_begins_where_the_site_is(): void
    {
        $task = collect($this->app->make(Schedule::class)->events())
            ->sole(static fn (ScheduledTask $task): bool => str_contains((string) $task->command, 'memberships:process-expired'));

        $this->assertSame('0 0 * * *', $task->expression);
        $this->assertSame('Europe/Madrid', $task->timezone instanceof \DateTimeZone ? $task->timezone->getName() : $task->timezone);
    }

    private function on(string $displayTime): void
    {
        $this->travelTo(CarbonImmutable::parse($displayTime, 'Europe/Madrid'));
    }

    private function processDay(): void
    {
        $this->assertSame(0, $this->app->make(Kernel::class)->call('memberships:process-expired'));
    }

    private function holdsRole(): bool
    {
        return $this->user->roles()->where('name', 'socio')->exists();
    }

    /** What the core is told, by the same rule */
    private function membersCounted(): int
    {
        return (int) $this->app->make(AssociationMemberCountInterface::class)->current()->count;
    }

    private function membership(string $start, string $end, string $type = 'regular', string $status = 'active'): void
    {
        $member = MemberModel::create([
            'id' => (string) Str::uuid(),
            'member_number' => '2027-0001',
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'email' => 'ana@example.test',
            'member_type' => $type,
            'status' => 'active',
            'user_id' => $this->user->id,
            'joined_at' => '2026-01-01',
        ]);
        $this->period($member, $start, $end, $status);
    }

    private function period(MemberModel $member, string $start, string $end, string $status = 'active'): void
    {
        MembershipModel::create([
            'id' => (string) Str::uuid(),
            'member_id' => $member->id,
            'period_type' => 'rolling',
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
        ]);
    }

    private function authorization(): AuthorizationServiceInterface
    {
        return $this->app->make(AuthorizationServiceInterface::class);
    }
}
