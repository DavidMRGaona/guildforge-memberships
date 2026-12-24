<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Database;

use App\Application\Authorization\Services\AssociationMembershipServiceInterface;
use App\Application\Services\TimezoneServiceInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Modules\Memberships\Database\Seeders\DevelopmentSeeder;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Domain\Events\FeePaymentOverdue;
use Modules\Memberships\Domain\Events\MembershipExpired;
use Modules\Memberships\Domain\Events\MembershipExpiring;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\FeeStructureModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;
use Tests\Support\Time\UsesUtcStorage;

final class DevelopmentSeederTest extends ModuleTestCase
{
    use UsesUtcStorage;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private function runSeeder(): void
    {
        require_once dirname(__DIR__, 3).'/database/seeders/DevelopmentSeeder.php';

        (new DevelopmentSeeder)->setContainer($this->app)->run();
    }

    public function test_it_writes_nothing_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->assertTrue($this->app->environment('production'));

        $this->runSeeder();

        $this->assertSame([0, 0, 0, 0, 0], $this->counts());
    }

    public function test_it_writes_nothing_in_the_testing_environment_so_suites_start_empty(): void
    {
        $this->runSeeder();

        $this->assertSame([0, 0, 0, 0, 0], $this->counts());
    }

    public function test_it_is_idempotent(): void
    {
        $this->app['env'] = 'local';

        $this->runSeeder();
        $counts = $this->counts();

        $this->runSeeder();

        $this->assertSame($counts, $this->counts());
        $this->assertGreaterThan(0, $counts[1]);
    }

    /**
     * The core's seeders silence every model event while they run, the ones that number a member and
     * give the role included (memberships#125).
     */
    public function test_run_by_the_core_with_the_events_silenced_it_seeds_the_same_numbers_and_roles(): void
    {
        $this->app['env'] = 'local';
        config()->set('modules.settings.memberships.enable_role_assignment', true);

        Model::withoutEvents(fn () => $this->runSeeder());

        $this->assertCount(4, array_filter(MemberModel::pluck('member_number')->unique()->all()));

        $role = app(AssociationMembershipServiceInterface::class)->roleName();
        $holders = UserModel::whereHas('roles', fn (Builder $query): Builder => $query->where('name', $role))->pluck('email')->all();
        $this->assertEqualsCanonicalizing(
            ['john.doe@example.local', 'jane.doe@example.local', 'richard.roe@example.local', 'mary.major@example.local'],
            $holders,
        );
    }

    /**
     * Calendar-year memberships end on 31 December, so December is checked apart.
     *
     * @return array<string, array{string}>
     */
    public static function seedingDays(): array
    {
        return [
            'mid-year' => ['2026-06-15'],
            'december' => ['2026-12-15'],
            'early january' => ['2027-01-05'],
        ];
    }

    #[DataProvider('seedingDays')]
    public function test_it_seeds_every_scenario_without_expiry_overdue_or_mail_events(string $today): void
    {
        $this->travelTo(Carbon::parse($today.' 12:00:00', config('app.timezone')));
        $this->app['env'] = 'local';
        Mail::fake();
        Notification::fake();
        Event::fake([MembershipExpiring::class, MembershipExpired::class, FeePaymentOverdue::class]);

        $this->runSeeder();

        $this->assertSame(1, MembershipModel::where('status', MembershipStatus::Expired->value)->count());
        $jane = MemberModel::where('email', 'jane.doe@example.local')->sole();
        $this->assertSame(1, MembershipModel::where('member_id', $jane->id)
            ->where('status', MembershipStatus::Active->value)
            ->whereBetween('end_date', [now()->toDateString(), now()->addDays(30)->toDateString()])->count());
        $this->assertSame(1, MembershipFeeModel::whereNull('paid_at')->where('due_date', '<', now()->toDateString())->count());
        $this->assertGreaterThanOrEqual(1, MembershipFeeModel::whereNotNull('paid_at')->count());
        $this->assertSame(1, MemberModel::where('member_type', MemberType::Honorary->value)->count());
        $this->assertSame(0, FeeStructureModel::where('member_type', MemberType::Honorary->value)->count());
        $this->assertSame(4, MemberModel::whereIn('user_id', UserModel::where('email', 'like', '%@example.local')->pluck('id'))->count());

        Event::assertNotDispatched(MembershipExpiring::class);
        Event::assertNotDispatched(MembershipExpired::class);
        Event::assertNotDispatched(FeePaymentOverdue::class);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
    }

    /**
     * The site's days start before the UTC ones, so the first minutes of a year or a day are still
     * the previous one in UTC (memberships#156).
     */
    public function test_in_the_first_hour_of_the_year_it_seeds_the_year_that_starts(): void
    {
        $this->useUtcStorage();
        $this->travelTo(Carbon::parse('2026-12-31 23:10:00', 'UTC'));
        $this->app['env'] = 'local';
        config()->set('modules.settings.memberships.enable_role_assignment', true);

        $this->runSeeder();

        $this->assertSame(['2027-01-01'], FeeStructureModel::all()->map(fn (FeeStructureModel $structure): string => $structure->valid_from->toDateString())->unique()->values()->all());
        $this->assertSame(
            [['2026-01-01', '2026-12-31', 'expired'], ['2027-01-01', '2027-12-31', 'active']],
            $this->membershipsOf('john.doe@example.local'),
        );
        $this->assertSame([['2027-01-01', '2027-12-31', 'active']], $this->membershipsOf('richard.roe@example.local'));
        $this->assertSame([['2027-01-01', '2027-12-31', 'active']], $this->membershipsOf('mary.major@example.local'));

        $role = app(AssociationMembershipServiceInterface::class)->roleName();
        $this->assertSame(4, UserModel::whereHas('roles', fn (Builder $query): Builder => $query->where('name', $role))->count());
    }

    public function test_after_midnight_it_counts_from_the_day_of_the_site(): void
    {
        $this->useUtcStorage();
        $this->travelTo(Carbon::parse('2026-07-14 22:30:00', 'UTC'));
        $this->app['env'] = 'local';

        $this->runSeeder();

        $this->assertSame([['2025-07-31', '2026-07-30', 'active']], $this->membershipsOf('jane.doe@example.local'));
        $this->assertSame('2026-06-20', MembershipFeeModel::whereNull('paid_at')->sole()->due_date->toDateString());
        $joined = MemberModel::where('email', 'john.doe@example.local')->sole()->joined_at;
        $this->assertSame('2024-07-15 00:00', app(TimezoneServiceInterface::class)->format($joined, 'Y-m-d H:i'));
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function membershipsOf(string $email): array
    {
        return array_values(MembershipModel::where('member_id', MemberModel::where('email', $email)->sole()->id)
            ->orderBy('start_date')
            ->get()
            ->map(fn (MembershipModel $membership): array => [
                $membership->start_date->toDateString(),
                $membership->end_date->toDateString(),
                $membership->status->value,
            ])
            ->all());
    }

    /**
     * @return array{int, int, int, int, int}
     */
    private function counts(): array
    {
        return [
            FeeStructureModel::count(),
            MemberModel::count(),
            MembershipModel::count(),
            MembershipFeeModel::count(),
            UserModel::where('email', 'like', '%@example.local')->count(),
        ];
    }
}
