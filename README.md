# Módulo de gestión de socios (GuildForge)

Módulo para GuildForge que gestiona los socios de la asociación, sus cuotas (periodos de membresía) y las tarifas por tipo de socio.

## Características

- **Socios**: alta, edición y baja con datos personales, de contacto, tipo, estado y usuario vinculado.
- **Bloqueo de las bajas** (art. 32 LOPDGDD): una ficha inactiva, expulsada, borrada o anonimizada queda bloqueada. La regla vive solo en el alcance global `WithoutBlockedMembers`, que se aplica a fichas, cuotas y pagos, así que una consulta nueva no las ve si no las pide con `withBlocked()` (o `MemberModel::everyRecord()`, que añade las borradas). En el panel las ve, solo para leer, quien tiene `members.view_blocked`, y vuelven con **Reactivar** o **Restaurar**. Suspender no es una baja.
  - Las piden a propósito: la numeración y los duplicados de la importación, las cuentas ya vinculadas, la revisión de roles, la caducidad diaria de cuotas, los cobros, los datos personales y los años que hay que volver a publicar.
  - La fecha de baja (`left_on`) se guarda con el estado y se vacía al volver. Una baja anterior a esa columna cuenta desde lo más tardío entre el borrado (o, si no está borrada, la última modificación de la ficha) y el final de su última cuota no cancelada (`MemberModel::retentionCountsFrom()`), que puede ser un día futuro. La fecha de baja que se enseña y se guarda nunca lo es: mientras ese día no llega, es hoy (`MemberModel::leftOn()`).
  - **Fecha estimada** (`MemberModel::isLeavingDayEstimated()`, y `onlyEstimatedLeavingDays()` en la base de datos): la de una ficha bloqueada sin `left_on`, o con `left_by`. Se dice que es estimada en la tabla de socios, en la ficha y en la copia de datos de la persona (`left_on_is_estimated`). El filtro **Fichas bloqueadas** las encuentra con **Solo con la fecha de baja estimada**, menos las anonimizadas, que ya no se pueden corregir. Las que guardaron las versiones 2.22.0 a 2.23.1 no se distinguen de una real, así que ni se marcan ni salen en el filtro (ver **Baja sin fecha**).
  - **Corregir la fecha de baja** (`LeavingDayCorrector`, desde la lista y desde la ficha): guarda la fecha real sin reactivar a la persona. No cambia su estado, así que su cuenta no recupera el rol ni sale ningún aviso. Pide lo mismo que **Reactivar** (`members.update` y `members.view_blocked`), porque reactivar y volver a dar de baja ya permitía poner otra fecha. Solo para fichas inactivas o expulsadas: una borrada hay que restaurarla antes, y una anonimizada ya no se puede corregir.
    - Los límites son los del formulario (`LeavingDayRule`, y `LeavingDayFields` para los campos): ni anterior al alta ni futura. Si con esa fecha la siguiente pasada de la tarea de la noche anonimizaría la ficha, o el plazo no se puede leer, hay que marcar una casilla. La tarea corre a las 00:00 de la zona de visualización, así que un plazo que termina mañana también cuenta (`FormerMemberRetention::mayEndByNextRun()`, la misma regla en el formulario).
    - Todo se comprueba otra vez en el servidor con la fila bloqueada y releída. Si mientras tanto alguien la ha reactivado, borrado, vaciado o corregido, no se guarda nada y se dice. No hace nada al impersonar en modo de solo mirar, y en el registro solo quedan ids.
    - La fecha que se guarda aquí siempre es la real (`MemberModel::correctLeavingDay()`), aunque coincida con la estimada. El diálogo no la trae rellena cuando es estimada, para que nadie la dé por buena sin querer.
    - Una fecha solo pasa de estimada a real, nunca al revés.
- **Datos personales (contrato del core)**: la fuente `memberships.member` exporta la ficha, las cuotas y los pagos de una persona, bloqueada incluida, y responde a su borrado con `RetainedByLaw` (LO 1/2002, art. 14, y contabilidad), sin fecha de fin (`retainedIndefinitely()`) mientras el plazo de los exsocios esté desactivado. A quien sigue siendo socio se le dice "al menos hasta" (`retainedAtLeastUntil()`), porque la fecha se cuenta como si se diera de baja ese día. Cerrar la cuenta de la web nunca da de baja como socio: una ficha activa o suspendida solo pierde el vínculo con la cuenta, tenga la cuota como la tenga. La de quien ya era baja conserva su fecha y se anonimiza si el plazo ha terminado. Se busca por la cuenta y, solo si no tiene ficha vinculada, por su email verificado. Si el email coincide con varias fichas, o con una marcada como de uso compartido, o (en una petición hecha solo con un email) con la de una cuenta que no tiene verificado ese email, no se exporta ni se toca ninguna. La respuesta es `needsReview()` al exportar y al borrar: la persona recibe un motivo neutro y quien atiende la petición, una nota aparte con lo que se ha encontrado y qué hacer en cada caso, sin nombres ni emails. Queda un aviso en el registro, sin el email.
  - **Email de uso compartido** (`memberships_members.email_is_shared`): se marca sola en las fichas que quedan, bloqueadas y borradas incluidas, cuando otra con el mismo email se borra, se anonimiza o cambia de email (`SharedAddresses`, desde los eventos de `MemberModel` y desde `FormerMemberAnonymizer`, que guarda sin ellos). También en una ficha que pierde su cuenta (al borrar los datos o la cuenta, al desvincularla o al cambiarla por otra) si su email no es el que esa cuenta tenía verificado, y a mano, en la ficha. En una ficha bloqueada, que no se puede editar, se pone y se quita con una acción (`SharedAddressActions`, con `members.update` y `members.view_blocked`). Solo una persona la quita. Ponerla o quitarla a mano deja una línea `info` en el registro, con `actor_id` y `member_id`. Marcar no toca `updated_at`, del que puede salir la fecha de baja. Una ficha vinculada a la cuenta de quien pide es suya, con marca o sin ella.
- **Plazo de conservación**: `memberships:anonymize-former-members`, cada día, anonimiza las fichas cuya baja supera el plazo de exsocios de la página **Privacidad** del core (`RetentionPolicyInterface::period(RetentionPeriodKey::FormerMembers)`), salvo las que tengan una cuota activa o pendiente sin terminar. Queda «Socio/a nº X» con su tipo, fechas, cuotas e importes, sin notas ni referencias de pago. Si el plazo no se puede leer, no anonimiza ninguna y termina con error. Si está desactivado (`null`), tampoco, y termina bien: `FormerMemberRetention` nunca confunde las dos cosas. `endsForRecord()` da el único día que se usa en la ficha, la copia de datos, el borrado de la cuenta y la tarea: el fin del plazo contado desde la baja o, si es posterior, el día siguiente al fin de la última cuota activa o pendiente. Encima de la lista de socios, un aviso (`FormerMembersNotice`) dice que las fichas de baja no salen en ella y cuánto se conservan.
- **Vaciar una ficha de baja a mano** (`FormerMemberRecordEmptier`, permiso `members.anonymize`): lo mismo que la tarea de la noche en una sola ficha, cuando la persona lo pide y diga lo que diga el plazo. Se comprueba otra vez con la fila bloqueada, se rechaza al impersonar en los dos modos y en el registro solo quedan ids.
- **Restaurar una ficha borrada** (`MemberRestorer`, desde la lista, en bloque y desde la ficha): con los mismos bloqueos y en el mismo orden que la tarea de la noche y que vaciar a mano, sobre la fila releída. Una ficha ya anonimizada se queda como está, con su día de baja, y se dice. En bloque se restauran solo las que estaban borradas al abrir la confirmación (`TellsWhyRecordStays::$restoringSeveral`, que el navegador no puede cambiar), nunca las que Filament encuentra al confirmar, y se dice cuántas no y por qué. Se pregunta a `MemberPolicy::restore()` por cada ficha y no hace nada al impersonar en modo de solo mirar.
- **Número de socio**: se genera al crear el socio, con el formato `YYYY-NNNN`.
- **Cuotas**: periodos con fecha de inicio y fin y estado (pendiente, activa, expirada, cancelada). La fecha de fin se calcula a partir del tipo de periodo.
- **Pagos**: lo que cada socio tiene que abonar por sus cuotas (importe y vencimiento) y su cobro (fecha, método y referencia). Pagado, pendiente o vencido desde el día siguiente al vencimiento.
- **Tarifas**: importe por tipo de socio y tipo de periodo, con fechas de validez y una sola tarifa por defecto para cada combinación (marcar otra le quita la marca a la anterior). Proponen el importe de los pagos, sin prorrateo.
- **Fichas abiertas a la vez**: la ficha de un socio o de una tarifa no guarda nada si otra persona la ha cambiado o borrado desde que se abrió, y lo dice (`RefusesStaleRecord`). Filament escribe todos los campos del formulario, así que un guardado viejo devolvería el estado o la cuenta vinculada de antes, y con ellos el rol de socio, o la marca de tarifa por defecto.
- **Expiración diaria**: un comando programado marca las cuotas caducadas, avisa por correo de las que están a punto de caducar y detecta pagos vencidos.
- **Rol de socio** (opcional): asigna el rol de socio del core al usuario vinculado mientras su ficha está activa y tiene una cuota activa en vigor o es de un tipo permanente.
- **Socios permanentes**: los tipos marcados (honorario por defecto) no necesitan cuota y quedan fuera de los avisos de caducidad y de las cuotas vencidas.
- **Widgets del dashboard**: estadísticas de socios, cuotas próximas a expirar y cuotas vencidas sin pagar.
- **Pestaña «Socio» de Ajustes de la cuenta**: la cuenta vinculada a una ficha ve su número de socio, tipo, estado y fecha de alta, la membresía en vigor (o la más reciente), las cuotas sin pagar con su vencimiento (las atrasadas marcadas y contadas en la pestaña) y el último pago. Solo lectura; las cuentas sin ficha no ven la pestaña.
- **Guías de ayuda**: guías del panel (categoría «Asociación» del core, con el core 3.104.0 o posterior) y del sitio (categoría «Socios y cuotas» del core, solo para cuentas vinculadas a una ficha, capacidad `memberships.has_member_record`) en `resources/knowledge/es/`, con el botón de ayuda en las páginas del panel del módulo.
- **Años como socio (contrato de actividad del core)**: la fuente `memberships.year` cuenta, para quien construya sobre ella (p. ej. logros), un hecho por cada año natural de la zona de visualización en que la cuenta vinculada a una ficha tuvo una cuota en vigor.
  - Una cuota cuenta si está activa o expirada, desde su primer día y nunca por delante de hoy. Una cuota que pasa a expirada deja de contar el día en que expiró (`expired_at`, que el comando diario pone después del fin y no cambia nada; expirarla a mano antes del fin sí recorta sus años); sin ese día (las filas anteriores), expiró al final de su periodo.
  - Una cuota cancelada no cuenta, aunque estuviera activa antes de cancelarse; las pendientes tampoco. Los pagos tampoco: la cuota se activa a mano, no por cobrar.
  - Un socio de un tipo permanente (honorario por defecto, ajuste del módulo) con la ficha activa cuenta además cada año natural desde el día de su alta, tenga o no cuotas. Al cambiar el ajuste de tipos permanentes se encola un trabajo que vuelve a comunicar, por lotes, los años de los socios activos de los tipos añadidos o quitados.
  - Solo se informa de las cuentas que muestran la insignia «Socio» en su perfil (`ProfileMembershipDisplayInterface`): una cuenta que no la muestra no tiene hechos ni historial, y los años de una cuenta se vuelven a publicar cuando eso puede haber cambiado (la insignia, la visibilidad del perfil, el nombre público o el rol de socio).
  - La insignia solo aparece para quien es socio ahora, así que un socio cuyo periodo caduca antes de que se active la renovación deja de informarse mientras no haya periodo en vigor, y quien deja de ser socio los pierde del todo. Es lo que dice el contrato: lo ya concedido por quien construye sobre estos años (los logros) es permanente, así que la persona no pierde nada.
  - Un sujeto por cuenta y año (`<id de la cuenta>:<año>`), aunque haya varias fichas o cuotas solapadas. Nunca se cuentan fichas sin cuenta ni bloqueadas.
  - Es un dato sensible: solo alimenta recuentos y `describe()` devuelve un título neutro («Socio en 2025») sin enlace, solo a la propia cuenta y a quien puede ver socios.
  - El módulo avisa al core al cambiar una cuota, al vincular, desvincular, borrar o restaurar una ficha y al cambiar su estado, tipo o fecha de alta. El comando diario `memberships:announce-years` avisa de los años que empezaron desde el último día anunciado (guardado en el ajuste `memberships_years_announced_until`), así que un día sin planificador se recupera en la siguiente ejecución.
- **Cuotas vigentes (contrato del core)**: el módulo ofrece a otros módulos, como el portal de transparencia, las tarifas en vigor a través del contrato de cuotas del core (`FeeScheduleProviderInterface`), sin que lean nada del módulo. Una por tipo de socio y tipo de periodo: la válida hoy con la fecha de inicio más reciente, que puede no ser la marcada **Por defecto** (la que propone el importe de los pagos, sin mirar la vigencia), con su nombre («Cuota de estudiante»), importe, moneda y periodicidad (el periodo rotativo se ofrece como doce meses desde el alta). Solo tarifas: nunca socios ni pagos. Una tarifa cuya moneda no sea un código de tres letras deja las cuotas sin mostrar (mejor ninguna que una lista incompleta); el formulario del panel ya solo acepta tres letras y las guarda en mayúsculas.
- **Cifra de socios (contrato del core)**: el módulo da al core la cifra de socios del libro (`AssociationMemberCountProviderInterface`), que es el registro legal e incluye a quien no tiene cuenta en la web. Cuenta, en una sola consulta, las fichas sin bloquear en estado **Activo** que son de un tipo permanente o tienen una cuota **Activa** cuyas fechas de inicio y fin incluyen el día de hoy (días naturales de la zona de visualización), cada ficha una vez aunque tenga varias cuotas. Solo la cifra, nunca quiénes son.
  - El rol de socio sigue la misma regla (`MembershipModel::scopeInForceOn()`): una cuota que sigue **Activa** pasado su último día, o que aún no ha empezado, ni da el rol ni cuenta en la cifra.
- **Historial de socios (contrato del core)**: el módulo dice qué cuentas de una lista eran socias un día y cuántos socios hubo en un periodo (inicio, altas, bajas, cierre y tramos de edad al cierre), con `AssociationMemberHistoryProviderInterface` (`MembersRegisterHistory`, y `MemberDays` para los días de cada ficha). Solo salen cifras y un sí, un no o un "no se sabe" por cuenta. Los nombres y los datos de contacto ni se leen, y la fecha de nacimiento se lee solo si se piden tramos de edad y no sale del módulo.
  - Los días son días naturales de la zona de visualización, y se mira cómo acaba cada uno. Quien causa baja un día ya no es socio ese día: el último que cuenta es el anterior.
  - Un día pasado se decide por las cuotas de la ficha, cortadas en la fecha de baja, nunca por el estado que tiene hoy. Se leen todas las fichas, también las bloqueadas, borradas y anonimizadas: quien se dio de baja sigue contando en los años en que fue socio. Una ficha de un tipo permanente cuenta desde su fecha de alta hasta el día antes de su baja, tenga o no cuotas.
  - Cuentan las cuotas activas y las expiradas, de su primer día al último, aunque la fecha de alta de la ficha sea posterior: mandan los periodos. Una expirada a mano antes de su fin cuenta solo hasta el día anterior. Una pendiente no cuenta porque nunca estuvo en vigor. Una cancelada tampoco, aunque hubiera estado activa: está anulada, igual que en los años como socio. Para cortar una cuota sin borrar los meses en que valió, se da de baja al socio o se expira la cuota.
  - Una persona es una ficha, tenga las cuotas que tenga, y cuentan también las que no tienen cuenta. Renovar tarde dentro del periodo no es ni baja ni alta. Si el hueco coge el fin de año, ese día no era socio, así que sale como baja en un año y como alta en el siguiente.
  - Una cuenta vinculada a varias fichas era socia si lo era alguna. Si ninguna lo dice y de una no se sabe, no se sabe. En las cifras cada ficha cuenta por separado, como en la de hoy. El vínculo es el de ahora: una cuenta desvinculada de su ficha consta como no socia.
  - **Suspensiones**: no guardan fechas. Quien está suspendido sigue perteneciendo a la asociación, así que cuenta como socio en los días pasados que cubren sus cuotas (o desde su alta, si es permanente). Hoy no cuenta en las cifras, igual que en la cifra de hoy. Por eso, en un periodo que se cierra hoy sale como baja, y deja de salir en cuanto el cierre es un día pasado.
    - Si se pregunta por su cuenta el día de hoy, la respuesta es "no se sabe", tenga o no una cuota en vigor, y nunca "no socio". El core da de baja las cuentas sin uso de quien hoy no es socio (desde la 3.124.0), y una persona suspendida no puede perder por eso su cuenta de la web. Quien está activo sin cuota en vigor, y quien es baja, sigue siendo "no socio".
  - **Cuentas sin uso**: hasta tener este historial, el core recibía "no se sabe" de todas las cuentas de un sitio con este módulo, así que su limpieza de cuentas sin uso no daba de baja a nadie. Con él, empieza a funcionar si el plazo está activado en la página **Privacidad**.
  - **Baja sin fecha**: las bajas anteriores a guardar `left_on` no la tienen, y de ellas solo se sabe que la persona ya no era socia el día en que se borró la ficha o, si no está borrada, el de su última modificación (`MemberModel::goneBy()`). Las cuotas que ya habían terminado ese día cuentan enteras. De la que estaba en curso no se sabe, desde su primer día hasta la víspera de ese día, ni tampoco de un socio de un tipo permanente, desde su alta. Si la ficha se borró cuando la persona aún era socia, el día del borrado es el de la baja y no hay nada desconocido.
    - `left_on` se rellena igualmente al volver a guardar, borrar o anonimizar una de esas fichas, porque de ella sale el plazo de conservación, pero con el último día posible. `left_by` guarda entonces el día en que ya constaba la baja, y solo tiene valor mientras `left_on` no es la fecha real. Así, lo desconocido lo sigue siendo desde esta versión.
    - Las versiones 2.22.0 a 2.23.1 ya guardaban ese último día posible en `left_on` sin decir que era una estimación. Esas fechas no se distinguen de una real, así que la persona consta como socia hasta entonces según sus cuotas, o desde su alta si es de un tipo permanente. La excepción son las fichas borradas cuando la persona aún era socia: manda el día del borrado, aunque `left_on` diga uno posterior.
    - Una sola ficha así basta para dejar sin cifras los periodos en que no se sabe si era socia: nunca se pone una fecha supuesta ni un 0.
    - Se arregla con **Corregir la fecha de baja**, en la ficha bloqueada o en la lista, sin reactivar a la persona. Una ficha borrada hay que restaurarla antes, y una anonimizada ya no se puede corregir: lo desconocido se queda así.
    - El filtro **Solo con la fecha de baja estimada** enseña todas las fechas estimadas que se pueden corregir, y las de fichas borradas, que antes hay que restaurar. También salen las que no dejan nada desconocido: una cuota que ya había terminado cuenta entera, y de una ficha borrada cuando la persona aún era socia se sabe el día.
  - Todo lo pasado va marcado como aproximado. No queda rastro de las suspensiones, de una baja anterior de quien después volvió, de los cambios de tipo de socio ni de qué tipos eran permanentes entonces: se usan los de ahora. Una ficha creada por error y borrada otro día cuenta hasta que se borró.
  - Hoy se decide con la misma regla que la cifra de socios, así que el cierre de un periodo que acaba hoy siempre coincide con ella. Si el libro no se puede leer, la excepción sube: nunca se responde 0 ni "no socio".
- **Cobros de cuotas (contrato del core)**: el módulo ofrece sus pagos cobrados a otros módulos, como la tesorería, con la fuente de cobros `memberships.fee` (`PaymentSourceInterface`), sin que lean nada del módulo.
  - Es un cobro cada pago marcado como pagado, en euros y de más de 0 €: importe en céntimos, día del cobro en la zona de visualización, forma de pago (una desconocida o vacía es «otra») y un concepto con los años de la cuota («Cuota 2027», «Cuota 2026–2027»), nunca de quién es.
  - Cada cambio se avisa al guardarse, venga del panel, de los servicios o de la importación: `recorded` cuando un pago empieza a ser un cobro; `changed` si cambia su importe, día, forma de pago o concepto (también al mover los años de la cuota); `withdrawn` cuando deja de serlo (borrado, desmarcado como pagado, a 0 € o en otra moneda).
  - El nombre del socio solo lo ve quien tiene `members.view_any`, con el enlace a su ficha si además puede abrirla (`members.update`); los demás ven «Cuota de socio». El de una ficha bloqueada, solo quien tiene además `members.view_blocked`. Nunca email, teléfono ni dirección.
  - Los pagos de un socio dado de baja, borrado o anonimizado siguen siendo cobros. Si la ficha se elimina del todo, sus pagos se van con ella sin avisar de una anulación: el dinero se cobró.
  - Una cuota con algún pago cobrado no se puede borrar: antes se borran sus pagos, y cada uno avisa.
  - Un diálogo del panel no guarda ni borra nada si otra persona ha cambiado el pago o la cuota desde que se abrió, y lo dice (`TellsWhetherItChanged`, `RefusesStaleDialogs`). Los de registrar y borrar un pago enseñan cuál es y cómo está al abrirse, porque la tabla de detrás puede ser más antigua. Borrar un pago que el diálogo ya enseña como cobrado sí anula el cobro.
- **Zonas horarias**: los instantes (alta, pagos, activación) se guardan en la zona de almacenamiento del sitio (UTC cuando el sitio lo usa) y se muestran en la zona de visualización (por defecto Europe/Madrid); las fechas de las cuotas, las tarifas y los vencimientos son días naturales de la zona de visualización, y la cuota de un socio dura hasta el final de su último día allí.

## Requisitos

- GuildForge core `^3.132` (textos de los módulos en la política de privacidad; grupo «Asociación» del menú del panel; almacenamiento de fechas en UTC y zona horaria de visualización; el rol de socio se elige en el core; base de conocimiento; campana de avisos; lector y escritor de hojas de cálculo para importar socios; contrato de actividad y visibilidad de la insignia «Socio»; contratos de cuotas vigentes, de cifra e historial de socios y de fuentes de cobros; plazo de los exsocios desactivable)
- PHP >= 8.5, Laravel >= 13, Filament 5

El core rechaza el módulo si no se cumplen (`module.json` → `requires`).

El comando de expiración lo lanza el planificador de Laravel, así que el servidor debe ejecutar `php artisan schedule:work` (o `schedule:run` cada minuto).

## Instalación

1. Descarga `memberships-X.Y.Z.zip` de la última release de `DavidMRGaona/guildforge-memberships` en GitHub.
2. En el panel, activa el modo mantenimiento (**Configuración del sitio** → pestaña **Mantenimiento**).
3. En **Módulos**, pulsa **Instalar / actualizar** y sube el ZIP.
4. Pulsa **Habilitar** en el módulo: la primera vez ejecuta sus migraciones y seeders.
5. Desactiva el modo mantenimiento.

Las versiones nuevas se aplican desde **Actualizaciones de módulos** (también con el modo mantenimiento activo) o con `php artisan module:update memberships`.

### En desarrollo

Con el repositorio clonado en `src/modules/memberships`:

    php artisan module:discover
    php artisan module:enable memberships

La pestaña de Ajustes de la cuenta es un componente Vue: en desarrollo lo sirve el Vite del core; para probar la build, `php artisan module:build memberships`.

## Configuración

Se configura en el panel, en **Sistema** → **Configuración** → **Socios** (el botón **Configuración** de **Módulos** → **Gestión de socios** lleva a la misma página, pero solo lo ve quien además puede entrar en **Módulos**). Solo la ve quien tiene el permiso `memberships:settings.manage`, para delegar estos ajustes (por ejemplo, a tesorería) sin hacer administrador a nadie; la cuenta también tiene que poder entrar en el panel. Tener solo `modules.configure` no basta. Los valores guardados ahí tienen prioridad sobre `config/memberships.php`, que solo aporta los valores por defecto. `config/settings.php` contiene los valores por defecto con los que se publica el módulo: no lo edites a mano.

| Opción | Descripción | Por defecto |
|--------|-------------|-------------|
| `default_period_type` | Tipo de periodo que propone el formulario de una cuota nueva | `calendar_year` |
| `academic_start_month` | Mes de inicio del año académico | `9` (septiembre) |
| `enable_role_assignment` | Asignar y retirar el rol de socio automáticamente | `false` |
| `permanent_member_types` | Tipos de socio permanentes: con la ficha activa tienen el rol sin cuota y no reciben avisos de caducidad ni de impago | `['honorary']` |
| `expiration_warning_days` | Días antes del fin de una cuota en que se envía el aviso | `30` |
| `send_expired_email` | Avisa al socio cuando su cuota pasa a expirada | `false` |
| `send_overdue_email` | Recuerda al socio, una vez al mes, cada pago vencido sin pagar | `false` |

### Política de privacidad

Lo que la política de privacidad del sitio dice de los socios está en `src/Infrastructure/Legal/MembershipsPolicyPieces.php` (contrato del core `docs/modules/privacy-policy-pieces.md`), solo en castellano y sin `lang/`. **Si cambia qué datos se guardan, cuánto tiempo o quién los ve, hay que repasar ese texto en el mismo cambio.** `tests/Feature/Legal/PrivacyPolicyPiecesTest.php` compara sus frases con lo que hace el código.

## Tipos de periodo

| Tipo | Valor | Fecha de fin |
|------|-------|--------------|
| Año natural | `calendar_year` | 31 de diciembre del año de inicio |
| Año académico | `academic_year` | Último día del mes anterior a `academic_start_month` (por ejemplo, 31 de agosto) |
| Rotativo | `rolling` | Un año después de la fecha de inicio, menos un día |

## Estados

Cuotas:

| Estado | Valor | Descripción |
|--------|-------|-------------|
| Pendiente | `pending` | Creada, todavía no activa |
| Activa | `active` | Vigente; al activarse se guarda `activated_at` |
| Expirada | `expired` | Fecha de fin superada (la marca el comando diario) o puesta a mano |
| Cancelada | `cancelled` | Cancelada a mano; se guarda `cancelled_at` |

Socios (estado de la ficha): activo (`active`), inactivo (`inactive`, ha dejado la asociación), suspendido (`suspended`, sigue siendo socio) y expulsado (`expelled`). Solo una ficha activa da el rol de socio. Inactivo y expulsado bloquean la ficha.

Tipos de socio: regular (`regular`), estudiante (`student`), senior (`senior`), honorario (`honorary`) y fundador (`founder`).

Métodos de pago: efectivo (`cash`), transferencia (`bank_transfer`), tarjeta (`card`) y otro (`other`).

## Comando de expiración

El módulo programa `memberships:process-expired` cada día a medianoche. El comando:

1. Marca como expiradas las cuotas activas cuya fecha de fin ya ha pasado, también las de los socios permanentes (su rol no depende de ellas).
2. Con `enable_role_assignment`, da el rol de socio a las cuentas cuya cuota ya activa empieza ese día (o en los siete anteriores, por si se perdió alguna noche). Nunca lo retira.
3. Envía un correo al socio (al usuario vinculado o, si no tiene, al email del socio) cuando a una cuota activa le quedan `expiration_warning_days` días o menos. El aviso se envía una sola vez por cuota y fecha de caducidad (aunque la ventana cruce el 1 de enero) y queda anotado en sus notas como `[EXPIRING_NOTIFIED:AAAA-MM-DD]`, con la fecha de caducidad; al renovar, la nueva fecha vuelve a avisar. Las marcas antiguas por año se siguen respetando. Los socios permanentes no reciben este aviso.
4. Dispara `FeePaymentOverdue` una vez al mes por cada pago vencido sin pagar (anotado como `[OVERDUE_NOTIFIED:AAAA-MM]`), salvo los de socios permanentes. Con `send_overdue_email` activado, el socio recibe un recordatorio con el importe y los días de retraso; no se envía a socios que no estén activos ni por cuotas canceladas.

Para lanzarlo a mano:

    php artisan memberships:process-expired

## Rol de socio

El rol de socio no se configura en el módulo: es el que se elige en el core, en **Configuración del sitio** → **Autenticación** (por defecto `socio`). `member` es el rol de cualquier usuario registrado y el módulo nunca lo asigna ni lo retira, como tampoco `admin` ni `editor`.

Con `enable_role_assignment` activado, el usuario vinculado a un socio tiene el rol de socio si alguna de sus fichas (sin borrar) cumple a la vez:

- la ficha está activa (inactivo, suspendido y expulsado no dan el rol), y
- el socio tiene una cuota activa en vigor hoy (de su fecha de inicio a la de fin, incluidas) o es de un tipo permanente (`permanent_member_types`).

El módulo vuelve a comprobarlo en la base de datos y asigna o retira el rol en cuanto cambia algo que lo afecta, desde el panel o desde los servicios del módulo:

- Una cuota se crea, cambia de estado (activa, expirada por el comando diario o a mano, cancelada, pendiente), se borra o pasa a otro socio.
- Llega el primer día de una cuota que ya estaba activa: lo revisa el comando diario, que también recupera hasta siete noches perdidas.
- La ficha cambia de estado o de tipo, se crea, se borra (también definitivamente) o se restaura. Suspender o expulsar retira el rol aunque haya una cuota activa; reactivar la ficha lo devuelve si cumple lo demás.
- La ficha cambia de usuario vinculado o se desvincula: se revisan el usuario anterior y el nuevo.

Un usuario con varias fichas conserva el rol mientras una de ellas cumpla (por ejemplo, una activa con cuota y otra suspendida). Los socios sin usuario vinculado no reciben ningún rol. Los cambios de rol se aplican al momento.

Si el ajuste del core no se puede usar (contiene un rol base) o el rol elegido no existe, el módulo no cambia ningún rol y deja un aviso en el log.

Retirar el rol no distingue cómo se asignó: si un administrador dio el rol de socio a mano a un usuario vinculado a una ficha que no cumple, el siguiente cambio en esa ficha o `memberships:sync-roles` se lo quitan.

### Sincronizar los roles

    php artisan memberships:sync-roles
    php artisan memberships:sync-roles --dry-run

Revisa todos los usuarios vinculados a una ficha (también a fichas borradas), asigna el rol a los que cumplen y lo retira a los demás; los usuarios sin ficha vinculada no se tocan. Termina con «N usuarios revisados, A con rol añadido, R con rol retirado». Es idempotente: una segunda ejecución no cambia nada. Con `--dry-run` solo cuenta lo que haría, sin escribir. No hace nada (y lo indica) mientras `enable_role_assignment` esté desactivado o el rol de socio del core no se pueda usar.

Ejecútalo:

- al activar `enable_role_assignment`: las cuotas y fichas que ya existían no dan el rol por sí solas;
- tras cambiar `permanent_member_types`: el cambio de ajuste no revisa los roles;
- tras actualizar desde una versión que usaba `member_role_name`.

Al desactivar `enable_role_assignment`, el módulo deja de asignar y retirar el rol, pero no quita los roles ya asignados: retíralos desde el editor de roles si hace falta.

Cambiar el rol de socio en el core no retira el anterior a quien ya lo tenía, y `memberships:sync-roles` tampoco lo hace: solo gestiona el rol configurado en ese momento. Retira el anterior desde el editor de roles y ejecuta el comando para asignar el nuevo.

## Importar socios

`MemberImportServiceInterface` da de alta socios a partir de filas ya leídas de una hoja de cálculo (`MemberImportRowDTO`: número de fila y mapa `cabecera → texto`), así que no depende de cómo se lee el fichero. Cada fila es un socio con, si se indica, su periodo actual y la cuota de ese periodo.

- `preview()` dice qué pasaría con cada fila sin escribir nada: `new`, `duplicate` (con el motivo: número o email) o `invalid` (con los mensajes por columna), el número de socio que recibiría y, con `linkByEmail`, la cuenta con la que se vincularía.
- `import()` vuelve a comprobarlo todo y crea las filas nuevas en una sola transacción. No crea nada si no hay ninguna fila nueva, si alguna no es válida, si hay dos cabeceras para la misma columna o si hay más de 1000 filas. Solo corre una importación a la vez: mientras hay otra, devuelve un resultado `busy` que pide reintentar. Si la base de datos rechaza una escritura, lanza `MemberImportFailedException`, que no lleva la consulta ni sus valores, y no queda nada creado.

Reglas:

- **Columnas**: las cabeceras son las de `import.columns` en las traducciones (o su código), sin distinguir mayúsculas, tildes ni espacios de más. Solo `Nombre` y `Apellidos` son obligatorias; las desconocidas se ignoran y se avisan.
- **Valores**: tipos de socio, tipos de periodo y formas de pago por su nombre o su código; fechas `dd/mm/aaaa` o `aaaa-mm-dd`; importes `25`, `25,00` o `25.00`, nunca negativos.
- **Duplicados**: una fila cuyo número o email (sin distinguir mayúsculas) ya tiene un socio, también uno de baja o borrado, se salta; nunca se actualiza un socio. Dos filas del mismo fichero con el mismo número o email son las dos inválidas, también cuando una de ellas se salta por duplicada. Importar dos veces el mismo fichero no duplica nada.
- **Número de socio**: si viene con el formato `AAAA-NNNN` se respeta; si no viene, se genera con el año de la fecha de alta, después de los que ya existen y sin chocar con los que da el propio fichero.
- **Periodo**: sin columnas de periodo, el socio entra sin periodo. Las fechas que vienen se guardan tal cual, porque son las reales del socio (a diferencia de `MembershipService::create()`, que lleva el inicio al del tipo de periodo). Con inicio y fin pero sin tipo, el tipo es aquel con el que encajan las fechas (si encajan varios, el predeterminado del módulo, o si no, año natural, académico y rotativo por ese orden); si no encaja ninguno, la fila pide el tipo. Si falta el inicio o el fin, se deduce del tipo (el predeterminado si no se indica). Queda `expired` si su fin ya pasó y `active` si no.
- **Cuota**: necesita periodo. Su moneda es la de la tarifa por defecto del tipo de socio y periodo, como propone el panel, o euros si no hay ninguna. Vence el primer día del periodo si no se indica otra fecha; la forma de pago y la referencia necesitan la fecha de pago. Si la moneda de esa tarifa no es un código de tres letras, la fila da error y no se importa nada.
- **Cuentas**: solo con `linkByEmail` y solo con la única cuenta con ese email (sin distinguir mayúsculas, contando las desactivadas), si está activa, sin anonimizar, con el email verificado y sin socio vinculado. Si hay dudas, la fila entra sin vincular. Tampoco se vincula si la cuenta tiene ya el rol de socio y esta ficha se lo quitaría (sin periodo en curso ni tipo permanente, con la asignación del rol activada); el informe lo explica (`would_remove_association_role`). La cuenta se vincula al final, cuando ya existen el periodo y la cuota, así que el sincronizador de siempre decide el rol una sola vez con el estado final.
- No se envía ningún correo: las cuotas vencidas las detecta después el comando diario. El log solo guarda recuentos, nunca datos de las filas.

## Panel de administración

En el grupo **Asociación**:

- **Socios**: listado y ficha del socio; en la ficha, la pestaña **Cuotas** permite crear, editar y borrar sus cuotas, y la pestaña **Pagos** añadir pagos, registrar cobros, corregirlos y borrarlos (con doble confirmación).
- **Tarifas** (debajo de **Socios**): importe por tipo de socio y periodo.
- **Importar socios** (cabecera de la lista de socios, con `members.import`): sube un `.csv` o `.xlsx` de 2 MB y 1000 filas como mucho, muestra la vista previa del servicio (socios nuevos, duplicados con su motivo, filas con errores por columna y cuentas que se vincularían o por qué no) y solo deja importar cuando `canImport()` lo permite. La casilla **Vincular por email con cuentas verificadas** empieza desmarcada. Al importar se lee el fichero otra vez y el servicio lo vuelve a comprobar todo; «ocupado» y `MemberImportFailedException` salen como notificación. El fichero subido (y el que Livewire guarda a su lado) se borra al importar y cuando la confirmación no pasa la validación; el de un diálogo cerrado sin importar lo borra Livewire en una subida posterior, cuando ya tiene más de un día. Sin `members.import` no se lee el fichero ni se calcula la vista previa, aunque se monte el diálogo a mano. En una impersonación simulada, el log añade `impersonator_id` y `simulated`. El log del panel guarda `actor_id` y los recuentos, nunca datos de las filas. **Descargar la plantilla** da un `.xlsx` con todas las columnas y una fila de ejemplo, hecho con el escritor del core. Una impersonación de solo lectura no puede importar.

El panel no tiene todavía pantallas para registrar pagos.

## Widgets del dashboard

Solo los ven los usuarios que pueden ver el listado de socios (`memberships:members.view_any`). Se activan, ordenan y limitan en **Panel de control** (configuración del panel).

- **Estadísticas**: total de socios, socios activos, socios con cuota activa y pagos pendientes (sin contar los de socios permanentes).
- **Cuotas próximas a expirar**: cuotas activas que terminan en los próximos 30 días, salvo las de socios permanentes.
- **Cuotas vencidas sin pagar**: pagos con fecha de vencimiento pasada y sin pagar, salvo los de socios permanentes.

## Permisos

Los permisos llevan el prefijo `memberships:` y se asignan a los roles en el editor de roles del panel. Los administradores tienen todos. Ninguno se propone a `editor`, que es el rol de contenido: se dan a los roles de función que cree la asociación (por ejemplo, tesorería o secretaría).

| Permiso | Descripción | Rol por defecto |
|---------|-------------|-----------------|
| `members.view_any` | Ver listado de socios | — |
| `members.view` | Ver socio | — |
| `members.create` | Crear socio | — |
| `members.update` | Editar socio | — |
| `members.delete` | Eliminar socio | — |
| `members.view_blocked` | Ver las fichas bloqueadas (con `members.view_any`) y, con `members.update`, reactivarlas y corregir su fecha de baja | — |
| `members.anonymize` | Vaciar una ficha de baja antes de que termine su plazo (con `members.view_any` y `members.view_blocked`) | — |
| `members.import` | Importar socios desde un `.csv` o `.xlsx`, con su cuota actual, y vincularlos por email con sus cuentas | — |
| `fee_structures.view_any` | Ver listado de tarifas | — |
| `fee_structures.view` | Ver tarifa | — |
| `fee_structures.create` | Crear tarifa | — |
| `fee_structures.update` | Editar tarifa | — |
| `fee_structures.delete` | Eliminar tarifa | — |
| `fees.view_any` | Ver los pagos de los socios (pestaña **Pagos**) | — |
| `fees.manage` | Gestionar los pagos: añadirlos, registrar cobros, corregirlos y borrarlos | — |
| `settings.manage` | Gestionar la configuración del módulo. Incluye la asignación automática del rol de socio y los tipos permanentes, así que decide quién recibe el rol de socio | — |

## Eventos

| Evento | Cuándo se dispara |
|--------|-------------------|
| `MembershipActivated` | Al crear una cuota activa o pasarla a activa |
| `MembershipDeactivated` | Cuando una cuota activa deja de estarlo (cambio de estado, borrado o cambio de socio) |
| `MembershipExpired` | Al pasar una cuota a expirada, también las de socios permanentes |
| `MembershipExpiring` | Cuando el comando diario envía el aviso de expiración (nunca para socios permanentes) |
| `FeePaymentOverdue` | Cuando el comando diario detecta un pago vencido (nunca para socios permanentes) |

Con `send_expired_email` activado, `MembershipExpired` envía un correo al socio salvo que sea de un tipo permanente, no esté activo o ya tenga una cuota vigente o pendiente que termine hoy o después (ya ha renovado). Los dos avisos están desactivados por defecto; los correos del módulo enlazan con la pestaña «Socio» de Ajustes de la cuenta cuando van a una cuenta, y con «Nosotros» cuando van al email de la ficha (`Notifications/Concerns/LinksToMemberSituation`).

Los tres correos (`memberships.membership_expiring`, `memberships.membership_expired` y `memberships.payment_overdue`) se pueden adaptar desde **Sistema → Configuración → Contenido de los correos** (memberships#113, core ≥ 3.110): asunto, el texto de la asociación en lugar de la frase «ponte en contacto con la asociación», la despedida (que ocupa el sitio del `salutation` del correo), el botón principal y hasta dos botones más. Las líneas con datos (fechas, días, importe) se quedan fijas. Marcadores: `name` y `situation_url` (enlace: pestaña «Socio» con cuenta, «Nosotros» sin ella) en los tres; `end_date` y `days_left` en el aviso de expiración; `end_date` en el de membresía expirada; `amount`, `due_date` y `days_overdue` en el de cuota atrasada. Una personalización vale para el socio con cuenta y para el que solo tiene email (variantes `account` y `address` de la vista previa). Sin personalizar, cada correo sale igual que antes (`Notifications/EditableMails`, `Notifications/Concerns/UsesEditableContent`).

Los avisos de expiración, de cuota caducada y de pago vencido también aparecen en la campana de la web cuando el socio tiene cuenta vinculada (categorías `memberships.expiry-notices` y `memberships.fees` con `site: true`). La campana enlaza con la pestaña «Socio» de Ajustes de la cuenta (`?tab=memberships`), y no se guarda nada para un socio sin cuenta: le llega solo el correo. Requiere core ≥ 3.58.

Las demás clases de `src/Domain/Events` (`MemberCreated`, `MemberStatusChanged`, `MembershipCreated`, `MembershipCancelled`, `FeePaymentRecorded`) no se disparan todavía.

## Estructura del módulo

```
src/modules/memberships/
├── config/
│   ├── memberships.php          # Valores por defecto
│   ├── module.php
│   └── settings.php             # Valores por defecto del formulario del panel
├── database/migrations/
├── lang/{es,en}/                # memberships.php, notifications.php
├── resources/
│   ├── css/module.css           # Utilidades Tailwind de los componentes del módulo
│   ├── js/                      # Pestaña «Socio» de Ajustes de la cuenta, locales y tipos
│   └── knowledge/es/            # Guías de ayuda
├── routes/                      # api.php y web.php (vacíos)
├── src/
│   ├── Application/             # DTOs e interfaces de servicios
│   ├── Console/Commands/        # memberships:process-expired, memberships:sync-roles, memberships:anonymize-former-members
│   ├── Domain/                  # Entidades, value objects, enums, eventos
│   ├── Filament/                # Resources, relation manager, widgets, formulario de configuración
│   ├── Infrastructure/          # Modelos, observers (rol de socio), repositorios, servicios (situación del socio para Ajustes de la cuenta)
│   ├── Listeners/               # Aviso de expiración
│   ├── Notifications/
│   └── Policies/
└── tests/
    ├── Unit/
    ├── Integration/
    ├── Feature/
    └── js/                      # Vitest de la pestaña de Ajustes de la cuenta
```

## Tests

Desde `src/` (o dentro del contenedor `guildforge_app`):

    vendor/bin/phpunit -c modules/memberships/phpunit.xml
    vendor/bin/phpunit -c modules/memberships/phpunit.xml --testsuite=Unit

`php artisan test` no ejecuta los tests de los módulos.

## Publicar una versión

1. Sube `version` en `module.json`.
2. Crea y empuja la etiqueta `vX.Y.Z` (debe coincidir con `version`).
3. El workflow `release.yml` ejecuta los tests contra el core (`main`, o la variable `GUILDFORGE_HOST_REF`) y publica `memberships-X.Y.Z.zip` con su `.sha256` en la release.
