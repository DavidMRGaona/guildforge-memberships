<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Integration\Notifications;

use App\Application\Mail\Content\Contracts\EditableMailInterface;
use App\Application\Mail\Content\Services\EditableMailRegistryInterface;
use App\Application\Mail\Content\Services\MailContentStoreInterface;
use App\Application\Services\SiteBrandingServiceInterface;
use App\Domain\Mail\Content\MailButton;
use App\Domain\Mail\Content\MailContentDocument;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use DateTimeImmutable;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Modules\Memberships\MembershipsServiceProvider;
use Modules\Memberships\Notifications\EditableMails\MembershipExpiredEditableMail;
use Modules\Memberships\Notifications\EditableMails\MembershipExpiringEditableMail;
use Modules\Memberships\Notifications\EditableMails\PaymentOverdueEditableMail;
use Modules\Memberships\Notifications\MembershipExpiredNotification;
use Modules\Memberships\Notifications\MembershipExpiringNotification;
use Modules\Memberships\Notifications\PaymentOverdueNotification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\Modules\ModuleTestCase;

/**
 * The three membership mails are editable from the panel (memberships#113, core#1005): the
 * association may change the subject, its own text instead of the general «contact the
 * association» lines, the sign-off and the main button, and add buttons. The lines with data
 * stay, and without customization each mail goes out exactly as before.
 */
final class EditableMembershipMailsTest extends ModuleTestCase
{
    protected ?string $moduleName = 'memberships';

    protected bool $autoEnableModule = true;

    private const string DATE = '2026-12-31';

    protected function setUp(): void
    {
        parent::setUp();

        app()->setLocale('es');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function recipients(): array
    {
        return ['account' => ['account'], 'address' => ['address']];
    }

    public function test_the_three_mails_are_registered_as_the_modules(): void
    {
        $registry = $this->app->make(EditableMailRegistryInterface::class);

        foreach ([
            'memberships.membership_expiring' => MembershipExpiringEditableMail::class,
            'memberships.membership_expired' => MembershipExpiredEditableMail::class,
            'memberships.payment_overdue' => PaymentOverdueEditableMail::class,
        ] as $key => $class) {
            $registration = $registry->find($key);

            $this->assertSame($class, $registration?->class, $key);
            $this->assertSame('memberships', $registration->module);
        }
    }

    #[DataProvider('recipients')]
    public function test_not_customized_expiring_mail_is_unchanged(string $recipient): void
    {
        $notifiable = $this->recipient($recipient);
        $sent = (new MembershipExpiringNotification('Ana', new DateTimeImmutable(self::DATE), 30))->toMail($notifiable);

        // What the mail was before it became editable
        $before = (new MailMessage)
            ->subject(__('memberships::notifications.membership_expiring.subject'))
            ->greeting(__('memberships::notifications.membership_expiring.greeting', ['name' => 'Ana']))
            ->line(__('memberships::notifications.membership_expiring.line1', ['days' => 30, 'date' => '31/12/2026']))
            ->line(__('memberships::notifications.membership_expiring.line2'))
            ->action($this->situationLabel($recipient, 'memberships::notifications.membership_expiring.action'), $this->situationUrl($recipient))
            ->salutation(__('memberships::notifications.membership_expiring.salutation'));

        $this->assertSameMail($before, $sent);
    }

    #[DataProvider('recipients')]
    public function test_not_customized_expired_mail_is_unchanged(string $recipient): void
    {
        $notifiable = $this->recipient($recipient);
        $sent = (new MembershipExpiredNotification('Ana', new DateTimeImmutable(self::DATE)))->toMail($notifiable);

        $before = (new MailMessage)
            ->subject(__('memberships::notifications.membership_expired.subject'))
            ->greeting(__('memberships::notifications.membership_expired.greeting', ['name' => 'Ana']))
            ->line(__('memberships::notifications.membership_expired.line1', ['date' => '31/12/2026']))
            ->line(__('memberships::notifications.membership_expired.line2'))
            ->action($this->situationLabel($recipient, 'memberships::notifications.membership_expired.action'), $this->situationUrl($recipient))
            ->salutation(__('memberships::notifications.membership_expired.salutation'));

        $this->assertSameMail($before, $sent);
    }

    #[DataProvider('recipients')]
    public function test_not_customized_overdue_mail_is_unchanged(string $recipient): void
    {
        $notifiable = $this->recipient($recipient);
        $sent = (new PaymentOverdueNotification('Ana', '10,00 €', new DateTimeImmutable(self::DATE), 5))->toMail($notifiable);

        $before = (new MailMessage)
            ->subject(__('memberships::notifications.payment_overdue.subject'))
            ->greeting(__('memberships::notifications.payment_overdue.greeting', ['name' => 'Ana']))
            ->line(__('memberships::notifications.payment_overdue.line1', ['amount' => '10,00 €', 'date' => '31/12/2026']))
            ->line(__('memberships::notifications.payment_overdue.line2', ['days' => 5]))
            ->line(__('memberships::notifications.payment_overdue.line3'))
            ->action($this->situationLabel($recipient, 'memberships::notifications.payment_overdue.action'), $this->situationUrl($recipient))
            ->salutation(__('memberships::notifications.payment_overdue.salutation'));

        $this->assertSameMail($before, $sent);
    }

    public function test_customized_expiring_mail_replaces_the_general_lines_and_keeps_the_data(): void
    {
        $this->save(MembershipExpiringEditableMail::KEY, new MailContentDocument(
            subject: 'Renueva antes del {{end_date}}, {{name}}',
            body: '<p>Paga la cuota de <span data-type="mergeTag" data-id="name"></span> en <a href="https://example.test/pago">nuestra web</a>.</p>',
            signOff: "Te esperamos en la próxima partida\nLa junta",
            mainButton: new MailButton('Pagar la cuota', 'https://example.test/pago'),
            extraButtons: [new MailButton('Ver tu situación', '{{situation_url}}')],
            fingerprint: '',
        ));
        $user = UserModel::factory()->create();

        $mail = (new MembershipExpiringNotification('Ana', new DateTimeImmutable(self::DATE), 30))->toMail($user);
        $html = (string) $mail->render();
        $text = $this->plainText($mail);

        $this->assertSame('Renueva antes del 31/12/2026, Ana', $mail->subject);
        $this->assertStringContainsString('Paga la cuota de Ana en', $html);
        $this->assertStringContainsString(e(__('memberships::notifications.membership_expiring.line1', ['days' => 30, 'date' => '31/12/2026'])), $html);
        $this->assertStringNotContainsString(e(__('memberships::notifications.membership_expiring.line2')), $html);
        $this->assertStringNotContainsString(e(__('memberships::notifications.membership_expiring.salutation')), $html);
        $this->assertStringContainsString('Te esperamos en la próxima partida<br>La junta', $html);
        $this->assertSame(1, substr_count($html, 'La junta'));
        $this->assertStringContainsString('Pagar la cuota', $html);
        $this->assertStringContainsString('href="https://example.test/pago"', $html);
        $this->assertStringContainsString(e($this->situationUrl('account')), $html);
        $this->assertStringContainsString('nuestra web (https://example.test/pago)', $text);
        $this->assertStringContainsString("Te esperamos en la próxima partida\nLa junta", $text);
    }

    public function test_one_customization_applies_to_a_member_without_account(): void
    {
        $this->save(PaymentOverdueEditableMail::KEY, new MailContentDocument(
            subject: null,
            body: '<p>Transfiere <span data-type="mergeTag" data-id="amount"></span> antes de fin de mes.</p>',
            signOff: null,
            mainButton: new MailButton('Formulario de pago', 'https://example.test/pago'),
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new PaymentOverdueNotification('Ana', '10,00 €', new DateTimeImmutable(self::DATE), 5))->toMail($this->recipient('address'));
        $html = (string) $mail->render();

        $this->assertSame(__('memberships::notifications.payment_overdue.subject'), $mail->subject);
        $this->assertStringContainsString('Transfiere 10,00 € antes de fin de mes.', $html);
        $this->assertStringContainsString(e(__('memberships::notifications.payment_overdue.line2', ['days' => 5])), $html);
        $this->assertStringNotContainsString(e(__('memberships::notifications.payment_overdue.line3')), $html);
        $this->assertStringContainsString('Formulario de pago', $html);
        $this->assertStringNotContainsString(e(__('memberships::notifications.payment_overdue.action')), $html);
        $this->assertStringContainsString(e(__('memberships::notifications.payment_overdue.salutation')), $html);
    }

    public function test_an_empty_sign_off_removes_the_modules_closing(): void
    {
        $this->save(MembershipExpiredEditableMail::KEY, new MailContentDocument(null, null, '', null, [], ''));

        $html = (string) (new MembershipExpiredNotification('Ana', new DateTimeImmutable(self::DATE)))->toMail($this->recipient('address'))->render();

        $this->assertStringNotContainsString(e(__('memberships::notifications.membership_expired.salutation')), $html);
        $this->assertStringContainsString(e(__('memberships::notifications.membership_expired.line2')), $html);

        // The core's generic closing stays, once
        $closing = e(__('Regards,')).'<br>'.e($this->app->make(SiteBrandingServiceInterface::class)->siteName());
        $this->assertSame(1, substr_count($html, $closing));
        $this->assertSame(1, substr_count($html, e(__('Regards,'))));
    }

    public function test_a_changed_main_button_to_the_situation_link_reaches_a_member_without_account(): void
    {
        $this->save(MembershipExpiredEditableMail::KEY, new MailContentDocument(
            subject: null,
            body: null,
            signOff: null,
            mainButton: new MailButton('Renueva tu cuota', '{{situation_url}}'),
            extraButtons: [],
            fingerprint: '',
        ));

        $html = (string) (new MembershipExpiredNotification('Ana', new DateTimeImmutable(self::DATE)))->toMail($this->recipient('address'))->render();

        $this->assertStringContainsString('Renueva tu cuota', $html);
        $this->assertStringContainsString('href="'.e(route('about')).'"', $html);
        $this->assertStringNotContainsString(e(__('memberships::notifications.membership_expired.action')), $html);
        $this->assertStringNotContainsString('{{situation_url}}', $html);
    }

    public function test_values_stay_literal(): void
    {
        $this->save(MembershipExpiredEditableMail::KEY, new MailContentDocument(
            subject: 'Hola, {{name}}',
            body: '<p>Hola, <span data-type="mergeTag" data-id="name"></span>.</p>',
            signOff: null,
            mainButton: null,
            extraButtons: [],
            fingerprint: '',
        ));

        $mail = (new MembershipExpiredNotification('<b>Ana</b> *García*', new DateTimeImmutable(self::DATE)))->toMail($this->recipient('address'));
        $html = (string) $mail->render();

        $this->assertSame('Hola, <b>Ana</b> *García*', $mail->subject);
        $this->assertStringContainsString('Hola, &lt;b&gt;Ana&lt;/b&gt; *García*.', $html);
        $this->assertStringNotContainsString('<b>Ana</b>', $html);
    }

    /**
     * @return array<string, array{0: class-string<EditableMailInterface>, 1: string}>
     */
    public static function editableMails(): array
    {
        return [
            'expiring' => [MembershipExpiringEditableMail::class, 'membership_expiring'],
            'expired' => [MembershipExpiredEditableMail::class, 'membership_expired'],
            'overdue' => [PaymentOverdueEditableMail::class, 'payment_overdue'],
        ];
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('editableMails')]
    public function test_preview_draws_each_variant_with_sample_data_and_unsaved_content(string $class, string $mailKey): void
    {
        $mail = $this->app->make($class);

        $this->assertSame(['account', 'address'], array_keys($mail->variants()));

        $account = (string) $mail->preview(null, 'account')->render();
        $address = (string) $mail->preview(null, 'address')->render();
        $changed = $mail->preview(new MailContentDocument('Asunto sin guardar', null, null, null, [], ''), 'address');

        $this->assertStringContainsString(e(__('memberships::notifications.editable.sample_name')), $account);
        $this->assertStringContainsString(e($this->situationUrl('account')), $account);
        $this->assertStringContainsString(e(__('memberships::notifications.see_situation')), $account);
        $this->assertStringContainsString(e($this->situationUrl('address')), $address);
        $this->assertStringContainsString(e(__("memberships::notifications.{$mailKey}.action")), $address);
        $this->assertSame('Asunto sin guardar', $changed->subject);
        $this->assertNull($this->app->make(MailContentStoreInterface::class)->find($mail->key()));
    }

    /**
     * @param  class-string<EditableMailInterface>  $class
     */
    #[DataProvider('editableMails')]
    public function test_defaults_are_the_current_texts(string $class, string $mailKey): void
    {
        $mail = $this->app->make($class);
        $generalLine = $mailKey === 'payment_overdue' ? 'line3' : 'line2';

        $this->assertSame(__("memberships::notifications.{$mailKey}.subject"), $mail->defaultSubject());
        $this->assertSame('<p>'.e(__("memberships::notifications.{$mailKey}.{$generalLine}")).'</p>', $mail->defaultBody());
        $this->assertSame(__("memberships::notifications.{$mailKey}.salutation"), $mail->defaultSignOff());
        $this->assertSame('{{situation_url}}', $mail->defaultMainButton()?->url);
        $this->assertTrue($mail->slots()->mainButton);
        $this->assertTrue($mail->slots()->extraButtons);
        $this->assertStringStartsWith('memberships.', $mail->key());
    }

    private function recipient(string $kind): object
    {
        return $kind === 'account'
            ? UserModel::factory()->create()
            : (new AnonymousNotifiable)->route('mail', 'ana@example.test');
    }

    private function situationUrl(string $kind): string
    {
        return $kind === 'account'
            ? route('profile.show', ['tab' => MembershipsServiceProvider::PROFILE_TAB])
            : route('about');
    }

    private function situationLabel(string $kind, string $contactKey): string
    {
        return (string) __($kind === 'account' ? 'memberships::notifications.see_situation' : $contactKey);
    }

    private function save(string $key, MailContentDocument $document): void
    {
        $this->app->make(MailContentStoreInterface::class)->save($key, $document);
    }

    /**
     * Same subject, same data for the views and the same HTML and text parts.
     */
    private function assertSameMail(MailMessage $before, MailMessage $sent): void
    {
        $this->assertSame($before->subject, $sent->subject);
        $this->assertEquals($before->data(), $sent->data());
        $this->assertSame((string) $before->render(), (string) $sent->render());
        $this->assertSame($this->plainText($before), $this->plainText($sent));
    }

    private function plainText(MailMessage $mail): string
    {
        return (string) $this->app->make(Markdown::class)->renderText((string) $mail->markdown, $mail->data());
    }
}
