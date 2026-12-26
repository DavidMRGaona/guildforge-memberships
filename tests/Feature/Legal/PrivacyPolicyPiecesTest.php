<?php

declare(strict_types=1);

namespace Modules\Memberships\Tests\Feature\Legal;

use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\Services\PrivacyPolicyAssemblerInterface;
use App\Domain\PersonalData\ValueObjects\PersonalDataSubject;
use App\Infrastructure\Persistence\Eloquent\Models\UserModel;
use Illuminate\Support\Facades\Schema;
use Modules\Memberships\Infrastructure\Persistence\Eloquent\Models\MemberModel;
use Modules\Memberships\Infrastructure\Privacy\FormerMemberAnonymizer;
use Modules\Memberships\Infrastructure\Privacy\MemberPersonalDataSource;
use Modules\Memberships\Tests\Support\CreatesBlockedMembers;
use Tests\Support\Legal\PrivacyPolicyPiecesTestCase;

require_once __DIR__.'/../../Support/CreatesBlockedMembers.php';

/**
 * What the privacy policy says of the members of the association (memberships#162), against what the module does.
 */
final class PrivacyPolicyPiecesTest extends PrivacyPolicyPiecesTestCase
{
    use CreatesBlockedMembers;

    protected ?string $moduleName = 'memberships';

    public function test_the_policy_is_written_with_the_text_of_the_module(): void
    {
        $policy = $this->app->make(PrivacyPolicyAssemblerInterface::class)->assemble();

        $this->assertContains('memberships', $policy->ownTextModules);
        $this->assertNotContains('memberships', $policy->reserveModules);
        $this->assertNotContains('memberships', array_map(static fn ($gap): string => $gap->module, $policy->gaps));

        foreach (['<h3>Socios</h3>', '<strong>Datos de socios:</strong>', 'la ficha se bloquea (art. 32 LOPDGDD)', 'Darse de baja de la cuenta no es la baja como socio'] as $said) {
            $this->assertStringContainsString($said, $policy->html);
        }
    }

    /**
     * Everything the record keeps has its words: a new column (an identity document, say) needs them too
     */
    public function test_the_policy_names_everything_the_record_keeps(): void
    {
        $named = [
            'member_number' => 'número de socio', 'first_name' => 'nombre', 'last_name' => 'apellidos', 'email' => 'correo',
            'phone' => 'teléfono', 'address' => 'dirección', 'birth_date' => 'fecha de nacimiento', 'member_type' => 'tipo de socio',
            'status' => 'estado', 'joined_at' => 'fechas de alta y baja', 'left_on' => 'fechas de alta y baja',
            'left_by' => 'fechas de alta y baja', 'notes' => 'notas internas', 'user_id' => 'la unimos a su ficha',
        ];
        $inner = ['id', 'email_is_shared', 'anonymized_at', 'created_at', 'updated_at', 'deleted_at'];

        $this->assertEqualsCanonicalizing([...array_keys($named), ...$inner], Schema::getColumnListing('memberships_members'));
        foreach ($named as $words) {
            $this->assertStringContainsString($words, $this->policyPieces()->uses[0]->data);
        }
    }

    /**
     * The period is the association's: the module never writes one
     */
    public function test_no_period_is_written_by_hand(): void
    {
        $pieces = $this->policyPieces();
        $texts = [$pieces->uses[0]->data, $pieces->uses[0]->retention, ...array_map(static fn (PolicyLineDTO $line): string => $line->text, [...$pieces->retention, ...$pieces->leaving])];

        $this->assertStringContainsString('{{plazo_socios}}', $pieces->retention[0]->text);
        $this->assertDoesNotMatchRegularExpression('/\\b(\\d+|un|dos|tres|cuatro|cinco|seis) (días?|meses|años?)\\b/u', implode(' ', $texts));
        $this->assertStringNotContainsString('Código de Comercio', implode(' ', $texts));
    }

    /**
     * «la ficha se bloquea: deja de aparecer… y usted, si pide una copia de sus datos»
     */
    public function test_a_blocked_record_is_only_seen_as_the_policy_says(): void
    {
        $account = UserModel::factory()->create();
        $member = $this->memberWith(['status' => 'inactive', 'left_on' => now()->subMonth()->toDateString(), 'user_id' => $account->id]);

        $this->assertNull(MemberModel::query()->find($member->id));
        $this->assertNotNull(MemberModel::everyRecord()->find($member->id));

        $copy = $this->app->make(MemberPersonalDataSource::class)->exportFor(PersonalDataSubject::forAccount((string) $account->id));
        $this->assertStringContainsString('Lucía', (string) json_encode($copy->data, JSON_UNESCAPED_UNICODE));
    }

    /**
     * The two sentences about a blocked record say the same: it still counts, without the name
     */
    public function test_both_sentences_say_what_a_blocked_record_is_still_used_for(): void
    {
        $this->assertStringContainsString('aunque sigue contando, sin su nombre, en esas cifras y en las cuentas de la asociación', $this->policyPieces()->uses[0]->data);
        $this->assertStringContainsString('salvo, sin su nombre, en las cifras y las cuentas de la asociación', $this->policyPieces()->retention[0]->text);
    }

    /**
     * «su ficha se mantiene y solo se separa de su cuenta»
     */
    public function test_a_member_who_closes_the_account_keeps_the_record(): void
    {
        $account = UserModel::factory()->create();
        $member = $this->memberWith(['user_id' => $account->id]);

        $this->app->make(MemberPersonalDataSource::class)->eraseFor(PersonalDataSubject::forAccount((string) $account->id));

        $kept = $this->stored($member);
        $this->assertSame(['Lucía', 'active', null], [$kept->first_name, $kept->status->value, $kept->user_id]);
    }

    /**
     * The core's sentence says what is left when the period ends, and it is what is left
     */
    public function test_an_anonymized_record_leaves_what_the_policy_says(): void
    {
        $this->assertStringContainsString('quedan el número y el tipo de socio, las fechas de alta y baja, los periodos y las cuotas', (string) __('legal.retention.former_members_on'));

        $member = $this->memberWith(['status' => 'inactive', 'left_on' => '2020-02-01']);
        $period = $this->periodOf($member, fee: ['transaction_reference' => 'Bizum de Lucía']);
        $this->app->make(FormerMemberAnonymizer::class)->anonymize($member);

        $left = $this->stored($member);
        $this->assertSame([$member->member_number, 'regular', '2020-02-01'], [$left->member_number, $left->member_type->value, $left->left_on?->toDateString()]);
        $this->assertSame([null, null, null, null, null], [$left->email, $left->phone, $left->birth_date, $left->address, $left->notes]);
        $this->assertStringNotContainsString('Lucía', $left->full_name);
        $this->assertDatabaseHas('memberships_fees', ['membership_id' => $period->id, 'notes' => null, 'transaction_reference' => null]);
    }
}
