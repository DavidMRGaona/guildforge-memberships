<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\PersonalData;

use App\Application\Payments\DTOs\PaymentDTO;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Notification;
use Modules\Memberships\Application\DTOs\Import\MemberImportOptionsDTO;
use Modules\Memberships\Application\DTOs\Import\MemberImportRowDTO;
use Modules\Memberships\Application\Services\LinkableAccountFinderInterface;
use Modules\Memberships\Application\Services\MemberImportServiceInterface;
use Modules\Memberships\Application\Services\MemberNumberGeneratorInterface;
use Modules\Memberships\Application\Services\MemberSituationQueryInterface;
use Modules\Memberships\Console\Commands\ProcessExpiredMemberships;
use Modules\Memberships\Domain\Enums\MemberImportRowStatus;
use Modules\Memberships\Domain\Enums\MembershipStatus;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Repositories\MemberRepositoryInterface;
use Modules\Memberships\Domain\Repositories\MembershipFeeRepositoryInterface;
use Modules\Memberships\Domain\Repositories\MembershipRepositoryInterface;
use Modules\Memberships\Domain\ValueObjects\MemberId;
use Modules\Memberships\Domain\ValueObjects\MemberNumber;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Association\MembersRegisterCount;
use Modules\Memberships\Infrastructure\Knowledge\HasMemberRecordCapability;
use Modules\Memberships\Infrastructure\Payments\FeePaymentSource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Modules\ModuleTestCase;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/**
 * Whoever left is blocked (memberships#122, art. 32 LOPDGDD): every place that reads members, periods
 * or fees goes without them, unless it asks on purpose. The panel is in BlockedMembersPanelTest.
 */
final class BlockedMembersReadPointsTest extends ModuleTestCase
{
    use CreatesBlockedMembers;
    use InteractsWithModulePanel;

    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10T12:00:00+01:00'));
    }

    #[DataProvider('waysToLeave')]
    public function test_every_query_leaves_out_who_left(string $way): void
    {
        $user = UserModel::factory()->create();
        $member = $this->memberWith(['user_id' => $user->id]);
        $period = $this->periodOf($member);
        $members = $this->app->make(MemberRepositoryInterface::class);
        $memberships = $this->app->make(MembershipRepositoryInterface::class);
        $fees = $this->app->make(MembershipFeeRepositoryInterface::class);
        $seen = fn (): array => [
            'models' => [MemberModel::query()->count(), MembershipModel::query()->count(), MembershipFeeModel::query()->count()],
            'by id' => $members->find(new MemberId($member->id)) !== null,
            'by number' => $members->findByMemberNumber(new MemberNumber($member->member_number)) !== null,
            'by email' => $members->findByEmail('lucia@example.test') !== null || $members->existsByEmail('lucia@example.test'),
            'by account' => $members->findByUserId($user->id) !== null,
            'search' => count($members->searchMembers('Prado')),
            'lists' => count($members->all()) + count($members->getByStatus(MemberStatus::Inactive)) + count($members->getActiveMembers()),
            'counts' => [$members->count(), $members->countWithActiveMembership()],
            'periods' => [count($memberships->all()), count($memberships->findByMemberId(new MemberId($member->id))), count($memberships->getExpiringMemberships(30))],
            'fees' => [count($fees->all()), count($fees->getOverdueFees()), count($fees->getUnpaidFees()), $fees->countUnpaid()],
            'situation' => $this->app->make(MemberSituationQueryInterface::class)->forUser($user->id) !== null,
            'capability' => $this->app->make(HasMemberRecordCapability::class)->passes($user),
            'member count' => $this->app->make(MembersRegisterCount::class)->currentCount(),
        ];

        $this->assertSame([
            'models' => [1, 1, 1],
            'by id' => true,
            'by number' => true,
            'by email' => true,
            'by account' => true,
            'search' => 1,
            'lists' => 2,
            'counts' => [1, 1],
            'periods' => [1, 1, 1],
            'fees' => [1, 1, 1, 1],
            'situation' => true,
            'capability' => true,
            'member count' => 1,
        ], $seen());

        $this->leave($member, $way);

        $this->assertSame([
            'models' => [0, 0, 0],
            'by id' => false,
            'by number' => false,
            'by email' => false,
            'by account' => false,
            'search' => 0,
            'lists' => 0,
            'counts' => [0, 0],
            'periods' => [0, 0, 0],
            'fees' => [0, 0, 0, 0],
            'situation' => false,
            'capability' => false,
            'member count' => 0,
        ], $seen());
        $this->assertNotNull(MembershipModel::query()->withBlocked()->find($period->id));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function waysToLeave(): array
    {
        return ['inactive' => ['inactive'], 'expelled' => ['expelled'], 'deleted' => ['deleted'], 'anonymized' => ['anonymized']];
    }

    public function test_a_suspended_member_still_belongs(): void
    {
        $member = $this->memberWith(['status' => 'suspended']);

        $this->assertFalse($member->isBlocked());
        $this->assertSame(1, MemberModel::query()->count());
    }

    public function test_the_day_they_left_goes_with_the_status(): void
    {
        $member = $this->memberWith();
        $this->assertNull($member->left_on);

        $member->update(['status' => 'inactive']);
        $this->assertSame('2026-12-10', $this->dayLeft($member));

        $this->travelTo(CarbonImmutable::parse('2026-12-20T12:00:00+01:00'));
        $member->update(['status' => 'expelled']);
        $this->assertSame('2026-12-10', $this->dayLeft($member), 'They had left already');

        $member->update(['status' => 'active']);
        $this->assertNull($this->dayLeft($member));

        $member->delete();
        $this->assertSame('2026-12-20', $this->dayLeft($member));

        $member->restore();
        $this->assertNull($this->dayLeft($member));
    }

    public function test_writing_on_one_that_left_before_the_day_was_kept_does_not_start_its_period_again(): void
    {
        $member = $this->memberWith(['status' => 'inactive']);
        $this->forgetLeavingDay($member, '2022-03-04 10:00:00');

        $this->stored($member)->update(['notes' => 'x']);

        $this->assertSame('2022-03-04', $this->dayLeft($member));
    }

    public function test_coming_back_brings_the_whole_history(): void
    {
        $user = UserModel::factory()->create();
        $member = $this->memberWith(['user_id' => $user->id]);
        $this->periodOf($member);
        $member->update(['status' => 'inactive']);

        $this->stored($member)->update(['status' => MemberStatus::Active]);

        $this->assertSame([1, 1, 1], [MemberModel::query()->count(), MembershipModel::query()->count(), MembershipFeeModel::query()->count()]);
        $this->assertNotNull($this->app->make(MemberSituationQueryInterface::class)->forUser($user->id));
    }

    public function test_saving_through_the_repositories_never_inserts_a_blocked_one_again(): void
    {
        $member = $this->memberWith();
        $period = $this->periodOf($member);
        $members = $this->app->make(MemberRepositoryInterface::class);
        $entity = $members->findOrFail(new MemberId($member->id));
        $memberships = $this->app->make(MembershipRepositoryInterface::class);
        $membership = $memberships->findByMemberId(new MemberId($member->id))[0];
        $entity->changeStatus(MemberStatus::Inactive);

        $members->save($entity);
        $members->save($entity);
        $memberships->save($membership);

        $this->assertSame(1, MemberModel::everyRecord()->count());
        $this->assertSame(1, MembershipModel::query()->withBlocked()->whereKey($period->id)->count());
    }

    public function test_the_nightly_run_ends_their_periods_and_writes_to_nobody(): void
    {
        $member = $this->memberWith();
        $ended = $this->periodOf($member, '2025-01-01', '2025-12-31');
        $this->periodOf($member);
        $member->update(['status' => 'inactive']);
        $this->forgetLeavingDay($member, '2026-03-04 10:00:00');
        Notification::fake();
        $this->app->make(Kernel::class)->registerCommand($this->app->make(ProcessExpiredMemberships::class));

        $this->assertSame(0, $this->app->make(Kernel::class)->call('memberships:process-expired'));

        Notification::assertNothingSent();
        $this->assertStringStartsWith('2026-03-04', (string) $this->stored($member)->getRawOriginal('updated_at'), 'Nor writes on the record, whose period may count from its last change');
        $this->assertSame(MembershipStatus::Expired, MembershipModel::query()->withBlocked()->findOrFail($ended->id)->status);
        $this->assertStringNotContainsString('OVERDUE_NOTIFIED:2026-12', (string) MembershipFeeModel::query()->withBlocked()->where('membership_id', $ended->id)->value('notes'));
    }

    public function test_numbers_addresses_and_accounts_of_who_left_are_still_taken(): void
    {
        $user = UserModel::factory()->create(['email' => 'cuenta@example.test', 'email_verified_at' => now()]);
        $member = $this->memberWith(['user_id' => $user->id]);
        $next = $this->app->make(MemberNumberGeneratorInterface::class)->generate()->value;
        $member->update(['status' => 'inactive']);

        $this->assertSame($next, $this->app->make(MemberNumberGeneratorInterface::class)->generate()->value);
        $this->stored($member)->forceFill(['anonymized_at' => now()])->saveQuietly();
        $this->assertSame($next, $this->app->make(MemberNumberGeneratorInterface::class)->generate()->value, 'Nor once anonymized');
        $this->assertSame([], $this->app->make(LinkableAccountFinderInterface::class)->findByEmails(['cuenta@example.test']));

        $preview = $this->app->make(MemberImportServiceInterface::class)->preview(
            [new MemberImportRowDTO(2, ['Nombre' => 'Lucía', 'Apellidos' => 'Prado', 'Email' => 'LUCIA@example.test'])],
            new MemberImportOptionsDTO(linkByEmail: false),
        );
        $this->assertSame(MemberImportRowStatus::Duplicate, $preview->rows[0]->status);
    }

    public function test_their_payments_count_and_only_who_may_see_them_reads_the_name(): void
    {
        $this->registerOnAdminPanel([MemberResource::class]);
        $member = $this->memberWith();
        $this->periodOf($member, fee: ['paid_at' => '2026-02-01 10:00:00', 'payment_method' => 'cash']);
        $feeId = MembershipFeeModel::query()->sole()->id;
        $member->update(['status' => 'inactive']);
        $source = $this->app->make(FeePaymentSource::class);
        $sees = $this->viewerWith(['memberships:members.view_any', 'memberships:members.update']);
        $seesBlocked = $this->viewerWith(['memberships:members.view_any', 'memberships:members.update', 'memberships:members.view_blocked']);

        $this->assertInstanceOf(PaymentDTO::class, $source->payment($feeId));
        $this->assertCount(1, $source->history('2026-01-01', null, 10)->payments);
        $this->assertSame(['Cuota de socio', null], [$source->describe([$feeId], $sees)[$feeId]->title, $source->describe([$feeId], $sees)[$feeId]->url]);
        $this->assertSame('Lucía Prado', $source->describe([$feeId], $seesBlocked)[$feeId]->title);
        $this->assertStringContainsString($member->id, (string) $source->describe([$feeId], $seesBlocked)[$feeId]->url);
    }

    private function dayLeft(MemberModel $member): ?string
    {
        return $this->stored($member)->left_on?->toDateString();
    }

    private function leave(MemberModel $member, string $way): void
    {
        match ($way) {
            'deleted' => $member->delete(),
            'anonymized' => $member->forceFill(['anonymized_at' => now()])->saveQuietly(),
            default => $member->update(['status' => $way]),
        };
    }
}
