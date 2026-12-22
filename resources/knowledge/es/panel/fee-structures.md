---
id: memberships.panel.fee-structures
title: Tarifas por tipo de socio
summary: Anota cuánto cuesta la cuota de cada tipo de socio y periodo, y desde cuándo vale cada importe.
category: association
audience: panel
order: 40
keywords: [tarifa, tarifas, precio, precios, importe, cuánto cuesta, cuota anual, coste, euros, moneda, por defecto, predeterminada, tarifa habitual, validez, válido desde, válido hasta, subir la cuota, cambiar el precio, estudiante, senior]
related: [memberships.panel.overview, memberships.panel.memberships, memberships.panel.payments]
conditions:
  permissions:
    all: ['memberships:fee_structures.view_any']
---
Las tarifas recogen el importe de la cuota para cada tipo de socio y cada tipo de periodo: por ejemplo, la cuota de **Estudiante** en **Año natural**. Sirven de referencia para quien lleva las cuotas y proponen el importe de los pagos.

> [!TIP]
> Al añadir un pago en la pestaña **Pagos** de un socio, el importe se rellena con la tarifa **Por defecto** de su tipo de socio y del tipo de periodo de la cuota. Se puede cambiar, y no se prorratea.

## Ver las tarifas

En el menú lateral, abre **Asociación**, elige **Socios** y después **Tarifas**. La lista muestra el tipo de socio, el tipo de periodo, el importe, la validez y si es la tarifa **Por defecto**. Una tarifa sin fecha de fin sale como **Indefinida**. Puedes filtrar por **Tipo de socio** y **Tipo de periodo**.

## Crear una tarifa

Necesitas el permiso **Crear tarifa**.

1. En la lista de tarifas, pulsa **Crear tarifa**.
2. En **Datos de la tarifa**, elige el **Tipo de socio** y el **Tipo de periodo**, y escribe el **Importe**, con dos decimales como mucho.
3. Deja **Moneda** en "EUR" o escribe otro código de tres letras (por ejemplo, "USD"). Se guarda en mayúsculas.
4. En **Validez**, elige **Válido desde** (empieza en hoy). Deja **Válido hasta** vacío si la tarifa no tiene fecha de fin.
5. Marca **Por defecto** si es la tarifa habitual de ese tipo de socio y tipo de periodo.
6. Si quieres, escribe una **Descripción**.
7. Pulsa **Crear**.

## La tarifa por defecto

Cada tipo de socio y tipo de periodo tiene como mucho una tarifa **Por defecto**. Si marcas otra, la anterior pierde la marca al guardar, y un aviso te dice cuál era. Las tarifas de otros tipos de socio o de otros periodos no cambian.

## Cambiar el precio

Para que se vea qué importe valía en cada momento, no cambies el importe de una tarifa antigua: pon su **Válido hasta** en el último día del precio viejo y crea otra con el precio nuevo desde el día siguiente. Si marcas la nueva como **Por defecto**, la antigua deja de serlo.

Para editar una tarifa, abre el menú **⋯** de su fila, pulsa **Editar**, cambia lo que necesites y pulsa **Guardar cambios** (permiso **Editar tarifa**). Para borrarla, pulsa **Borrar** en ese mismo menú y confirma (permiso **Eliminar tarifa**). Borrar una tarifa no cambia ninguna cuota.

## Qué tarifa se muestra en la web

Otras partes de la web, como el portal de transparencia, pueden mostrar las cuotas vigentes. Para cada tipo de socio y tipo de periodo se muestra una sola tarifa: la que vale hoy (su **Válido desde** ya ha llegado y su **Válido hasta**, si tiene, aún no ha pasado) y, si hay varias, la que empezó más tarde. Las tarifas antiguas o futuras no se muestran.

Esa tarifa puede no ser la marcada **Por defecto**: la marca solo decide el importe que se propone al añadir un pago, y no mira las fechas. Para que la web enseñe un precio nuevo, crea la tarifa con su **Válido desde**, como se explica en "Cambiar el precio".

> [!WARNING]
> Si una tarifa vigente tiene una **Moneda** que no es un código de tres letras (puede pasar con tarifas guardadas antes de que el formulario lo comprobara), la web no enseña ninguna cuota hasta que la corrijas.

## Si algo no sale bien

- **El importe no se acepta**: usa punto para los decimales y como mucho dos, por ejemplo "25.50".
- **"Válido hasta" no se acepta**: tiene que ser posterior a **Válido desde**.
- **La moneda no se acepta**: escribe un código de tres letras, sin números ni acentos, por ejemplo "EUR".
- **La tarifa ha cambiado**: otra persona la ha cambiado desde que la abriste, o le ha pasado la marca **Por defecto** a otra, y no se ha guardado nada para no deshacer lo suyo. Lo que has escrito sigue ahí: cópialo si lo necesitas, recarga la página y vuelve a hacer tu cambio.
- **La tarifa ya no existe**: otra persona la ha borrado mientras la tenías abierta.

[[action:filament.admin.resources.fee-structures.index|Ver las tarifas]]
[[action:filament.admin.resources.fee-structures.create|Crear una tarifa|if=memberships:fee_structures.create]]
