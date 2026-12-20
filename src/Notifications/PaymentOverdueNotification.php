<?php

declare(strict_types=1);

namespace Modules\Memberships\Notifications;

use App\Application\Mail\Contracts\HasMailCategory;
use App\Application\SiteNotifications\Contracts\HasSiteNotification;
use App\Application\SiteNotifications\DTOs\SiteNotificationDTO;
use App\Notifications\Support\EditableMailMessage;
use DateTimeImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Memberships\MembershipsServiceProvider;
use Modules\Memberships\Notifications\Concerns\LinksToMemberSituation;
use Modules\Memberships\Notifications\Concerns\UsesEditableContent;
use Modules\Memberships\Notifications\EditableMails\PaymentOverdueEditableMail;

final class PaymentOverdueNotification extends Notification implements HasMailCategory, HasSiteNotification, ShouldQueue
{
    use LinksToMemberSituation;
    use Queueable;
    use UsesEditableContent;

    public function __construct(
        private readonly string $memberName,
        private readonly string $formattedAmount,
        private readonly DateTimeImmutable $dueDate,
        private readonly int $daysOverdue,
    ) {}

    public function mailCategory(): string
    {
        return MembershipsServiceProvider::MAIL_FEES;
    }

    /**
     * @return array<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    /**
     * Editable from the panel (PaymentOverdueEditableMail): wherever the association changed
     * nothing it says what it always said; the lines with the amount, the date and the days
     * always stay.
     */
    public function toMail(object $notifiable): MailMessage
    {
        // A calendar date built in the display zone (CalendarDate), so this is the site's day
        $formattedDate = $this->dueDate->format('d/m/Y');
        $situationUrl = $this->situationUrl($notifiable);
        $content = $this->editableContent(PaymentOverdueEditableMail::KEY, [
            'name' => $this->memberName,
            'amount' => $this->formattedAmount,
            'due_date' => $formattedDate,
            'days_overdue' => (string) $this->daysOverdue,
            'situation_url' => $situationUrl,
        ]);

        $mail = EditableMailMessage::subject(new MailMessage, $content, __('memberships::notifications.payment_overdue.subject'))
            ->greeting(__('memberships::notifications.payment_overdue.greeting', ['name' => $this->memberName]))
            ->line(__('memberships::notifications.payment_overdue.line1', [
                'amount' => $this->formattedAmount,
                'date' => $formattedDate,
            ]))
            ->line(__('memberships::notifications.payment_overdue.line2', [
                'days' => $this->daysOverdue,
            ]));
        EditableMailMessage::body($mail, $content, fn (MailMessage $mail): MailMessage => $mail
            ->line(__('memberships::notifications.payment_overdue.line3')));
        EditableMailMessage::action($mail, $content,
            $this->situationActionText($notifiable, 'memberships::notifications.payment_overdue.action'), $situationUrl);
        EditableMailMessage::extraButtons($mail, $content);

        return $this->editableSignOff($mail, $content, __('memberships::notifications.payment_overdue.salutation'));
    }

    /**
     * The bell notice: the same facts as the mail, with the site's own page instead of a host.
     */
    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('memberships::notifications.payment_overdue.site.title'),
            url: $this->situationUrl($notifiable, absolute: false),
            body: __('memberships::notifications.payment_overdue.site.body', [
                'amount' => $this->formattedAmount,
                'date' => $this->dueDate->format('d/m/Y'),
                'days' => $this->daysOverdue,
            ]),
            icon: 'credit-card',
        );
    }
}
