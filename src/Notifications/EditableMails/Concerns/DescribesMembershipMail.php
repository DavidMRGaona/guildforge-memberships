<?php

declare(strict_types=1);

namespace Modules\Memberships\Notifications\EditableMails\Concerns;

use App\Application\Mail\Content\DTOs\EditableMailSlotsDTO;
use App\Application\Mail\Content\DTOs\MailPlaceholderDTO;
use App\Domain\Mail\Content\MailButton;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Notifications\AnonymousNotifiable;
use Modules\Memberships\Infrastructure\Services\CalendarDate;

/**
 * What the three membership mails share as editable mails (memberships#113): every slot, the
 * module's current texts as defaults (`MAIL` names the mail's translations, `GENERAL_LINE` the
 * «contact the association» line the association's block replaces) and the two recipients, a
 * member with an account and one known only by the address on the record.
 */
trait DescribesMembershipMail
{
    private const string VARIANT_ACCOUNT = 'account';

    private const string VARIANT_ADDRESS = 'address';

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): string
    {
        return __('memberships::notifications.editable.'.self::MAIL.'.label');
    }

    public function description(): string
    {
        return __('memberships::notifications.editable.'.self::MAIL.'.description');
    }

    public function slots(): EditableMailSlotsDTO
    {
        return new EditableMailSlotsDTO(subject: true, body: true, signOff: true, mainButton: true, extraButtons: true);
    }

    public function defaultSubject(): string
    {
        return __('memberships::notifications.'.self::MAIL.'.subject');
    }

    public function defaultBody(): string
    {
        return '<p>'.e(__('memberships::notifications.'.self::MAIL.'.'.self::GENERAL_LINE)).'</p>';
    }

    public function defaultSignOff(): string
    {
        return __('memberships::notifications.'.self::MAIL.'.salutation');
    }

    /**
     * The button of a member with an account; one without it gets «contact the association» to
     * the association's page instead, until the association changes the button for both.
     */
    public function defaultMainButton(): MailButton
    {
        return new MailButton(__('memberships::notifications.see_situation'), '{{situation_url}}');
    }

    public function variants(): array
    {
        return [
            self::VARIANT_ACCOUNT => __('memberships::notifications.editable.variants.account'),
            self::VARIANT_ADDRESS => __('memberships::notifications.editable.variants.address'),
        ];
    }

    private function namePlaceholder(): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO('name', __('memberships::notifications.editable.placeholders.name'));
    }

    /** Always has a value: the profile's member tab, or the association's page without an account */
    private function situationPlaceholder(): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO('situation_url', __('memberships::notifications.editable.placeholders.situation_url'), isLink: true);
    }

    private function placeholder(string $name): MailPlaceholderDTO
    {
        return new MailPlaceholderDTO($name, __('memberships::notifications.editable.placeholders.'.$name));
    }

    /** Who the preview is sent to: an unsaved account, or an address on its own */
    private function sampleRecipient(?string $variant): object
    {
        return $variant === self::VARIANT_ADDRESS
            ? (new AnonymousNotifiable)->route('mail', 'socio@example.test')
            : new UserModel;
    }

    private function sampleName(): string
    {
        return __('memberships::notifications.editable.sample_name');
    }

    private function sampleDay(string $modifier): DateTimeImmutable
    {
        return CalendarDate::today()->modify($modifier);
    }
}
