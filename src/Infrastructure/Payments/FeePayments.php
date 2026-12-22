<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Payments;

use App\Application\Payments\DTOs\PaymentDTO;
use App\Application\Services\TimezoneServiceInterface;
use App\Domain\Payments\PaymentMethod;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Which fees are payments for the core (core#1024) and what each one tells: a fee that is paid, in
 * euros and of more than 0 €. The source and the notices read it from here, so they never disagree.
 *
 * Column values are read as stored: the model's enum cast throws on a payment method it does not
 * know, and one such fee must not take a whole history page with it, nor stop anybody from saving it.
 */
final class FeePayments
{
    /** The columns a payment is made of; the period gives the concept */
    public const array COLUMNS = ['amount', 'currency', 'paid_at', 'payment_method', 'membership_id'];

    /**
     * The fees that are payments, those of whoever left included: the association received the money.
     *
     * @return Builder<MembershipFeeModel>
     */
    public static function query(): Builder
    {
        return MembershipFeeModel::query()
            ->withBlocked()
            ->whereNotNull('paid_at')
            ->where('amount', '>', 0)
            ->whereRaw('UPPER(currency) = ?', [PaymentDTO::CURRENCY]);
    }

    /** The fee as it is now */
    public static function of(MembershipFeeModel $fee, ?MembershipModel $period = null): ?PaymentDTO
    {
        return self::payment($fee->id, $fee->amount, $fee->getAttributes(), $fee->paid_at, $period);
    }

    /** The fee as it was stored before the change its model has just saved */
    public static function before(MembershipFeeModel $fee): ?PaymentDTO
    {
        $paidAt = $fee->getOriginal('paid_at');

        return self::payment(
            $fee->id,
            (string) $fee->getOriginal('amount'),
            (array) $fee->getRawOriginal(),
            $paidAt instanceof DateTimeInterface ? $paidAt : null,
        );
    }

    /**
     * «Cuota 2027», or «Cuota 2026–2027» when the period begins and ends in different years, as the
     * panel names it. Never says who paid.
     *
     * @param  string  $start  day the period begins, `Y-m-d` (a time after it is ignored)
     * @param  string  $end  day it ends
     */
    public static function concept(string $start, string $end): string
    {
        $years = array_unique([substr($start, 0, 4), substr($end, 0, 4)]);

        return __('memberships::memberships.payment_source.concept', ['years' => implode('–', $years)]);
    }

    /**
     * @param  string  $amount  with its two decimals («30.50»)
     * @param  array<string, mixed>  $stored
     * @param  MembershipModel|null  $period  read from the database when it is not given
     */
    private static function payment(string $id, string $amount, array $stored, ?DateTimeInterface $paidAt, ?MembershipModel $period = null): ?PaymentDTO
    {
        // The digits of the decimal are its cents: no float is involved
        $amountCents = (int) str_replace('.', '', $amount);
        $currency = strtoupper((string) ($stored['currency'] ?? PaymentDTO::CURRENCY));

        if (! $paidAt instanceof DateTimeInterface || $amountCents <= 0 || $currency !== PaymentDTO::CURRENCY) {
            return null;
        }

        $period ??= MembershipModel::query()->withBlocked()->whereKey($stored['membership_id'])->firstOrFail(['id', 'start_date', 'end_date']);

        return new PaymentDTO(
            id: $id,
            amountCents: $amountCents,
            paidOn: app(TimezoneServiceInterface::class)->toDisplay($paidAt)->format('Y-m-d'),
            method: PaymentMethod::tryFrom((string) ($stored['payment_method'] ?? '')) ?? PaymentMethod::Other,
            concept: self::concept($period->start_date->toDateString(), $period->end_date->toDateString()),
        );
    }
}
