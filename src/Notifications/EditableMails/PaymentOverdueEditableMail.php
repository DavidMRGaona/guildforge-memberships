<?php

declare(strict_types=1);

namespace Modules\Memberships\Notifications\EditableMails;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Memberships\Notifications\EditableMails\Concerns\DescribesMembershipMail;
use Modules\Memberships\Notifications\PaymentOverdueNotification;

/**
 * The «overdue fee» mail as an editable mail (memberships#113, core#1005): the association may
 * change its subject, the line asking to contact it, its sign-off and its button, and add buttons
 * of its own (how and where to pay). The greeting and the lines with the amount, the due date and
 * the days overdue stay.
 */
final readonly class PaymentOverdueEditableMail implements EditableMailInterface
{
    use DescribesMembershipMail;

    public const string KEY = 'memberships.payment_overdue';

    private const string MAIL = 'payment_overdue';

    private const string GENERAL_LINE = 'line3';

    public function placeholders(): array
    {
        return [
            $this->namePlaceholder(),
            $this->placeholder('amount'),
            $this->placeholder('due_date'),
            $this->placeholder('days_overdue'),
            $this->situationPlaceholder(),
        ];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return (new PaymentOverdueNotification($this->sampleName(), __('memberships::notifications.editable.sample_amount'), $this->sampleDay('-20 days'), 20))
            ->previewing($document)
            ->toMail($this->sampleRecipient($variant));
    }
}
