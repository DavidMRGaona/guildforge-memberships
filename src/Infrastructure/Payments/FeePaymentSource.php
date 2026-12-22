<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Payments;

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Payments\Contracts\PaymentSourceInterface;
use App\Application\Payments\DTOs\PaymentDescriptionDTO;
use App\Application\Payments\DTOs\PaymentDTO;
use App\Application\Payments\DTOs\PaymentHistoryPageDTO;
use App\Application\Services\TimezoneServiceInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Policies\MemberPolicy;
use Ramsey\Uuid\Uuid;

/**
 * The paid fees of the members, offered to other modules through the core's payment sources
 * (core#1024). What counts as a payment is decided in FeePayments; who announces it, in
 * AnnouncesFeePayments.
 *
 * The fees of a member who left, or was deleted or anonymized, are still payments: the association
 * received the money. Their name is only for whoever may see blocked records. Never reads the
 * signed-in user: describe() decides for the viewer given.
 */
final readonly class FeePaymentSource implements PaymentSourceInterface
{
    /** Stored by consumers with every payment: never changes. */
    public const string TYPE = 'memberships.fee';

    private const string SEE_MEMBERS = 'memberships:members.view_any';

    /** What the member's record page asks for: the panel, and to edit members */
    private const array OPEN_RECORD = ['admin.access', 'memberships:members.update'];

    public function __construct(
        private TimezoneServiceInterface $timezone,
        private AuthorizationServiceInterface $authorization,
    ) {}

    public function type(): string
    {
        return self::TYPE;
    }

    public function label(): string
    {
        return __('memberships::memberships.payment_source.label');
    }

    public function payment(string $paymentId): ?PaymentDTO
    {
        // PostgreSQL refuses to compare a uuid column with anything else
        $fee = Uuid::isValid($paymentId) ? MembershipFeeModel::query()->withBlocked()->with('membership')->find($paymentId) : null;

        return $fee instanceof MembershipFeeModel ? FeePayments::of($fee, $fee->membership) : null;
    }

    /**
     * Ordered by id and not by day, so a payment whose day changes during a walk is neither skipped
     * nor repeated.
     */
    public function history(string $since, ?string $cursor, int $limit): PaymentHistoryPageDTO
    {
        $after = $cursor === null ? null : FeePaymentCursor::read($cursor);
        $limit = max(1, min($limit, PaymentHistoryPageDTO::MAX_LIMIT));

        $fees = FeePayments::query()
            ->with('membership')
            ->where('paid_at', '>=', $this->timezone->displayDayRange($since)[0])
            ->when($after !== null, static fn (Builder $query): Builder => $query->where('id', '>', $after))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        $page = $fees->take($limit);
        $payments = [];

        foreach ($page as $fee) {
            $payment = FeePayments::of($fee, $fee->membership);

            if ($payment instanceof PaymentDTO) {
                $payments[] = $payment;
            }
        }

        $last = $page->last();

        return new PaymentHistoryPageDTO(
            $payments,
            $last instanceof MembershipFeeModel && $fees->count() > $limit ? FeePaymentCursor::after($last->id) : null,
        );
    }

    /**
     * The member's name to whoever may see the members, with a link to their record when it opens for
     * them; «Cuota de socio» to anybody else, and for a blocked record unless they may see those. A fee that is no longer a payment is described too, so
     * whoever kept it can still say whose it was.
     */
    public function describe(array $paymentIds, ?Authenticatable $viewer): array
    {
        $fees = MembershipFeeModel::query()->withBlocked()->whereKey(array_values(array_filter($paymentIds, Uuid::isValid(...))));
        $neutral = __('memberships::memberships.payment_source.neutral_title');
        $described = [];

        if (! $viewer instanceof Authenticatable || ! $this->authorization->can($viewer, self::SEE_MEMBERS)) {
            foreach ($fees->pluck('id') as $feeId) {
                $described[(string) $feeId] = new PaymentDescriptionDTO((string) $feeId, $neutral);
            }

            return $described;
        }

        $opensRecord = array_all(self::OPEN_RECORD, fn (string $permission): bool => $this->authorization->can($viewer, $permission));

        $seesBlocked = $this->authorization->can($viewer, MemberPolicy::VIEW_BLOCKED);

        foreach ($fees->with(['membership.member' => static fn (Builder $member): Builder => $member->withTrashed()->withBlocked()])->get() as $fee) {
            $member = $fee->membership->member;

            if ($member->isBlocked() && ! $seesBlocked) {
                $described[$fee->id] = new PaymentDescriptionDTO($fee->id, $neutral);

                continue;
            }

            $name = trim($member->full_name);

            $described[$fee->id] = new PaymentDescriptionDTO(
                $fee->id,
                $name === '' ? $neutral : $name,
                $opensRecord ? $this->recordPath($member) : null,
            );
        }

        return $described;
    }

    private function recordPath(MemberModel $member): string
    {
        return MemberResource::getUrl('edit', ['record' => $member->id], isAbsolute: false, panel: 'admin');
    }
}
