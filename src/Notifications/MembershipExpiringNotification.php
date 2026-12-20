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
use Modules\Memberships\Notifications\EditableMails\MembershipExpiringEditableMail;

final class MembershipExpiringNotification extends Notification implements HasMailCategory, HasSiteNotification, ShouldQueue
{
    use LinksToMemberSituation;
    use Queueable;
    use UsesEditableContent;

    public function __construct(
        private readonly string $memberName,
        private readonly DateTimeImmutable $endDate,
        private readonly int $daysUntilExpiration,
    ) {}

    public function mailCategory(): string
    {
        return MembershipsServiceProvider::MAIL_EXPIRY_NOTICES;
    }

    /**
     * Get the notification's delivery channels.
     *
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', HasSiteNotification::CHANNEL];
    }

    /**
     * Get the mail representation of the notification. Editable from the panel
     * (MembershipExpiringEditableMail): wherever the association changed nothing it says what it
     * always said; the line with the days and the date always stays.
     */
    public function toMail(object $notifiable): MailMessage
    {
        // A calendar date built in the display zone (CalendarDate), so this is the site's day
        $formattedDate = $this->endDate->format('d/m/Y');
        $situationUrl = $this->situationUrl($notifiable);
        $content = $this->editableContent(MembershipExpiringEditableMail::KEY, [
            'name' => $this->memberName,
            'end_date' => $formattedDate,
            'days_left' => (string) $this->daysUntilExpiration,
            'situation_url' => $situationUrl,
        ]);

        $mail = EditableMailMessage::subject(new MailMessage, $content, __('memberships::notifications.membership_expiring.subject'))
            ->greeting(__('memberships::notifications.membership_expiring.greeting', ['name' => $this->memberName]))
            ->line(__('memberships::notifications.membership_expiring.line1', [
                'days' => $this->daysUntilExpiration,
                'date' => $formattedDate,
            ]));
        EditableMailMessage::body($mail, $content, fn (MailMessage $mail): MailMessage => $mail
            ->line(__('memberships::notifications.membership_expiring.line2')));
        EditableMailMessage::action($mail, $content,
            $this->situationActionText($notifiable, 'memberships::notifications.membership_expiring.action'), $situationUrl);
        EditableMailMessage::extraButtons($mail, $content);

        return $this->editableSignOff($mail, $content, __('memberships::notifications.membership_expiring.salutation'));
    }

    /**
     * The bell notice: the same facts as the mail, with the site's own page instead of a host.
     */
    public function toSiteNotification(object $notifiable): SiteNotificationDTO
    {
        return new SiteNotificationDTO(
            title: __('memberships::notifications.membership_expiring.site.title'),
            url: $this->situationUrl($notifiable, absolute: false),
            body: __('memberships::notifications.membership_expiring.site.body', [
                'days' => $this->daysUntilExpiration,
                'date' => $this->endDate->format('d/m/Y'),
            ]),
            icon: 'id-card',
        );
    }

    /**
     * Get the array representation of the notification.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'member_name' => $this->memberName,
            'end_date' => $this->endDate->format('Y-m-d'),
            'days_until_expiration' => $this->daysUntilExpiration,
        ];
    }
}
