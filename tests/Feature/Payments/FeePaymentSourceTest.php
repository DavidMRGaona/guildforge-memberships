<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Payments;

require_once __DIR__.'/../../Support/CreatesMemberFees.php';

use App\Application\Authorization\Services\AuthorizationServiceInterface;
use App\Application\Payments\Contracts\PaymentSourceInterface;
use App\Application\Payments\DTOs\PaymentDTO;
use App\Application\Payments\Services\PaymentReaderInterface;
use App\Application\Services\SettingsServiceInterface;
use App\Domain\Payments\PaymentMethod;
use App\Infrastructure\Time\StorageTimezoneResolver;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Memberships\Application\Services\MembershipFeeServiceInterface;
use Modules\Memberships\Filament\Resources\MemberResource;
use Modules\Memberships\Filament\Resources\MemberResource\Pages\EditMember;
use Modules\Memberships\Infrastructure\Payments\FeePaymentSource;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipFeeModel;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MembershipModel;
use Modules\Memberships\Tests\Support\CreatesMemberFees;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\Authorization\CreatesUsersWithPermissions;
use Tests\Support\Modules\InteractsWithModulePanel;
use Tests\Support\Payments\PaymentSourceTestCase;

/**
 * The paid fees as payments for other modules (core#1024): the core's contract, and what it leaves
 * to the module.
 */
final class FeePaymentSourceTest extends PaymentSourceTestCase
{
    use CreatesMemberFees;
    use CreatesUsersWithPermissions;
    use InteractsWithModulePanel;

    private const string SEE_MEMBERS = 'memberships:members.view_any';

    protected ?string $moduleName = 'memberships';

    private MemberModel $member;

    private MembershipModel $period;

    protected function setUp(): void
    {
        parent::setUp();

        $this->useUtcStorage();
        $this->registerOnAdminPanel([MemberResource::class]);
        $this->member = $this->createMember();
        $this->period = $this->createPeriod($this->member);
    }

    protected function paymentSource(): PaymentSourceInterface
    {
        return $this->app->make(FeePaymentSource::class);
    }

    protected function createPayment(): string
    {
        return $this->createFee($this->period)->id;
    }

    protected function createRecordsThatAreNoPayment(): array
    {
        return [
            $this->createFee($this->period, paidAt: null)->id,
            $this->createFee($this->period, amount: '0.00')->id,
            $this->createFee($this->period, currency: 'USD')->id,
        ];
    }

    protected function annulPayment(string $paymentId): void
    {
        $this->app->make(MembershipFeeServiceInterface::class)->delete($paymentId);
    }

    protected function payerName(string $paymentId): string
    {
        return 'Ana Pérez';
    }

    protected function payerContactDetails(string $paymentId): array
    {
        return [(string) $this->member->email, (string) $this->member->phone, (string) $this->member->address];
    }

    protected function viewerWhoSeesPayers(): Authenticatable
    {
        return $this->editorWithPermissions([self::SEE_MEMBERS]);
    }

    public function test_the_source_says_what_was_paid(): void
    {
        $fee = $this->createFee($this->period, amount: '30.50', method: 'bank_transfer');

        $this->assertSame('memberships.fee', $this->paymentSource()->type());
        $this->assertSame('Cuotas de socios', $this->paymentSource()->label());
        $this->assertEquals(
            new PaymentDTO($fee->id, 3050, '2027-01-15', PaymentMethod::BankTransfer, 'Cuota 2027'),
            $this->paymentSource()->payment($fee->id),
        );
    }

    #[DataProvider('amounts')]
    public function test_the_amount_is_exact_to_the_cent(string $amount, int $cents): void
    {
        $this->assertSame($cents, $this->read($this->createFee($this->period, amount: $amount))->amountCents);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function amounts(): iterable
    {
        yield 'a float would lose a cent' => ['19.99', 1999];
        yield 'one cent' => ['0.01', 1];
        yield 'under a euro' => ['0.29', 29];
        yield 'one decimal' => ['4.10', 410];
        yield 'whole' => ['30.00', 3000];
        yield 'the most the column holds' => ['99999999.99', 9999999999];
    }

    /** 23:30 in UTC is already the next day in Madrid */
    public function test_the_day_is_the_one_of_the_display_zone(): void
    {
        $fee = $this->createFee($this->period, paidAt: '2027-01-14 23:30:00');

        $this->assertSame('2027-01-15', $this->read($fee)->paidOn);
        $this->assertSame([$fee->id], $this->historySince('2027-01-15'));
        $this->assertSame([], $this->historySince('2027-01-16'));
    }

    public function test_the_first_day_of_the_history_begins_at_its_midnight_in_the_display_zone(): void
    {
        $before = $this->createFee($this->period, paidAt: '2027-01-14 22:59:59');
        $first = $this->createFee($this->period, paidAt: '2027-01-14 23:00:00');

        $this->assertSame([$first->id], $this->historySince('2027-01-15'));
        $this->assertEqualsCanonicalizing([$before->id, $first->id], $this->historySince('2027-01-14'));
    }

    /** In summer Madrid is two hours ahead of UTC, one in winter */
    public function test_the_first_day_of_the_history_follows_summer_time(): void
    {
        $before = $this->createFee($this->period, paidAt: '2027-07-14 21:59:59');
        $first = $this->createFee($this->period, paidAt: '2027-07-14 22:00:00');

        $this->assertSame('2027-07-14', $this->read($before)->paidOn);
        $this->assertSame('2027-07-15', $this->read($first)->paidOn);
        $this->assertSame([$first->id], $this->historySince('2027-07-15'));
    }

    /** A site not converted to UTC yet */
    #[DataProvider('firstDays')]
    public function test_the_day_is_the_same_on_a_site_that_stores_in_madrid(string $day, string $eve): void
    {
        $this->storeIn('Europe/Madrid');
        $before = $this->createFee($this->period, paidAt: $eve.' 23:59:59');
        $first = $this->createFee($this->period, paidAt: $day.' 00:00:00');

        $this->assertSame($day.' 00:00:00', $first->getRawOriginal('paid_at'));
        $this->assertSame($eve, $this->read($before)->paidOn);
        $this->assertSame($day, $this->read($first)->paidOn);
        $this->assertSame([$first->id], $this->historySince($day));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function firstDays(): iterable
    {
        yield 'winter' => ['2027-01-15', '2027-01-14'];
        yield 'summer' => ['2027-07-15', '2027-07-14'];
    }

    #[DataProvider('storedMethods')]
    public function test_a_payment_method_that_is_not_known_is_other(?string $stored, PaymentMethod $expected): void
    {
        $fee = $this->createFee($this->period);
        $this->storeRaw($fee, 'payment_method', $stored);
        $good = $this->createFee($this->period);

        $this->assertSame($expected, $this->read($fee)->method);
        // It never takes the page with it
        $this->assertEqualsCanonicalizing([$fee->id, $good->id], $this->historySince('2027-01-01'));
    }

    /**
     * @return iterable<string, array{string|null, PaymentMethod}>
     */
    public static function storedMethods(): iterable
    {
        yield 'cash' => ['cash', PaymentMethod::Cash];
        yield 'transfer' => ['bank_transfer', PaymentMethod::BankTransfer];
        yield 'card' => ['card', PaymentMethod::Card];
        yield 'other' => ['other', PaymentMethod::Other];
        yield 'none' => [null, PaymentMethod::Other];
        yield 'empty' => ['', PaymentMethod::Other];
        yield 'one of an older version' => ['paypal', PaymentMethod::Other];
    }

    #[DataProvider('periods')]
    public function test_the_concept_names_the_years_of_the_period(string $start, string $end, string $type, string $concept): void
    {
        $fee = $this->createFee($this->createPeriod($this->member, $start, $end, $type));

        $this->assertSame($concept, $this->read($fee)->concept);
    }

    /**
     * @return iterable<string, array{string, string, string, string}>
     */
    public static function periods(): iterable
    {
        yield 'calendar year' => ['2027-01-01', '2027-12-31', 'calendar_year', 'Cuota 2027'];
        yield 'academic year' => ['2026-09-01', '2027-08-31', 'academic_year', 'Cuota 2026–2027'];
        yield 'rolling' => ['2027-03-15', '2028-03-14', 'rolling', 'Cuota 2027–2028'];
    }

    public function test_an_id_that_is_no_uuid_is_an_unknown_one(): void
    {
        $this->assertNull($this->paymentSource()->payment('not-a-uuid'));
        $this->assertSame([], $this->paymentSource()->describe(['not-a-uuid'], null));
    }

    public function test_a_currency_stored_in_lower_case_is_still_euros(): void
    {
        $fee = $this->createFee($this->period, currency: 'eur');

        $this->assertSame('EUR', $this->read($fee)->currency);
        $this->assertSame([$fee->id], $this->historySince('2027-01-01'));
    }

    /** Moving a payment to another day meanwhile neither skips nor repeats any */
    public function test_a_payment_whose_day_changes_during_the_walk_shifts_nothing(): void
    {
        $ids = [$this->createPayment(), $this->createPayment(), $this->createPayment()];
        sort($ids);

        $first = $this->paymentSource()->history('2027-01-01', null, 1);
        MembershipFeeModel::query()->findOrFail($ids[0])->update(['paid_at' => '2027-06-01 10:00:00']);
        MembershipFeeModel::query()->findOrFail($ids[2])->update(['paid_at' => '2027-01-02 10:00:00']);
        $rest = $this->paymentSource()->history('2027-01-01', $first->nextCursor, 10);

        $this->assertSame($ids, array_map(static fn (PaymentDTO $payment): string => $payment->id, [...$first->payments, ...$rest->payments]));
    }

    public function test_a_deleted_member_keeps_their_payments_and_their_name_is_for_who_sees_blocked_records(): void
    {
        $fee = $this->createFee($this->period);
        $this->member->delete();

        $this->assertInstanceOf(PaymentDTO::class, $this->paymentSource()->payment($fee->id));
        $this->assertSame([$fee->id], $this->historySince('2027-01-01'));
        $this->assertSame(['title' => 'Cuota de socio', 'url' => null], $this->describe($fee, $this->viewerWhoSeesPayers()));
        $this->assertSame('Ana Pérez', $this->describe($fee, $this->editorWithPermissions([self::SEE_MEMBERS, 'memberships:members.view_blocked']))['title']);
    }

    public function test_only_who_may_see_members_gets_the_name(): void
    {
        $fee = $this->createFee($this->period);
        $neutral = ['title' => 'Cuota de socio', 'url' => null];

        $this->assertSame($neutral, $this->describe($fee, null));
        // Not even whoever handles the payments, without seeing members
        $this->assertSame($neutral, $this->describe($fee, $this->editorWithPermissions(['memberships:fees.view_any', 'memberships:fees.manage'])));
        $this->assertSame(['title' => 'Ana Pérez', 'url' => null], $this->describe($fee, $this->editorWithPermissions([self::SEE_MEMBERS])));
    }

    /** The record page asks for members.update: a link that answers 403 helps nobody */
    public function test_the_link_opens_the_record_for_the_viewer_it_is_given_to(): void
    {
        $fee = $this->createFee($this->period);
        $viewer = $this->editorWithPermissions([self::SEE_MEMBERS, 'memberships:members.update']);

        $path = MemberResource::getUrl('edit', ['record' => $this->member->id], isAbsolute: false, panel: 'admin');
        $this->assertSame(['title' => 'Ana Pérez', 'url' => $path], $this->describe($fee, $viewer));

        $this->actingAs($viewer);
        Livewire::test(EditMember::class, ['record' => $this->member->id])->assertOk();
    }

    /** The signed-in user is never asked, only the viewer given */
    public function test_describe_decides_for_the_viewer_not_for_who_is_signed_in(): void
    {
        $fee = $this->createFee($this->period);
        $this->actingAsPanelAdmin();

        $this->assertSame(['title' => 'Cuota de socio', 'url' => null], $this->describe($fee, null));
    }

    public function test_a_permission_check_that_fails_names_nobody(): void
    {
        $fee = $this->createFee($this->period);
        $viewer = $this->viewerWhoSeesPayers();
        $broken = $this->createStub(AuthorizationServiceInterface::class);
        $broken->method('can')->willThrowException(new RuntimeException('down'));
        $this->app->instance(AuthorizationServiceInterface::class, $broken);

        $result = $this->app->make(PaymentReaderInterface::class)->describe('memberships.fee', [$fee->id], $viewer);

        $this->assertFalse($result->isRead());
        $this->assertSame([], $result->descriptions);
    }

    private function storeIn(string $zone): void
    {
        DB::table('settings')->where('key', StorageTimezoneResolver::SETTING_KEY)->update(['value' => $zone]);
        (new StorageTimezoneResolver)->apply($this->app);
        $this->app->make(SettingsServiceInterface::class)->clearCache();
    }

    private function read(MembershipFeeModel $fee): PaymentDTO
    {
        // Through the core's reader, which refuses what breaks the contract
        $payment = $this->app->make(PaymentReaderInterface::class)->payment('memberships.fee', $fee->id)->payment;
        $this->assertInstanceOf(PaymentDTO::class, $payment);

        return $payment;
    }

    /**
     * @return list<string>
     */
    private function historySince(string $day): array
    {
        $history = $this->app->make(PaymentReaderInterface::class)->history('memberships.fee', $day, null, 100);
        $this->assertTrue($history->isRead());
        $this->assertSame(0, $history->rejectedCount);

        return array_map(static fn (PaymentDTO $payment): string => $payment->id, $history->payments);
    }

    /**
     * @return array{title: string, url: string|null}
     */
    private function describe(MembershipFeeModel $fee, ?Authenticatable $viewer): array
    {
        $described = $this->paymentSource()->describe([$fee->id], $viewer)[$fee->id];

        return ['title' => $described->title, 'url' => $described->url];
    }
}
