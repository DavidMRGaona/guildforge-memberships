<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Members with their periods and fees, for the payment source tests.
 * Load it with require_once: only src/ is autoloaded.
 */
trait CreatesMemberFees
{
    private function createMember(string $firstName = 'Ana', string $lastName = 'Pérez'): MemberModel
    {
        return MemberModel::create([
            'id' => (string) Str::uuid(),
            'member_number' => 'S-'.Str::random(6),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => Str::lower(Str::random(8)).'@example.com',
            'phone' => '600123123',
            'address' => 'Calle Mayor 1',
            'member_type' => 'regular',
            'status' => 'active',
            'joined_at' => '2025-01-01',
        ]);
    }

    private function createPeriod(
        MemberModel $member,
        string $start = '2027-01-01',
        string $end = '2027-12-31',
        string $periodType = 'calendar_year',
    ): MembershipModel {
        return MembershipModel::create([
            'id' => (string) Str::uuid(),
            'member_id' => $member->id,
            'period_type' => $periodType,
            'start_date' => $start,
            'end_date' => $end,
            'status' => 'active',
        ]);
    }

    /**
     * A fee paid in euros unless said otherwise; `paidAt` is an instant of the storage zone.
     */
    private function createFee(
        MembershipModel $period,
        string $amount = '30.00',
        string $currency = 'EUR',
        ?string $paidAt = '2027-01-15 10:00:00',
        ?string $method = 'cash',
    ): MembershipFeeModel {
        return MembershipFeeModel::create([
            'membership_id' => $period->id,
            'amount' => $amount,
            'currency' => $currency,
            'due_date' => '2027-01-31',
            'paid_at' => $paidAt,
            'payment_method' => $paidAt === null ? null : $method,
        ]);
    }

    /** Writes a column behind the model's back: what an older version or a script may have stored */
    private function storeRaw(MembershipFeeModel $fee, string $column, ?string $value): void
    {
        DB::table('memberships_fees')->where('id', $fee->id)->update([$column => $value]);
    }
}
