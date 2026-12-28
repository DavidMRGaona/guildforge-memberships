---
id: memberships.panel.manage-members
title: Dar de alta y editar socios
summary: Crea la ficha de un socio o impórtalos desde una hoja de cálculo, vincúlala a su cuenta de la web, cambia su estado o dala de baja.
category: association
audience: panel
order: 20
keywords: [importar, importar socios, carga masiva, csv, xlsx, excel, hoja de cálculo, plantilla, alta, dar de alta, nuevo socio, crear socio, añadir socio, inscribir socio, ficha, editar socio, datos del socio, vincular, usuario vinculado, cuenta, baja, dar de baja, suspender, expulsar, borrar socio, eliminar socio, exsocio, antiguo socio, ficha bloqueada, bloqueo, reactivar, restaurar, anonimizar, vaciar ficha, borrar datos, derecho de supresión, plazo de conservación, fecha de baja, corregir la fecha de baja, fecha estimada, baja sin fecha, número de socio, buscar socio, email compartido, mismo email, familia, menor, menores, padre, madre, descargar mis datos, copia de datos]
related: [memberships.panel.memberships, memberships.panel.overview, memberships.panel.member-role, core.panel.manage-users]
conditions:
  permissions:
    any: ['memberships:members.create', 'memberships:members.update', 'memberships:members.import', 'memberships:members.view_blocked']
---
Cada persona asociada tiene una ficha de socio. Aquí se crea, se mantiene al día y se da de baja. Sus cuotas tienen su propia guía.

## Dar de alta un socio

1. En el menú lateral, abre **Asociación** y elige **Socios**.
2. Pulsa **Crear socio**.
3. En **Datos personales**, rellena **Nombre** y **Apellidos**, que son obligatorios, y si quieres la **Fecha de nacimiento**. Elige el **Tipo de socio** (empieza en **Regular**).
4. En **Datos de contacto**, rellena **Email**, **Teléfono** y **Dirección** si los tienes.
5. En **Estado y vinculación**, revisa el **Estado** (empieza en **Activo**) y la **Fecha de alta** (empieza en este momento).
6. Si la persona tiene cuenta en la web, búscala por su nombre en **Usuario vinculado**.
7. Pulsa **Crear**.

El socio recibe solo su **Número de socio**: el año del alta y el siguiente número libre de ese año, por ejemplo "2026-0001". No se puede cambiar. Al guardar vuelves a la lista de socios.

En **Notas** puedes guardar lo que la asociación necesite recordar. La persona puede leer estas notas si pide una copia de sus datos, igual que las de sus cuotas y pagos.

> [!TIP]
> Un socio nuevo todavía no tiene cuota. Ábrelo y crea la primera en la pestaña **Cuotas**.

## Vincular la ficha a una cuenta

**Usuario vinculado** une la ficha con una cuenta de la web. Sirve para dos cosas:

- Los correos del módulo sobre sus cuotas van al email de esa cuenta. Sin cuenta vinculada, van al **Email** de la ficha, si lo tiene.
- Si está activada la asignación automática, esa cuenta recibe el rol {{association_role}} mientras la ficha lo cumpla. Un socio sin cuenta vinculada no recibe ningún rol.

Al cambiar o quitar la cuenta vinculada, se revisa el rol de la cuenta anterior y el de la nueva.

## Cuando varias personas usan el mismo email

En una familia es normal que varias fichas tengan el mismo email, o que la de un menor tenga el de su padre o su madre. Quien usa ese email podría pedir en la web los datos de otra persona. Por eso, si alguien pide sus datos y solo se le puede reconocer por el email, no se entrega ni se cambia nada en estos casos:

- El email está en varias fichas, también si alguna está bloqueada.
- La ficha tiene marcada la casilla **Este email lo usan varias personas**, en **Datos de contacto**.
- La ficha está vinculada a la cuenta de otra persona, y esa cuenta no tiene verificado ese email. Es lo normal en un menor con cuenta propia y el email de su madre en la ficha.

A quien lo pide se le dice que escriba a la asociación, sin contarle que hay otras fichas. La ficha vinculada a su cuenta se le entrega siempre, esté marcada o no. La casilla tampoco cambia los correos ni el rol de socio.

La casilla se marca sola en dos casos:

- En las fichas que quedan cuando otra con el mismo email se borra, se anonimiza o cambia de email.
- En una ficha que pierde su cuenta vinculada, si el email de la ficha no es el que esa cuenta tenía verificado. Pasa al borrar la cuenta y al quitarla de **Usuario vinculado** o cambiarla por otra. Si el email es solo de esa persona, puedes desmarcarla.

Márcala tú si el email es de otra persona, aunque no esté en ninguna otra ficha. Al cambiar el email de una ficha, la casilla se queda como estaba. Desmárcala si el nuevo es solo de esa persona.

Una ficha bloqueada no se puede editar, así que en ella la casilla solo se puede leer. Para marcarla, elige **Este email lo usan varias personas** en el menú **⋯** de su fila o dentro de la ficha. Para quitarlo, elige **Este email es solo de esta persona**. Necesitas los permisos **Editar socio** y **Ver fichas bloqueadas**.

Si alguien te escribe porque no ha podido pedir sus datos:

1. Comprueba quién es y cuál es su ficha.
2. Si tiene cuenta en la web y la ficha es suya, elígela en **Usuario vinculado**. Ya puede volver a pedirlos.
3. Si ya ha borrado su cuenta y el email de su ficha no era el de la cuenta, comprueba que ese email es solo suyo y quita la marca. Si no lo es, atiende tú la petición.
4. Si no tiene cuenta, o si la ficha está bloqueada o es de un menor, atiende tú la petición.

Al buscar el email en **Datos personales**, una nota dice cuántas fichas hay y qué hacer en cada caso. Atender tú la petición es copiar a mano los datos de su ficha y, si pide que se borren y ya es baja, vaciarla como dice el apartado **Vaciar una ficha de baja**. Si tiene una cuota activa o pendiente, cancélala antes de dar de baja la ficha. Después ya no se puede cambiar sin reactivarla.

Si la ficha que queda es de otra persona, o ya la has atendido desde su cuenta, la página seguirá diciendo que falta revisarla. Antes de enviar la respuesta, quita de ella todo lo que dice que falta.

> [!IMPORTANT]
> Las fichas que ya compartían email antes de existir esta casilla están protegidas mientras sean varias, y se marcan solas cuando una deja de tenerlo. Si una ya se había quedado sola con el email, no está marcada. Tampoco lo está la de quien borró su cuenta antes. Revisa las de menores y las de familias en las que alguien cambió de email, también las bloqueadas, y márcalas a mano.

## Editar un socio

1. En la lista de socios, abre el menú **⋯** de su fila y pulsa **Editar**. Puedes buscarlo por número, nombre o email, y filtrar por **Tipo de socio** o **Estado**.
2. En la pestaña **Datos del socio**, cambia lo que necesites.
3. Pulsa **Guardar cambios**.

Cambiar el **Estado** o el **Tipo de socio** también revisa el rol de socio: **Suspendido**, **Expulsado** e **Inactivo** lo retiran aunque haya una cuota activa, y volver a **Activo** lo devuelve si se cumple lo demás. **Inactivo** y **Expulsado** son además la baja de la persona.

## Dar de baja a un socio

Una persona deja de ser socia de tres maneras: su ficha pasa a **Inactivo**, pasa a **Expulsado** o se borra. En los tres casos la ficha se bloquea, como pide la ley. **Suspendido** no es una baja: la persona sigue siendo socia y su ficha sigue a la vista.

1. Abre la ficha y, en **Estado**, elige **Inactivo** o **Expulsado**.
2. En **Fecha de baja**, indica el día en que dejó la asociación, que no puede ser anterior a su alta. Si la dejas vacía, se guarda la de hoy.
3. Pulsa **Guardar cambios** y confirma con **Dar de baja**.

Para borrarla, pulsa **Borrar** en el menú **⋯** de su fila o dentro de la ficha, y confirma. Desde la lista también puedes borrar varias a la vez.

Desde ese momento:

- La ficha sale de la lista, del buscador, de los filtros, del escritorio y de los correos. Solo la ve quien tiene el permiso **Ver fichas bloqueadas**.
- La cuenta vinculada pierde el rol {{association_role}}, salvo que otra ficha suya lo siga cumpliendo, y la pestaña **Socio** de sus ajustes.
- Sus pagos siguen contando en las cuentas de la asociación, sin su nombre para quien no puede ver fichas bloqueadas.
- Empieza a contar el plazo de conservación de los exsocios, que se elige en **Sistema**, **Configuración**, **Privacidad**. El plazo cuenta desde la fecha de baja, pero mientras tenga una cuota activa o pendiente sin terminar, la ficha no se anonimiza. Si el plazo está desactivado, la ficha se conserva sin fecha de fin.

Encima de la lista de socios, un aviso recuerda que las fichas de baja no salen en ella y cuánto se conservan. Quien puede verlas lee además cuántas hay.

> [!WARNING]
> Al terminar ese plazo, la ficha se anonimiza sola por la noche: queda como "Socio/a nº 2020-0001", sin nombre, contacto, fecha de nacimiento, dirección ni notas. Solo se conservan sus cuotas y sus importes. No se puede deshacer. Si indicas una fecha de baja tan antigua que el plazo ya ha terminado o termina esta noche, el formulario te pide confirmarlo con una casilla. También la pide cuando no se puede leer el plazo, por si ya ha terminado.

Una cuota caducada no da de baja a nadie. La baja la decide la asociación.

## Si alguien borra su cuenta de la web

Cerrar la cuenta nunca es la baja como socio, tampoco con la cuota caducada o sin ninguna. La ficha sigue como estaba, en **Activo** o **Suspendido**, y solo se queda sin cuenta vinculada. Si la persona quiere dejar también la asociación, tiene que pedirlo, y la baja la das tú en su ficha.

Una ficha que ya estaba bloqueada sigue igual, con su fecha de baja. Si su plazo ya ha terminado, se anonimiza al borrar la cuenta.

## Ver y reactivar una ficha bloqueada

Hacen falta los permisos **Ver listado de socios** y **Ver fichas bloqueadas**. La ley reserva estas fichas para atender a jueces, fiscales y administraciones, así que dáselo solo a quien lleve las bajas.

1. En la lista de socios, pulsa **Ver las fichas de baja** en el aviso de arriba. También puedes abrir los filtros y elegir en **Fichas bloqueadas** **Solo fichas bloqueadas**, **Solo con la fecha de baja estimada** o **Todas las fichas**.
2. **Ver ficha**, en el menú **⋯** de su fila, la abre solo para consultarla, con sus cuotas y pagos. Necesita también **Editar socio**. Bajo el título dice qué día perderá sus datos, o que no tiene fecha de fin. Ese día es el del fin del plazo, contado desde la baja. Si entonces tiene todavía una cuota activa o pendiente sin terminar, es el día siguiente al fin de esa cuota.
3. Si la persona vuelve a la asociación, pulsa **Reactivar**. Si la ficha estaba borrada, pulsa **Restaurar**, que necesita el permiso **Eliminar socio**.

La ficha vuelve a la lista con su número, sus cuotas y sus pagos, y la cuenta recupera el rol de socio si cumple lo demás. Una ficha borrada cuando ya estaba en **Inactivo** o **Expulsado** sigue bloqueada al restaurarla, hasta que la reactives. Una ficha anonimizada ya no se puede recuperar. Si restauras varias a la vez y alguna se ha anonimizado mientras tanto, se restauran las demás y un aviso dice cuántas no.

## Corregir la fecha de baja

Las bajas antiguas pueden tener una fecha estimada, porque entonces no se guardaba el día exacto. En la lista de fichas de baja pone "Estimada" bajo la fecha, y la ficha también lo dice. Mientras no pongas la real, la memoria de actividades puede salir sin cifras de socios en algunos años.

Hacen falta los permisos **Ver listado de socios**, **Ver fichas bloqueadas** y **Editar socio**.

1. En la lista de socios, abre los filtros y elige en **Fichas bloqueadas** **Solo con la fecha de baja estimada**. Si alguna está borrada, restáurala antes.
2. Elige **Corregir la fecha de baja** en el menú **⋯** de su fila, o dentro de la ficha.
3. Escribe en **Fecha de baja** el día en que la persona dejó la asociación. No puede ser anterior a su alta ni futuro. Si la fecha estimada era la correcta, escríbela igual.
4. Pulsa **Guardar la fecha**.

Desde ese momento consta como la fecha real. La persona sigue de baja: su ficha no se desbloquea, su cuenta no recupera el rol {{association_role}} y no se envía ningún aviso. También sirve para cambiar una fecha real que esté mal.

La fecha de baja solo se ve en la tabla en pantallas muy anchas. En las demás, elige **Ver detalles** en el menú **⋯** de su fila.

> [!WARNING]
> El plazo de conservación cuenta desde la fecha que guardes. Si con ella ya ha terminado o termina esta noche, el diálogo te pide marcar una casilla, porque la ficha se anonimiza por la noche y no se puede deshacer. También la pide cuando no se puede leer el plazo, por si ya ha terminado.

El filtro enseña también las fichas borradas, que hay que restaurar antes de corregirlas. Si al restaurarla la persona vuelve a constar como socia, dala de baja con la fecha real. Una ficha anonimizada ya no se puede corregir y no sale en el filtro. Algunas fechas estimadas se guardaron hace tiempo sin decirlo y no salen en el filtro. Si sabes que una fecha no es la buena, corrígela igual.

## Vaciar una ficha de baja

Si una persona que ya no es socia pide que se borren sus datos, no hace falta esperar a que termine el plazo. Hacen falta los permisos **Vaciar fichas de baja**, **Ver listado de socios** y **Ver fichas bloqueadas**.

1. Mira si la asociación necesita conservar algo, por ejemplo porque hay una deuda o una reclamación abierta.
2. Busca la ficha con **Ver las fichas de baja** y elige **Vaciar ficha** en el menú **⋯** de su fila, o dentro de la ficha.
3. Lee el diálogo, marca la casilla y pulsa **Vaciar ficha**.

La ficha queda igual que al terminar su plazo: "Socio/a nº 2020-0001", con sus fechas, sus cuotas y sus importes, sin nombre, contacto, fecha de nacimiento, dirección ni notas. Si estaba vinculada a una cuenta de la web, pierde el vínculo y la cuenta sigue como estaba.

> [!WARNING]
> No se puede deshacer. Solo se puede hacer con fichas de baja: nunca con la de quien sigue siendo socio, ni mientras tenga una cuota activa o pendiente sin terminar.

Funciona igual con el plazo de los exsocios activado o desactivado. Si otra persona cambia la ficha mientras tienes el diálogo abierto, no se vacía y un aviso te dice por qué.

## Importar socios

Si ya tienes a los socios en una hoja de cálculo, puedes darlos de alta de una vez, cada uno con su cuota actual. Hacen falta los permisos **Importar socios** y **Ver listado de socios**, porque la importación empieza en la lista.

1. En la lista de socios, pulsa **Importar socios**.
2. Sube un fichero `.csv` o `.xlsx` de 2 MB como máximo y 1000 filas como mucho. Si no tienes uno, pulsa **Descargar la plantilla**: trae todas las columnas y una fila de ejemplo. Bórrala antes de importar, porque si no se importaría como un socio más.
3. Marca **Vincular por email con cuentas verificadas** solo si quieres unir cada ficha a la cuenta de la web con su email. Empieza desmarcada.
4. Pulsa **Siguiente** para ver la vista previa: cuántos socios se crearán, cuántos ya existen y cuántas filas tienen errores, con una tabla de las filas que no se crearán y de las que se vincularán a una cuenta.
5. Pulsa **Importar**. Al terminar verás cuántos socios se han creado.

**Importar** solo se puede pulsar si no hay ninguna fila con errores y hay al menos un socio nuevo. Si hay errores no se crea nadie: corrige el fichero y vuelve a subirlo. Al importar se lee de nuevo el fichero y se comprueba todo otra vez, así que lo que haya cambiado mientras tanto también cuenta. El fichero subido se borra al importar, y también si al pulsar **Importar** el fichero no se acepta. Si cierras el diálogo sin importar, el sitio lo borra más tarde.

### Formato

- La primera fila son las cabeceras, con los nombres de la plantilla. Da igual que estén en mayúsculas o sin tildes, y el orden de las columnas tampoco importa.
- Solo **Nombre** y **Apellidos** son obligatorios. Las columnas que no se reconocen se ignoran y la vista previa las nombra.
- Cada fila es un socio con, si se indica, su periodo actual y la cuota de ese periodo. Las cuotas anteriores no se importan: añádelas desde la ficha del socio si las necesitas.

### Valores admitidos

- **Fechas**: `31/12/2025` o `2025-12-31`. El alta y el nacimiento no pueden ser futuros.
- **Importe**: `25`, `25,00` o `25.00`, sin signo negativo. Se guarda en la moneda de la tarifa **Por defecto** de ese tipo de socio y periodo, o en euros si no hay ninguna. Si esa moneda no es un código de tres letras, la fila da error: corrígela en **Tarifas**.
- **Tipo de socio**, **Tipo de periodo** y **Forma de pago**: el nombre que ves en el panel, por ejemplo "Regular", "Año natural" o "Transferencia bancaria".
- **Número de socio**: con el formato `AAAA-NNNN`. Si lo dejas vacío, se genera con el año de la fecha de alta, como al crear un socio a mano.
- **Periodo**: si das el inicio y el fin sin tipo, se elige el tipo con el que encajan. Si falta el inicio o el fin, se deduce del tipo.
- **Cuota**: necesita un periodo. Vence el primer día del periodo si no indicas otra fecha. La forma de pago y la referencia necesitan la fecha de pago.

### Socios que ya existen

Una fila cuyo **Número de socio** o **Email** ya tiene otro socio, también uno de baja o borrado, se salta: nunca se cambia un socio que ya existe. Por eso puedes subir dos veces el mismo fichero sin duplicar a nadie. Si dos filas del mismo fichero repiten número o email, las dos se marcan con error.

### Vincular con las cuentas

Con la casilla marcada, cada socio nuevo se une a la única cuenta activa con su email, siempre que la cuenta lo tenga verificado y no esté vinculada ya a otra ficha. Si hay dudas, el socio entra sin vincular y puedes unirlo después en **Usuario vinculado**.

Una cuenta que ya tiene el rol {{association_role}} no se vincula a una ficha que se lo quitaría (sin un periodo en curso ni un tipo permanente). La vista previa lo explica en su fila.

> [!WARNING]
> Vincular una cuenta puede darle el rol {{association_role}} y, con él, activar sus roles que exigen ser socio. Si alguno de esos roles exige doble factor y la cuenta no lo tiene activado, la persona recibe un aviso para activarlo. Es lo esperado, no un fallo.

La importación no envía correos de bienvenida ni de cuotas: solo el aviso de doble factor descrito arriba. Las cuotas que ya estén vencidas se detectan después, en la revisión diaria de siempre.

## Si algo no sale bien

- **No encuentras la cuenta en Usuario vinculado**: busca por el nombre de la cuenta, no por el email. La persona tiene que haberse registrado antes.
- **Importar no se puede pulsar**: la vista previa dice por qué. Corrige en el fichero las filas con errores, deja una sola cabecera por columna o divide un fichero de más de 1000 filas, y vuelve a subirlo.
- **La ficha ha cambiado**: otra persona ha guardado cambios desde que la abriste, y no se ha guardado nada para no deshacer lo suyo. Lo que has escrito sigue ahí: cópialo si lo necesitas, recarga la página y vuelve a hacer tu cambio.
- **La ficha está borrada**: otra persona ha borrado a ese socio mientras tenías su ficha abierta. Si ha sido un error, puedes restaurarlo.
- **"Ya hay una ficha con este email o esta cuenta"**: no se ha guardado nada, para no tener dos fichas de la misma persona. Consulta con la administración. Quien puede ver las fichas bloqueadas puede continuar si es otra persona que comparte el email, por ejemplo de la misma familia.
- **No encuentras a un socio que antes estaba**: puede que alguien lo haya dado de baja. Solo lo ve quien tiene **Ver fichas bloqueadas**.
- **"Hay otra importación en marcha"**: alguien está importando a la vez. Espera un momento y vuelve a subir el fichero.
- **La cuenta no recibe el rol {{association_role}}**: comprueba que la ficha está en **Activo**, que tiene una cuota **Activa** en vigor (o es de un tipo permanente) y que la asignación automática está activada en la configuración del módulo.

[[action:filament.admin.resources.members.create|Dar de alta un socio|if=memberships:members.create]]
[[action:filament.admin.resources.members.index|Ver los socios|if=memberships:members.view_any]]
