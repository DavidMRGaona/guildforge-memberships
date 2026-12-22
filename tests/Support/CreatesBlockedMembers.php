<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Support;

use App\Infrastructure\Persistence\Eloquent\Models\PermissionModel;
use App\Infrastructure\Persistence\Eloquent\Models\RoleModel;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\DB;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Members who stay and who left, each with a membership and an unpaid fee.
 * Load it with require_once: only src/ is autoloaded.
 */
trait CreatesBlockedMembers
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function memberWith(array $attributes = []): MemberModel
    {
        return MemberModel::create([
            'first_name' => 'Lucía',
            'last_name' => 'Prado',
            'email' => 'lucia@example.test',
            'phone' => '600123123',
            'birth_date' => '1990-05-04',
            'address' => 'Calle Mayor 1',
            'notes' => 'Prefiere el teléfono',
            'member_type' => 'regular',
            'status' => 'active',
            'joined_at' => '2020-01-10 10:00:00',
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $fee
     */
    private function periodOf(MemberModel $member, string $start = '2026-01-01', string $end = '2026-12-31', string $status = 'active', array $fee = []): MembershipModel
    {
        $period = MembershipModel::create([
            'member_id' => $member->id,
            'period_type' => 'calendar_year',
            'start_date' => $start,
            'end_date' => $end,
            'status' => $status,
            'notes' => 'Lucía paga en mano [EXPIRING_NOTIFIED:2026-12-31]',
        ]);
        MembershipFeeModel::create([
            'membership_id' => $period->id,
            'amount' => '30.00',
            'currency' => 'EUR',
            'due_date' => '2026-01-31',
            'notes' => 'Se lo recordó Lucía [OVERDUE_NOTIFIED:2026-03]',
            ...$fee,
        ]);

        return $period;
    }

    /** As it was stored before the day somebody leaves was kept */
    private function forgetLeavingDay(MemberModel $member, string $writtenAt): void
    {
        DB::table('memberships_members')->where('id', $member->id)->update(['left_on' => null, 'updated_at' => $writtenAt]);
    }

    private function stored(MemberModel $member): MemberModel
    {
        return MemberModel::everyRecord()->findOrFail($member->id);
    }

    /**
     * @param  list<string>  $permissions
     */
    private function viewerWith(array $permissions): UserModel
    {
        $role = RoleModel::create(['name' => 'tester_'.uniqid(), 'display_name' => 'Permissions tester']);

        foreach ($permissions as $key) {
            $role->permissions()->attach(PermissionModel::firstOrCreate(
                ['key' => $key],
                ['label' => $key, 'resource' => 'members', 'action' => 'manage', 'module' => 'memberships'],
            )->id);
        }

        $user = UserModel::factory()->editor()->create();
        $user->roles()->attach($role->id);

        return $user;
    }
}
