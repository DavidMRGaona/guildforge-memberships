---
id: memberships.panel.overview
title: 'Socios y cuotas: cómo funcionan'
summary: Qué son las fichas de socio, las cuotas y las tarifas, por qué estados pasan, cómo se relacionan con el rol de socio y quién puede hacer cada cosa.
category: association
audience: panel
order: 10
featured: true
keywords: [socios, socio, socia, ficha, fichas, cuota, cuotas, membresía, membresias, tarifa, tarifas, precio, estados, tipos de socio, honorario, fundador, estudiante, número de socio, rol de socio, permisos, tesorería, secretaría, cómo funciona, introducción, empezar]
related: [memberships.panel.manage-members, memberships.panel.memberships, memberships.panel.fee-structures, memberships.panel.expiry-and-notices, memberships.panel.member-role, core.panel.roles-and-permissions]
conditions:
  permissions:
    any: ['memberships:members.view_any', 'memberships:members.view_blocked', 'memberships:fee_structures.view_any', 'memberships:settings.manage']
---
El módulo de socios lleva el registro de las personas asociadas a {{site_name}}: sus datos, sus cuotas y las tarifas. Esta guía explica las piezas y cómo encajan. Las demás guías de socios entran en el detalle de cada tarea.

## Las piezas

| Pieza | Qué es |
|---|---|
| **Socio** | La ficha de una persona asociada: datos personales y de contacto, tipo de socio, estado y fecha de alta. Al crearla recibe un **Número de socio** con la forma "2026-0001". Puede estar vinculada a una cuenta de la web con **Usuario vinculado**. |
| **Cuota** | Un periodo de pertenencia de un socio, con fecha de inicio, fecha de fin y estado. Para renovar, se crea la cuota del periodo siguiente. Se gestionan dentro de la ficha, en la pestaña **Cuotas**. |
| **Tarifa** | El importe que corresponde a un tipo de socio y un tipo de periodo, con sus fechas de validez. |

## Tipos de socio

**Regular**, **Estudiante**, **Senior**, **Honorario** y **Fundador**. Algunos tipos pueden ser **permanentes**: con la ficha activa, cuentan como socios sin necesitar cuota y no reciben avisos de caducidad ni de impago. Por defecto solo lo es **Honorario**. Se cambia en la configuración del módulo.

## Estados de la ficha

| Estado | Qué significa |
|---|---|
| **Activo** | Es socio de pleno derecho. Es el único estado que da el rol de socio. |
| **Inactivo** | Ha dejado la asociación. Su ficha está bloqueada. |
| **Suspendido** | Sigue siendo socio, con la pertenencia suspendida. Pierde el rol de socio aunque tenga una cuota activa. |
| **Expulsado** | Ha sido expulsado. Su ficha está bloqueada. |

Una ficha bloqueada, o borrada, sale de las listas, del escritorio y de los correos, y solo la ve quien tiene el permiso **Ver fichas bloqueadas**. La lista de socios lo recuerda con un aviso arriba, que dice cuánto se conservan estas fichas. Al terminar el plazo de conservación de los exsocios, que se elige en **Privacidad**, se anonimiza y solo quedan sus cuotas y pagos. Si ese plazo está desactivado, se conserva sin fecha de fin. Cómo dar de baja a alguien y cómo recuperarlo está en la guía "Dar de alta y editar socios".

## Estados de una cuota

| Estado | Qué significa |
|---|---|
| **Pendiente** | Creada, pero aún no en vigor. Es el estado con que empieza una cuota nueva. |
| **Activa** | En vigor. Al activarla se guarda la fecha en **Activada**. |
| **Expirada** | Ya pasó su fecha de fin. Cada noche, las cuotas activas cuya fecha de fin ya ha pasado pasan solas a este estado. También puedes ponerlo a mano. |
| **Cancelada** | Anulada a mano. |

## El rol de socio

El rol {{association_role}} es el que distingue en la web a quien es de la asociación. Se elige en la configuración del sitio. Si en la configuración del módulo está activado **Asignar rol automáticamente**, el módulo lo da y lo quita solo: la cuenta vinculada lo tiene mientras su ficha está **Activo** y tiene una cuota **Activa** en vigor hoy o es de un tipo permanente. La guía del rol de socio lo explica en detalle.

## Quién hace qué

Ninguno de estos permisos se concede solo, tampoco al rol de edición: se dan a cada rol en **Roles**, por ejemplo a uno de tesorería o de secretaría. La administración los tiene todos.

| Permiso | Qué permite |
|---|---|
| **Ver listado de socios** | Ver la lista de socios y los resúmenes de socios del escritorio |
| **Ver socio** | Abrir la ficha de un socio en modo lectura |
| **Crear socio** | Dar de alta socios |
| **Editar socio** | Cambiar fichas y gestionar sus cuotas |
| **Eliminar socio** | Borrar socios y, junto con **Ver fichas bloqueadas**, restaurarlos |
| **Ver fichas bloqueadas** | Ver las fichas de quien ha dejado la asociación y, junto con **Editar socio**, reactivarlas y corregir su fecha de baja. También necesita **Ver listado de socios** |
| **Vaciar fichas de baja** | Quitar los datos de una ficha de baja antes de que termine su plazo, cuando la persona lo pide. También necesita **Ver listado de socios** y **Ver fichas bloqueadas** |
| **Importar socios** | Dar de alta socios en bloque desde un `.csv` o `.xlsx`, con su cuota actual, y vincularlos por email con sus cuentas. Se usa desde la lista, así que también necesita **Ver listado de socios**. Cómo se hace está en **Importar socios**, dentro de la guía "Dar de alta y editar socios" |
| **Ver listado de tarifas** y **Ver tarifa** | Ver las tarifas |
| **Crear tarifa**, **Editar tarifa** y **Eliminar tarifa** | Cambiar las tarifas |
| **Ver los pagos de los socios** | Ver la pestaña **Pagos** de cada socio |
| **Gestionar los pagos de los socios** | Añadir pagos, registrar cobros, corregirlos y borrarlos |
| **Gestionar la configuración del módulo** | Cambiar la configuración del módulo. Incluye la asignación automática del rol de socio y los tipos permanentes, así que decide quién recibe el rol |

## Dónde está cada cosa

- En el menú lateral, el grupo **Asociación** tiene **Socios**, y **Tarifas** aparece debajo de **Socios**. Los ajustes están en **Sistema** → **Configuración** → **Socios**.
- Dentro de un socio, las pestañas **Datos del socio**, **Cuotas** y **Pagos**.
- En el escritorio, los resúmenes **Total de socios**, **Socios activos**, **Con cuota activa** y **Pagos pendientes**, y las tablas **Cuotas próximas a expirar** y **Cuotas vencidas sin pagar**. Ninguno cuenta las fichas bloqueadas.


[[action:filament.admin.resources.members.index|Ver los socios|if=memberships:members.view_any]]
[[action:filament.admin.pages.ayuda?guia=memberships.panel.manage-members|Cómo importar socios|if=memberships:members.import]]
[[action:filament.admin.resources.fee-structures.index|Ver las tarifas|if=memberships:fee_structures.view_any]]
