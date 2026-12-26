<?php

declare(strict_types=1);

namespace Modules\Memberships\Infrastructure\Legal;

use App\Application\Legal\Contracts\AbstractPrivacyPolicyPieces;
use App\Application\Legal\DTOs\PolicyCategoryDTO;
use App\Application\Legal\DTOs\PolicyLineDTO;
use App\Application\Legal\DTOs\PolicyListItemDTO;
use App\Application\Legal\DTOs\PolicyUseDTO;
use App\Domain\Legal\Enums\PolicyListSlot;
use App\Domain\PersonalData\PersonalDataLegalBasis;

/**
 * What the privacy policy says about the members of the association (memberships#162). In Spanish and written here, as the policy is
 * only put together in Spanish. It has no dependencies: the core also asks for it while the module is off.
 *
 * No period is written here: the one for former members is the association's, and the core fills it in or
 * says that it is switched off. Whoever changes what a record keeps, who sees it or what is left of it goes
 * over these texts too.
 */
final class MembershipsPolicyPieces extends AbstractPrivacyPolicyPieces
{
    public function uses(): array
    {
        return [
            new PolicyUseDTO(
                key: 'memberships.record',
                title: 'Socios',
                data: 'Su ficha de socio (número de socio, nombre, apellidos, correo, teléfono, dirección, fecha de nacimiento, tipo de socio, estado, fechas de alta y baja, y los periodos y las cuotas, con la forma, la fecha y la referencia del pago y sus notas) y las notas internas de la asociación sobre su ficha, para gestionar su pertenencia a la asociación. Si tiene cuenta en la web, la unimos a su ficha para reconocerle como socio y enseñarle sus cuotas. De las fichas salen también cifras, como cuántos socios hay o de qué edades, que no nombran a nadie. Cuando deja de ser socio, la ficha se bloquea: deja de aparecer y de usarse, aunque sigue contando, sin su nombre, en esas cifras y en las cuentas de la asociación, y solo puede consultarla la persona autorizada de la asociación, para ponerla a disposición de jueces y tribunales, del Ministerio Fiscal o de las administraciones públicas competentes para exigir posibles responsabilidades derivadas del tratamiento, y usted, si pide una copia de sus datos. Si vuelve a hacerse socio, se recupera, siempre que no se haya anonimizado. Si usted lo pide, la asociación puede anonimizarla antes de que termine el plazo.',
                legalBasis: 'Ejecución de la relación asociativa (art. 6.1.b RGPD) y cumplimiento de obligaciones legales, como llevar la relación de socios (art. 6.1.c RGPD y art. 14 de la Ley Orgánica 1/2002).',
                legalBases: [PersonalDataLegalBasis::Contract, PersonalDataLegalBasis::LegalObligation],
                mandatory: 'El nombre y los apellidos, sí. Sin ellos no podemos darle de alta como socio. Los datos de contacto y la fecha de nacimiento son opcionales.',
                retention: 'La indicada en el apartado {{apartado_plazos}}.',
            ),
        ];
    }

    public function categories(): array
    {
        return [
            new PolicyCategoryDTO('Datos de socios', 'Número de socio, teléfono, dirección postal, fecha de nacimiento, tipo de socio, estado, fechas de alta y baja, y cuotas.'),
        ];
    }

    public function retention(): array
    {
        return [
            new PolicyLineDTO('<strong>Datos de socios:</strong> Durante la vigencia de la relación asociativa. Al dejar de ser socio, la ficha se bloquea (art. 32 LOPDGDD): deja de aparecer y de usarse, salvo, sin su nombre, en las cifras y las cuentas de la asociación, y solo puede consultarla la persona autorizada. Usted también puede verla si pide una copia de sus datos. Conservación tras dejar de ser socio: {{plazo_socios}}.'),
        ];
    }

    public function leaving(): array
    {
        return [
            new PolicyLineDTO('Si ya no es socio, su ficha sigue bloqueada hasta que termine el plazo del apartado {{apartado_plazos}}.', order: 10),
            new PolicyLineDTO('Si sigue siendo socio, su ficha se mantiene y solo se separa de su cuenta.', order: 20),
            new PolicyLineDTO('Darse de baja de la cuenta no es la baja como socio: para eso, escriba a la asociación.', order: 30),
        ];
    }

    public function listItems(): array
    {
        return [
            new PolicyListItemDTO(PolicyListSlot::Notes, 'su ficha de socio'),
            new PolicyListItemDTO(PolicyListSlot::MandatoryNotices, 'cuotas'),
        ];
    }
}
