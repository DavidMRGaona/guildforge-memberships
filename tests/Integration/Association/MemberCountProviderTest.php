<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Association;

use App\Application\Authorization\Contracts\AssociationMemberCountProviderInterface;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Memberships\Infrastructure\Association\MembersRegisterCount;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Tests\Support\Authorization\AssociationMemberCountProviderTestCase;

/**
 * How many members the register holds today, for the core's member count (memberships#118): records
 * not deleted and active, of a permanent type or with an active membership whose dates hold today,
 * with or without an account.
 */
final class MemberCountProviderTest extends AssociationMemberCountProviderTestCase
{
    protected ?string $moduleName = 'memberships';

    protected function setUp(): void
    {
        parent::setUp();

        // 15 June 2026 at noon in the display zone; honorary is the permanent type by default
        $this->travelTo(CarbonImmutable::parse('2026-06-15 12:00:00', 'Europe/Madrid'));
        config()->set('modules.settings.memberships.permanent_member_types', ['honorary']);
    }

    protected function associationMemberCountProvider(): AssociationMemberCountProviderInterface
    {
        return $this->app->make(MembersRegisterCount::class);
    }

    protected function createCurrentMember(bool $withAccount): void
    {
        $this->membership($this->member(withAccount: $withAccount), 'active', '2026-01-01', '2026-12-31');
    }

    protected function createFormerMember(): void
    {
        $this->membership($this->member(), 'expired', '2025-01-01', '2025-12-31');
    }

    public function test_an_empty_register_counts_nobody(): void
    {
        $this->assertSame(0, $this->members());
    }

    public function test_a_member_without_an_account_counts(): void
    {
        $this->createCurrentMember(withAccount: false);

        $this->assertSame(1, $this->members());
    }

    public function test_a_permanent_member_without_a_membership_counts(): void
    {
        $this->member(type: 'honorary');

        $this->assertSame(1, $this->members());
    }

    public function test_with_no_permanent_types_every_member_needs_a_membership(): void
    {
        config()->set('modules.settings.memberships.permanent_member_types', []);
        $this->member(type: 'honorary');
        $this->membership($this->member(type: 'honorary'), 'active', '2026-01-01', '2026-12-31');

        $this->assertSame(1, $this->members());
        // No condition on the type at all, never an empty IN list
        $this->assertStringNotContainsString('member_type', $this->countQuery());
    }

    public function test_permanent_types_are_a_condition_on_the_type(): void
    {
        $this->assertStringContainsString('member_type', $this->countQuery());
    }

    public function test_today_is_the_display_day_not_the_utc_one(): void
    {
        // 00:30 on 15 June in Madrid is still 14 June in UTC
        $this->travelTo(CarbonImmutable::parse('2026-06-15 00:30:00', 'Europe/Madrid'));
        $this->membership($this->member(), 'active', '2026-06-15', '2027-06-14');
        $this->membership($this->member(), 'active', '2025-06-15', '2026-06-14');

        $this->assertSame(1, $this->members());
    }

    public function test_a_membership_starting_today_or_ending_today_counts(): void
    {
        $this->membership($this->member(), 'active', '2026-06-15', '2027-06-14');
        $this->membership($this->member(), 'active', '2025-06-16', '2026-06-15');

        $this->assertSame(2, $this->members());
    }

    public function test_an_active_membership_starting_tomorrow_or_ended_yesterday_does_not_count(): void
    {
        $this->membership($this->member(), 'active', '2026-06-16', '2027-06-15');
        // Still active: the daily command has not expired it yet
        $this->membership($this->member(), 'active', '2025-06-15', '2026-06-14');

        $this->assertSame(0, $this->members());
    }

    public function test_a_membership_that_is_not_active_does_not_count(): void
    {
        $this->membership($this->member(), 'pending', '2026-01-01', '2026-12-31');
        $this->membership($this->member(), 'cancelled', '2026-01-01', '2026-12-31');
        $this->membership($this->member(), 'expired', '2026-01-01', '2026-12-31');

        $this->assertSame(0, $this->members());
    }

    public function test_a_deleted_record_does_not_count(): void
    {
        $member = $this->member();
        $this->membership($member, 'active', '2026-01-01', '2026-12-31');
        $this->member(type: 'honorary')->delete();
        $member->delete();

        $this->assertSame(0, $this->members());
    }

    public function test_a_record_that_is_not_active_does_not_count(): void
    {
        $this->membership($this->member(status: 'suspended'), 'active', '2026-01-01', '2026-12-31');
        $this->membership($this->member(status: 'inactive'), 'active', '2026-01-01', '2026-12-31');
        $this->member(type: 'honorary', status: 'expelled');

        $this->assertSame(0, $this->members());
    }

    public function test_a_member_with_two_active_memberships_counts_once(): void
    {
        $member = $this->member();
        $this->membership($member, 'active', '2026-01-01', '2026-12-31');
        $this->membership($member, 'active', '2026-06-01', '2027-05-31');

        $this->assertSame(1, $this->members());
    }

    public function test_a_permanent_member_with_a_membership_counts_once(): void
    {
        $this->membership($this->member(type: 'honorary'), 'active', '2026-01-01', '2026-12-31');

        $this->assertSame(1, $this->members());
    }

    /** The SQL of the one query that counts the members, in lower case */
    private function countQuery(): string
    {
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->members();

        $this->assertCount(1, $queries);

        return $queries[0];
    }

    private function members(): int
    {
        return $this->associationMemberCountProvider()->currentCount();
    }

    private function member(bool $withAccount = true, string $type = 'regular', string $status = 'active'): MemberModel
    {
        return MemberModel::query()->create([
            'id' => (string) Str::uuid(),
            'first_name' => 'Ana',
            'last_name' => 'Pérez',
            'member_type' => $type,
            'status' => $status,
            'user_id' => $withAccount ? UserModel::factory()->create()->id : null,
            'joined_at' => CarbonImmutable::parse('2024-03-05 10:00:00', 'UTC'),
        ]);
    }

    private function membership(MemberModel $member, string $status, string $start, string $end): MembershipModel
    {
        return MembershipModel::query()->create([
            'id' => (string) Str::uuid(),
            'member_id' => $member->id,
            'period_type' => 'calendar_year',
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
        ]);
    }
}
