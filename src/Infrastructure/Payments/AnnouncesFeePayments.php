<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Payments;

use App\Application\Payments\DTOs\PaymentDTO;
use App\Application\Payments\Services\PaymentPublisherInterface;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;

/**
 * Tells the core when a fee begins to be a payment, changes or stops being one (core#1024), by
 * comparing the payment it was with the one it is: 0 €, another currency and «not paid» are all «no
 * payment», whichever field took it there.
 *
 * The publisher sends each notice after the commit and is asked for on every call, never kept by an
 * observer that lives as long as the process.
 */
final class AnnouncesFeePayments
{
    public function created(MembershipFeeModel $fee): void
    {
        $this->announce($fee->id, null, FeePayments::of($fee));
    }

    public function updated(MembershipFeeModel $fee): void
    {
        // Notes, the due date or the reference say nothing about the payment
        if ($fee->wasChanged(FeePayments::COLUMNS)) {
            $this->announce($fee->id, FeePayments::before($fee), FeePayments::of($fee));
        }
    }

    public function deleted(MembershipFeeModel $fee): void
    {
        $this->announce($fee->id, FeePayments::before($fee), null);
    }

    /** The concept names the years of the period, so moving them changes its payments */
    public function periodMoved(MembershipModel $period): void
    {
        $before = FeePayments::concept((string) $period->getRawOriginal('start_date'), (string) $period->getRawOriginal('end_date'));

        if ($before === FeePayments::concept($period->start_date->toDateString(), $period->end_date->toDateString())) {
            return;
        }

        foreach (FeePayments::query()->where('membership_id', $period->id)->pluck('id') as $feeId) {
            $this->publisher()->changed(FeePaymentSource::TYPE, (string) $feeId);
        }
    }

    private function announce(string $feeId, ?PaymentDTO $before, ?PaymentDTO $after): void
    {
        if (! $before instanceof PaymentDTO && ! $after instanceof PaymentDTO) {
            return;
        }

        match (true) {
            ! $before instanceof PaymentDTO => $this->publisher()->recorded(FeePaymentSource::TYPE, $feeId),
            ! $after instanceof PaymentDTO => $this->publisher()->withdrawn(FeePaymentSource::TYPE, $feeId),
            $this->tells($before) !== $this->tells($after) => $this->publisher()->changed(FeePaymentSource::TYPE, $feeId),
            default => null,
        };
    }

    /**
     * @return list<mixed>
     */
    private function tells(PaymentDTO $payment): array
    {
        return [$payment->amountCents, $payment->paidOn, $payment->method, $payment->concept];
    }

    private function publisher(): PaymentPublisherInterface
    {
        return app(PaymentPublisherInterface::class);
    }
}
