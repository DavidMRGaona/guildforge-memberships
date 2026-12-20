<?php

declare(strict_types=1);

namespace Modules\Memberships\Notifications\EditableMails;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Domain\Mail\Content\MailContentDocument;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Memberships\Notifications\EditableMails\Concerns\DescribesMembershipMail;
use Modules\Memberships\Notifications\MembershipExpiringNotification;

/**
 * The «membership expiring» mail as an editable mail (memberships#113, core#1005): the association
 * may change its subject, the line asking to contact it, its sign-off and its button, and add
 * buttons of its own. The greeting and the line with the days and the date stay.
 */
final readonly class MembershipExpiringEditableMail implements EditableMailInterface
{
    use DescribesMembershipMail;

    public const string KEY = 'memberships.membership_expiring';

    private const string MAIL = 'membership_expiring';

    private const string GENERAL_LINE = 'line2';

    public function placeholders(): array
    {
        return [
            $this->namePlaceholder(),
            $this->placeholder('end_date'),
            $this->placeholder('days_left'),
            $this->situationPlaceholder(),
        ];
    }

    public function preview(?MailContentDocument $document, ?string $variant): MailMessage
    {
        return (new MembershipExpiringNotification($this->sampleName(), $this->sampleDay('+15 days'), 15))
            ->previewing($document)
            ->toMail($this->sampleRecipient($variant));
    }
}
