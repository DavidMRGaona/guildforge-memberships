<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Association;

use App\Application\Authorization\Contracts\AssociationMemberCountProviderInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Domain\Enums\MemberStatus;
use Modules\Memberships\Domain\Enums\MemberType;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Services\CalendarDate;
use Modules\Memberships\Infrastructure\Services\MembershipSettingsReader;

/**
 * How many members the register holds today, for the core's member count (core#1017,
 * memberships#118): records not deleted and active, of a permanent type or with an active
 * membership whose first and last days hold today (calendar days of the display zone), whether
 * they have an account or not. Counted in one query, each record once however many memberships
 * it has. Only the figure: never who they are.
 *
 * The association member role follows the same rule (MembershipModel::scopeInForceOn(),
 * memberships#120): an active membership past its last day or not begun counts for neither.
 */
final readonly class MembersRegisterCount implements AssociationMemberCountProviderInterface
{
    public function __construct(
        private MembershipSettingsReader $settings,
    ) {}

    public function currentCount(): int
    {
        $today = CalendarDate::today();
        $permanentTypes = array_map(static fn (MemberType $type): string => $type->value, $this->settings->permanentMemberTypes());

        return MemberModel::query()
            ->where('status', MemberStatus::Active->value)
            ->where(static function (Builder $query) use ($today, $permanentTypes): void {
                $query->whereHas('memberships', static fn (Builder $membership): Builder => $membership->inForceOn($today));

                if ($permanentTypes !== []) {
                    $query->orWhereIn('member_type', $permanentTypes);
                }
            })
            ->count();
    }
}
