<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Navigation & UI Labels
    |--------------------------------------------------------------------------
    */
    'navigation' => [
        'members' => 'Socios',
        'memberships' => 'Cuotas',
        'fee_structures' => 'Tarifas',
        'settings' => 'Socios',
    ],

    'model' => [
        'member' => [
            'singular' => 'socio',
            'plural' => 'Socios',
        ],
        'membership' => [
            'singular' => 'cuota',
            'plural' => 'cuotas',
        ],
        'fee' => [
            'singular' => 'pago',
            'plural' => 'pagos',
        ],
        'fee_structure' => [
            'singular' => 'tarifa',
            'plural' => 'Tarifas',
        ],
    ],

    'pages' => [
        'create_member' => 'Crear socio',
        'edit_member' => 'Editar socio',
        'blocked_member' => 'Ficha bloqueada',
        'create_membership' => 'Crear cuota',
        'edit_membership' => 'Editar cuota',
        'create_fee_structure' => 'Crear tarifa',
        'edit_fee_structure' => 'Editar tarifa',
    ],

    /*
    |--------------------------------------------------------------------------
    | Form Fields
    |--------------------------------------------------------------------------
    */
    'fields' => [
        'member_number' => 'Número de socio',
        'first_name' => 'Nombre',
        'last_name' => 'Apellidos',
        'full_name' => 'Nombre completo',
        'email' => 'Email',
        'email_is_shared' => 'Este email lo usan varias personas',
        'email_is_shared_help' => 'Márcalo si es de la familia, o de un padre o una madre. Así no se entregan ni se borran los datos de esta ficha a quien los pida solo con ese email.',
        'phone' => 'Teléfono',
        'birth_date' => 'Fecha de nacimiento',
        'address' => 'Dirección',
        'member_type' => 'Tipo de socio',
        'status' => 'Estado',
        'user_id' => 'Usuario vinculado',
        'user_id_help' => 'Usuario del sistema vinculado a este socio',
        'notes' => 'Notas',
        'notes_help' => 'La persona puede leer estas notas si pide una copia de sus datos.',
        'joined_at' => 'Fecha de alta',
        'status_help' => 'Con "Inactivo" o "Expulsado" la persona deja de ser socia y su ficha se bloquea: sale de las listas y solo la ve quien tiene permiso.',
        'left_on' => 'Fecha de baja',
        'left_on_help' => 'Si la dejas vacía, se guarda la de hoy. Desde ella se cuenta el plazo de conservación.',
        'left_on_estimated_help' => 'Es una fecha estimada, porque nadie guardó el día exacto. Desde ella se cuenta el plazo de conservación.',
        'left_on_before_joining' => 'La fecha de baja no puede ser anterior a la de alta.',
        'retention_over' => 'Entiendo que el plazo de conservación de esta baja ha terminado o termina esta noche: la ficha se anonimizará en la próxima revisión nocturna, salvo que tenga una cuota sin terminar, y sus datos no se podrán recuperar.',
        'retention_over_unreadable' => 'Ahora mismo no se puede leer si hay un plazo de conservación. Entiendo que, si lo hay y ha terminado o termina esta noche para esta baja, la ficha se anonimizará en la próxima revisión nocturna, salvo que tenga una cuota sin terminar, y sus datos no se podrán recuperar.',
        'retention_over_required' => 'Marca la casilla para continuar o cambia la fecha de baja.',
        'blocked' => 'Ficha bloqueada',
        'created_at' => 'Creado',
        'start_date' => 'Fecha de inicio',
        'end_date' => 'Fecha de fin',
        'period_type' => 'Tipo de periodo',
        'amount' => 'Importe',
        'currency' => 'Moneda',
        'currency_help' => 'Código ISO 4217 (ej: EUR, USD)',
        'currency_invalid' => 'El código de moneda tiene que tener tres letras (ej: EUR).',
        'due_date' => 'Fecha de vencimiento',
        'paid_at' => 'Fecha de pago',
        'payment_method' => 'Método de pago',
        'transaction_reference' => 'Referencia de transacción',
        'membership' => 'Cuota',
        'membership_help' => 'El importe se rellena con la tarifa por defecto de este tipo de socio y periodo, si la hay. Puedes cambiarlo.',
        'is_paid' => 'Ya está pagado',
        'paid_on' => 'Fecha de pago',
        'payment_status' => 'Estado del pago',
        'valid_from' => 'Válido desde',
        'valid_until' => 'Válido hasta',
        'valid_until_help' => 'Dejar vacío para validez indefinida',
        'is_default' => 'Por defecto',
        'is_default_help' => 'La tarifa habitual de este tipo de socio y periodo. Solo puede haber una por tipo de socio y tipo de periodo: al marcar esta, la anterior deja de serlo.',
        'description' => 'Descripción',
        'activated_at' => 'Fecha de activación',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sections
    |--------------------------------------------------------------------------
    */
    'sections' => [
        'personal_data' => 'Datos personales',
        'contact_data' => 'Datos de contacto',
        'status' => 'Estado y vinculación',
        'fee_structure_data' => 'Datos de la tarifa',
        'validity' => 'Validez',
        'additional_info' => 'Información adicional',
        'memberships' => 'Cuotas',
    ],

    'tabs' => [
        'member_data' => 'Datos del socio',
    ],

    /*
    |--------------------------------------------------------------------------
    | Filters
    |--------------------------------------------------------------------------
    */
    'filters' => [
        'member_type' => 'Tipo de socio',
        'status' => 'Estado',
        'period_type' => 'Tipo de periodo',
        'blocked' => 'Fichas bloqueadas',
        'blocked_without' => 'Sin fichas bloqueadas',
        'blocked_only' => 'Solo fichas bloqueadas',
        'blocked_estimated_day' => 'Solo con la fecha de baja estimada',
        'blocked_with' => 'Todas las fichas',
    ],

    'actions' => [
        'view_blocked' => 'Ver ficha',
        'reactivate' => 'Reactivar',
        'reactivate_description' => 'La persona vuelve a ser socia activa con su número, sus cuotas y sus pagos. Su ficha deja de estar bloqueada.',
        'reactivated' => 'Socio reactivado',
        'not_reactivated' => 'La ficha no se ha reactivado',
        'not_reactivated_description' => 'Ha cambiado mientras tanto, o ya no tiene los datos de la persona. Vuelve a abrirla para ver cómo está.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Labels
    |--------------------------------------------------------------------------
    */
    'status' => [
        'indefinite' => 'Indefinida',
        'deleted' => 'Borrado',
        'anonymized' => 'Anonimizado',
        'estimated_day' => 'Estimada',
    ],

    /*
    |--------------------------------------------------------------------------
    | Enums
    |--------------------------------------------------------------------------
    */
    'enums' => [
        'member_type' => [
            'regular' => 'Regular',
            'student' => 'Estudiante',
            'senior' => 'Senior',
            'honorary' => 'Honorario',
            'founder' => 'Fundador',
        ],
        'member_status' => [
            'active' => 'Activo',
            'inactive' => 'Inactivo',
            'suspended' => 'Suspendido',
            'expelled' => 'Expulsado',
        ],
        'membership_status' => [
            'pending' => 'Pendiente',
            'active' => 'Activa',
            'expired' => 'Expirada',
            'cancelled' => 'Cancelada',
        ],
        'membership_period_type' => [
            'calendar_year' => 'Año natural',
            'academic_year' => 'Año académico',
            'rolling' => 'Rotativo',
        ],
        'payment_method' => [
            'cash' => 'Efectivo',
            'bank_transfer' => 'Transferencia bancaria',
            'card' => 'Tarjeta',
            'other' => 'Otro',
        ],
        'payment_status' => [
            'paid' => 'Pagado',
            'pending' => 'Pendiente',
            'overdue' => 'Vencido',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Widgets
    |--------------------------------------------------------------------------
    */
    'widgets' => [
        'day_count' => '{1} :count día|[0,*] :count días',
        'stats' => [
            'total_members' => 'Total de socios',
            'total_members_description' => 'Sin contar las fichas de baja',
            'active_members' => 'Socios activos',
            'active_members_description' => 'Socios con estado activo',
            'members_with_membership' => 'Con cuota activa',
            'members_with_membership_description' => 'Socios con cuota vigente',
            'pending_payments' => 'Pagos pendientes',
            'pending_payments_description' => 'Cuotas no pagadas',
        ],
        'expiring_memberships' => [
            'title' => 'Cuotas próximas a expirar',
            'member' => 'Socio',
            'end_date' => 'Fecha de fin',
            'days_remaining' => 'Días restantes',
            'view_member' => 'Ver socio',
        ],
        'overdue_fees' => [
            'title' => 'Cuotas vencidas sin pagar',
            'member' => 'Socio',
            'amount' => 'Importe',
            'due_date' => 'Vencimiento',
            'days_overdue' => 'Días de retraso',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */
    'settings' => [
        'title' => 'Configuración del módulo',
        'sections' => [
            'membership_period' => 'Configuración de periodo de cuota',
            'role_integration' => 'Integración con roles',
            'permanent_members' => 'Socios permanentes',
            'notifications' => 'Notificaciones',
        ],
        'fields' => [
            'default_period_type' => 'Tipo de periodo predeterminado',
            'default_period_type_help' => 'Define cómo se calculan las fechas de inicio y fin de las cuotas',
            'academic_start_month' => 'Mes de inicio del año académico',
            'academic_start_month_help' => 'Solo aplica si el tipo de periodo es año académico',
            'enable_role_assignment' => 'Asignar rol automáticamente',
            'enable_role_assignment_help' => 'Asigna el rol de socio (se elige en Configuración del sitio → Autenticación) al usuario vinculado mientras su ficha está activa y tiene una cuota activa en vigor o es de un tipo permanente, y se lo retira cuando deja de cumplirlo',
            'permanent_member_types' => 'Tipos de socio permanentes',
            'permanent_member_types_help' => 'Con la ficha activa, los socios de estos tipos tienen el rol de socio sin necesitar una cuota y no aparecen en los avisos de caducidad ni en las cuotas vencidas. Tras cambiar la lista, ejecuta memberships:sync-roles para actualizar los roles',
            'expiration_warning_days' => 'Días de aviso antes de expiración',
            'expiration_warning_days_help' => 'Días antes de la expiración para enviar notificación',
            'send_expired_email' => 'Avisar de la membresía expirada',
            'send_expired_email_help' => 'Envía un correo al socio cuando su membresía expira, salvo que ya la haya renovado. Solo afecta a las que expiren después de activarlo.',
            'send_overdue_email' => 'Avisar de las cuotas atrasadas',
            'send_overdue_email_help' => 'Envía un recordatorio al mes por cada cuota vencida sin pagar, también las antiguas (las ya revisadas este mes esperan al siguiente). Antes de activarlo, comprueba que las cuotas pagadas estén marcadas como pagadas.',
        ],
        'months' => [
            '1' => 'Enero',
            '2' => 'Febrero',
            '3' => 'Marzo',
            '4' => 'Abril',
            '5' => 'Mayo',
            '6' => 'Junio',
            '7' => 'Julio',
            '8' => 'Agosto',
            '9' => 'Septiembre',
            '10' => 'Octubre',
            '11' => 'Noviembre',
            '12' => 'Diciembre',
        ],
        'saved' => 'Configuración guardada correctamente',
    ],

    /*
    |--------------------------------------------------------------------------
    | Console Commands
    |--------------------------------------------------------------------------
    */
    'commands' => [
        'sync_roles' => [
            'disabled' => 'La asignación del rol de socio está desactivada en la configuración del módulo: no se ha cambiado nada.',
            'role_unavailable' => 'El rol de socio configurado en el core no existe o no se puede usar (Configuración del sitio → Autenticación): no se ha cambiado nada.',
            'summary' => ':checked usuarios revisados, :added con rol añadido, :removed con rol retirado',
            'dry_run' => 'Simulación: no se ha cambiado ningún rol.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fee Schedule (fees in force offered to other modules)
    |--------------------------------------------------------------------------
    */
    'fee_schedule' => [
        'labels' => [
            'regular' => 'Cuota de socio regular',
            'student' => 'Cuota de estudiante',
            'senior' => 'Cuota de socio senior',
            'honorary' => 'Cuota de socio honorario',
            'founder' => 'Cuota de socio fundador',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fee Structure Fields
    |--------------------------------------------------------------------------
    */
    'fee_structure' => [
        'fields' => [
            'member_type' => 'Tipo de socio',
            'period_type' => 'Tipo de periodo',
            'amount' => 'Importe',
            'currency' => 'Moneda',
            'valid_from' => 'Válido desde',
            'valid_until' => 'Válido hasta',
            'description' => 'Descripción',
            'is_default' => 'Por defecto',
            'proration_rules' => 'Reglas de prorrateo',
        ],
        'default_moved_title' => 'Tarifa por defecto cambiada',
        'default_moved' => 'La tarifa de :amount válida desde el :date ha dejado de ser la tarifa por defecto de ":member_type" en ":period_type".',
        'refused' => [
            'gone' => [
                'title' => 'La tarifa ya no existe',
                'body' => 'Alguien la ha borrado mientras tanto. No se ha guardado nada.',
            ],
            'changed' => [
                'title' => 'La tarifa ha cambiado',
                'body' => 'Alguien la ha cambiado desde que la abriste y no se ha guardado nada. Copia lo que necesites y recarga la página para ver cómo está.',
            ],
        ],
        'sections' => [
            'fee_data' => 'Datos de la tarifa',
            'validity' => 'Validez',
            'additional' => 'Información adicional',
        ],
    ],

    'leaving' => [
        'heading' => 'Dar de baja a este socio',
        'description' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas" y empezará a contar su plazo de conservación. Al terminar, se anonimiza. Reactivarla antes la recupera con su historial.',
        'confirm' => 'Dar de baja',
        'delete_description' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas" y empezará a contar su plazo de conservación. Al terminar, se anonimiza. Restaurarla antes la recupera con su historial.',
        'description_no_end' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas". Se conservará sin fecha de fin, porque el plazo de los exsocios está desactivado. Reactivarla la recupera con su historial.',
        'delete_description_no_end' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas". Se conservará sin fecha de fin, porque el plazo de los exsocios está desactivado. Restaurarla la recupera con su historial.',
        'description_unreadable' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas". Ahora mismo no se puede leer si tendrá un plazo de conservación. Si lo tiene, al terminar se anonimiza. Reactivarla antes la recupera con su historial.',
        'delete_description_unreadable' => 'La ficha se bloqueará: dejará de verse para quien no tenga el permiso "Ver fichas bloqueadas". Ahora mismo no se puede leer si tendrá un plazo de conservación. Si lo tiene, al terminar se anonimiza. Restaurarla antes la recupera con su historial.',
    ],

    'former_members' => [
        'hidden' => [
            'heading' => 'En esta lista no están todos los socios',
            'description' => 'Las fichas de baja (inactivas, expulsadas o borradas) siguen en el libro de socios, pero no salen aquí ni en el buscador.',
        ],
        'shown' => [
            'heading' => 'La lista muestra ahora fichas de baja',
            'description' => 'Son las de quienes ya no son socios (inactivas, expulsadas o borradas). Siguen en el libro de socios, pero no salen en el buscador del panel.',
        ],
        'period' => 'Se conservan :period desde la baja. Después, cada ficha se queda con su número, sus fechas y sus cuotas, sin nombre, datos de contacto ni otros datos personales, y no se puede deshacer.',
        'no_end' => 'Se conservan sin fecha de fin, porque el plazo de los exsocios está desactivado.',
        'unreadable' => 'Ahora mismo no se puede leer si tienen un plazo de conservación ni cuánto dura. Si lo tienen, al terminar cada ficha se queda con su número, sus fechas y sus cuotas, sin nombre, datos de contacto ni otros datos personales, y no se puede deshacer.',
        'units' => [
            'days' => '{1} :count día|[2,*] :count días',
            'years' => '{1} :count año|[2,*] :count años',
        ],
        'count' => '{0} Ahora no hay ninguna.|{1} Ahora hay :count.|[2,*] Ahora hay :count.',
        'ask' => 'Las lleva la administración.',
        'show' => 'Ver las fichas de baja',
        'hide' => 'Ocultar las fichas de baja',
        'privacy' => 'Abrir Privacidad',
        'record' => [
            'day' => 'Perderá sus datos personales el :day.',
            'over' => 'Su plazo de conservación ha terminado: perderá sus datos personales en la próxima revisión nocturna.',
            'no_end' => 'Se conserva sin fecha de fin.',
            'unreadable' => 'Ahora mismo no se puede leer si tiene una fecha de fin.',
        ],
    ],

    'empty_record' => [
        'label' => 'Vaciar ficha',
        'heading' => 'Vaciar esta ficha de baja',
        'description' => 'Hazlo solo si la persona ha pedido que se borren sus datos. La ficha perderá el nombre, los datos de contacto, la dirección, la fecha de nacimiento y las notas, también las notas y referencias de sus cuotas y pagos. Se quedará con su número, sus fechas, sus cuotas y sus importes. No se puede deshacer.',
        'check' => [
            'heading' => 'Antes, mira si la asociación necesita conservar algo',
            'description' => 'Por ejemplo, si la persona tiene una deuda o hay una reclamación abierta.',
        ],
        'account' => [
            'heading' => 'La ficha está vinculada a una cuenta de la web',
            'description' => 'El vínculo se perderá. La cuenta seguirá como está.',
        ],
        'confirmation' => 'Entiendo que estos datos no se podrán recuperar y he comprobado que la asociación no los necesita',
        'outcomes' => [
            'emptied' => [
                'title' => 'Ficha vaciada',
                'body' => 'Conserva su número, sus fechas, sus cuotas y sus importes.',
            ],
            'impersonating' => [
                'title' => 'No se puede vaciar una ficha mientras impersonas',
                'body' => 'Vuelve a tu cuenta para hacerlo. No se ha cambiado nada.',
            ],
            'gone' => [
                'title' => 'La ficha ya no existe',
                'body' => 'Alguien la ha eliminado mientras tanto. No se ha cambiado nada.',
            ],
            'still_member' => [
                'title' => 'Esta persona es socia',
                'body' => 'Alguien ha recuperado su ficha mientras tanto. No se ha cambiado nada.',
            ],
            'already_empty' => [
                'title' => 'La ficha ya estaba vacía',
                'body' => 'Alguien la ha vaciado mientras tanto, o ha terminado su plazo.',
            ],
            'unfinished_membership' => [
                'title' => 'Esta ficha todavía no se puede vaciar',
                'body' => 'Tiene una cuota activa o pendiente que no ha terminado. No se ha cambiado nada.',
            ],
        ],
    ],

    'correct_leaving_day' => [
        'label' => 'Corregir la fecha de baja',
        'description' => 'Solo cambia la fecha. La persona sigue de baja, y su cuenta y su rol se quedan como están. Con esta fecha se sabe en qué días fue socia y desde cuándo cuenta el plazo de conservación.',
        'submit' => 'Guardar la fecha',
        'estimated' => [
            'heading' => ':day es una fecha estimada',
            'description' => 'Nadie guardó el día exacto en que esta persona dejó la asociación. Escribe el día real. Si es ese mismo, escríbelo igual: dejará de ser una estimación.',
        ],
        'real' => [
            'heading' => ':day consta como la fecha real',
            'description' => 'Cámbiala solo si no es el día en que esta persona dejó la asociación.',
        ],
        'outcomes' => [
            'corrected' => [
                'title' => 'Fecha de baja guardada',
                'body' => 'Consta como la fecha real.',
            ],
            'impersonating' => [
                'title' => 'No se puede corregir la fecha en modo de solo mirar',
                'body' => 'Vuelve a tu cuenta para hacerlo. No se ha cambiado nada.',
            ],
            'gone' => [
                'title' => 'La ficha ya no existe',
                'body' => 'Alguien la ha eliminado mientras tanto. No se ha cambiado nada.',
            ],
            'still_member' => [
                'title' => 'Esta persona es socia',
                'body' => 'Alguien ha reactivado su ficha mientras tanto. No se ha cambiado nada.',
            ],
            'deleted' => [
                'title' => 'La ficha está borrada',
                'body' => 'Alguien la ha borrado mientras tanto. Restáurala antes de corregir la fecha. No se ha cambiado nada.',
            ],
            'anonymized' => [
                'title' => 'La ficha ya no tiene los datos de la persona',
                'body' => 'Alguien la ha vaciado mientras tanto, o ha terminado su plazo. No se ha cambiado nada.',
            ],
            'changed' => [
                'title' => 'La fecha de baja ha cambiado',
                'body' => 'Alguien la ha cambiado desde que abriste la ventana y no se ha guardado la tuya. Mira cuál es ahora antes de corregirla.',
            ],
            'to_come' => [
                'title' => 'La fecha de baja no puede ser futura',
                'body' => 'No se ha cambiado nada.',
            ],
            'before_joining' => [
                'title' => 'La fecha de baja no puede ser anterior a la de alta',
                'body' => 'No se ha cambiado nada.',
            ],
            'retention_over' => [
                'title' => 'Falta confirmar que la ficha puede perder sus datos',
                'body' => 'Con esa fecha la ficha puede perder sus datos en la próxima revisión nocturna. Vuelve a abrir la ventana y marca la casilla. No se ha cambiado nada.',
            ],
            'not_allowed' => [
                'title' => 'No tienes permiso para corregir esta fecha',
                'body' => 'No se ha cambiado nada.',
            ],
        ],
    ],

    'restore_record' => [
        'one' => [
            'impersonating' => [
                'title' => 'No se puede restaurar una ficha en modo de solo mirar',
                'body' => 'Vuelve a tu cuenta para hacerlo. No se ha cambiado nada.',
            ],
            'gone' => [
                'title' => 'La ficha ya no existe',
                'body' => 'Alguien la ha eliminado mientras tanto. No se ha cambiado nada.',
            ],
            'anonymized' => [
                'title' => 'Esta ficha ya no se puede restaurar',
                'body' => 'Alguien la ha vaciado mientras tanto, o ha terminado su plazo, y ya no tiene los datos de la persona. No se ha cambiado nada.',
            ],
            'not_deleted' => [
                'title' => 'La ficha ya estaba restaurada',
                'body' => 'Alguien la ha restaurado mientras tanto. No se ha cambiado nada.',
            ],
            'not_allowed' => [
                'title' => 'No tienes permiso para restaurar esta ficha',
                'body' => 'No se ha cambiado nada.',
            ],
        ],
        'several' => [
            'restored' => '{0} No se ha restaurado ninguna ficha|{1} Se ha restaurado :count ficha de :total|[2,*] Se han restaurado :count fichas de :total',
            'failed' => '{1} :count ficha no se ha podido restaurar. Vuelve a intentarlo.|[2,*] :count fichas no se han podido restaurar. Vuelve a intentarlo.',
            'impersonating' => 'No se pueden restaurar fichas en modo de solo mirar.',
            'gone' => '{1} :count ficha ya no existe.|[2,*] :count fichas ya no existen.',
            'anonymized' => '{1} :count ficha no se ha restaurado: ya no tiene los datos de la persona.|[2,*] :count fichas no se han restaurado: ya no tienen los datos de la persona.',
            'not_deleted' => '{1} :count ficha no estaba borrada.|[2,*] :count fichas no estaban borradas.',
            'already_restored' => '{1} :count ficha ya estaba restaurada.|[2,*] :count fichas ya estaban restauradas.',
            'changed' => '{1} :count ficha ha cambiado mientras tanto y no se ha restaurado.|[2,*] :count fichas han cambiado mientras tanto y no se han restaurado.',
            'not_allowed' => '{1} No tienes permiso para restaurar :count ficha.|[2,*] No tienes permiso para restaurar :count fichas.',
        ],
    ],

    'blocked_exists' => [
        'title' => 'Ya hay una ficha con este email o esta cuenta',
        'body' => 'Consulta con la administración.',
        'confirm_heading' => 'Hay una ficha bloqueada con este email',
        'confirm_description' => 'Si es la misma persona, cancela y reactiva su ficha: volverá con su número y su historial. Continúa solo si es otra persona que comparte el email.',
        'confirm' => 'Es otra persona',
    ],

    'anonymous' => [
        'first_name' => 'Socio/a',
        'last_name' => 'nº :number',
    ],

    'personal_data' => [
        'label' => 'Ficha de socio',
        'categories' => [
            'register' => [
                'label' => 'Nombre, apellidos, número y tipo de socio, y fechas de alta y baja',
                'purpose' => 'Llevar la relación de socios que la ley exige a la asociación.',
            ],
            'contact' => [
                'label' => 'Email, teléfono, dirección, fecha de nacimiento y notas internas',
                'purpose' => 'Gestionar tu pertenencia a la asociación y comunicarnos contigo.',
            ],
            'fees' => [
                'label' => 'Periodos de pertenencia, cuotas y pagos',
                'purpose' => 'Gestionar las cuotas de los socios y llevar las cuentas de la asociación.',
            ],
        ],
        'records' => [
            'member' => 'Ficha de socio :number',
            'period' => 'Periodo del :start al :end',
            'fee' => 'Cuota con vencimiento el :due',
        ],
        'unpaid' => 'Sin pagar',
        'blocked_reason' => 'Bloqueada porque ya no eres socio (art. 32 de la Ley Orgánica 3/2018).',
        'blocked_until' => 'Se conserva hasta el :day y después se anonimiza.',
        'blocked_until_unknown' => 'Ahora mismo no podemos decirte hasta cuándo se conserva. Si la asociación tiene un plazo para estas fichas, al terminar se anonimiza.',
        'blocked_without_end' => 'La asociación la conserva sin fecha de fin.',
        'estimated_day' => ':day (estimada, no consta el día exacto)',
        'notice' => 'Aviso',
        'shared' => [
            'copy' => 'No podemos confirmar qué datos son tuyos con este email. Escribe a la asociación para pedir tu copia.',
            'erasure' => 'No podemos confirmar qué datos son tuyos con este email, así que no se cambia nada. Escribe a la asociación para que lo revise. La fecha es el plazo que tiene para responderte (art. 12.3 del RGPD).',
            // Only for whoever answers the request, in the panel
            'staff' => [
                'marked' => 'Hay una ficha de socio con este email, con la casilla "Este email lo usan varias personas" marcada. Búscala por el email en Socios, con "Todas las fichas" en el filtro "Fichas bloqueadas", y comprueba con la persona si es la suya. Si no lo es, no la toques. Si es suya y solo ella usa el email, quita la marca y vuelve a buscarlo en "Datos personales". Si lo usa alguien más, copia a mano lo de esa ficha. Para borrarlo, usa "Vaciar ficha": solo si es de baja y sin cuotas activas ni pendientes.',
                'of_account' => 'Hay una ficha de socio con este email, pero es de una cuenta de la web que no lo tiene verificado. Búscala por el email en Socios, con "Todas las fichas" en el filtro "Fichas bloqueadas", y comprueba con la persona si es la suya. Si es de otra persona, no la toques. Si es suya, atiende aquí el resto de lo que hay con este email y, además, abre esa cuenta en Usuarios y pulsa "Datos personales": la ficha sale desde allí.',
                'several' => 'Hay :count fichas de socio con este email. Búscalas por el email en Socios, con "Todas las fichas" en el filtro "Fichas bloqueadas", y comprueba con la persona cuáles son suyas. No toques las demás. Copia a mano los datos de las suyas. Si alguna está vinculada a su cuenta, abre antes esa cuenta en Usuarios y pulsa "Datos personales". Para borrar los de una ficha, usa "Vaciar ficha": solo si es de baja y sin cuotas activas ni pendientes.',
            ],
        ],
        'retained' => [
            'member' => 'La asociación mantiene tu ficha porque sigues figurando como socio, y debe llevar la relación de sus socios (Ley Orgánica 1/2002, art. 14) y sus cuentas. Para darte de baja como socio tienes que pedirlo a la asociación.',
            'former' => 'La asociación debe conservar la relación de sus socios (Ley Orgánica 1/2002, art. 14) y sus cuentas, también de quien ya no lo es. Tu ficha sigue bloqueada y se anonimiza al terminar el plazo.',
        ],
        'retained_no_end' => [
            'member' => 'La asociación mantiene tu ficha porque sigues figurando como socio, y debe llevar la relación de sus socios (Ley Orgánica 1/2002, art. 14) y sus cuentas. Para darte de baja como socio tienes que pedirlo a la asociación. Ha decidido conservar también las fichas de quienes dejan de ser socios, sin fecha de fin.',
            'former' => 'La asociación debe llevar la relación de sus socios (Ley Orgánica 1/2002, art. 14) y sus cuentas, y ha decidido conservar las fichas de quienes ya no lo son sin fecha de fin. Tu ficha sigue bloqueada. Si quieres que se borren tus datos, pídeselo a la asociación.',
        ],
    ],

    'shared_address' => [
        'mark' => [
            'label' => 'Este email lo usan varias personas',
            'description' => 'Quien pida sus datos solo con este email no recibirá los de esta ficha, ni se borrarán. Se le dirá que escriba a la asociación.',
            'done' => 'Email marcado como compartido',
        ],
        'unmark' => [
            'label' => 'Este email es solo de esta persona',
            'description' => 'Hazlo solo si has comprobado que nadie más usa este email. Quien lo tenga verificado en su cuenta podrá pedir una copia de los datos de esta ficha.',
            'done' => 'El email ya no está marcado como compartido',
        ],
    ],

    'member_refused' => [
        'gone' => [
            'title' => 'La ficha está borrada',
            'body' => 'Alguien ha borrado a este socio mientras tanto. No se ha guardado nada.',
        ],
        'changed' => [
            'title' => 'La ficha ha cambiado',
            'body' => 'Alguien la ha cambiado desde que la abriste y no se ha guardado nada. Copia lo que necesites y recarga la página para ver cómo está.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Relation Managers
    |--------------------------------------------------------------------------
    */
    'relation_managers' => [
        'memberships' => [
            'title' => 'Cuotas',
            'activated_at' => 'Activada',
            'empty_state_description' => 'Cree una cuota para empezar.',
            'has_payments_title' => 'No se puede borrar la cuota',
            'has_payments_body' => 'Tiene pagos cobrados, y se borrarían con ella. Bórralos antes en la pestaña Pagos.',
            'refused' => [
                'gone' => [
                    'title' => 'La cuota ya no existe',
                    'body' => 'Alguien la ha borrado mientras tanto. No se ha guardado nada.',
                ],
                'changed' => [
                    'title' => 'La cuota ha cambiado',
                    'body' => 'Alguien la ha cambiado mientras tenías la ventana abierta y no se ha guardado nada. Cierra la ventana y vuelve a abrirla para ver cómo está.',
                ],
                'changed_not_deleted' => [
                    'title' => 'La cuota ha cambiado',
                    'body' => 'Alguien la ha cambiado mientras tenías la ventana abierta y no se ha borrado. Mira cómo está antes de borrarla.',
                ],
            ],
        ],
        'fees' => [
            'title' => 'Pagos',
            'create' => 'Nuevo pago',
            'edit' => 'Editar pago',
            'record_payment' => 'Registrar pago',
            'payment_recorded' => 'Pago registrado',
            'shown' => [
                'paid' => 'Pagado el :day',
                'pending' => 'Pendiente, vence el :day',
                'overdue' => 'Venció el :day',
                'delete_paid' => 'Este pago está cobrado: al borrarlo se anula el cobro.',
            ],
            'refused' => [
                'gone' => [
                    'title' => 'El pago ya no existe',
                    'body' => 'Alguien lo ha borrado mientras tanto, o ha borrado su cuota. No se ha guardado nada.',
                ],
                'changed' => [
                    'title' => 'El pago ha cambiado',
                    'body' => 'Alguien lo ha cambiado mientras tenías la ventana abierta y no se ha guardado nada. Ciérrala y vuelve a abrirla para ver cómo está.',
                ],
                'changed_not_deleted' => [
                    'title' => 'El pago ha cambiado',
                    'body' => 'Alguien lo ha cambiado mientras tenías la ventana abierta y no se ha borrado. Mira cómo está antes de borrarlo.',
                ],
                'already_paid' => [
                    'title' => 'Este pago ya está cobrado',
                    'body' => 'Alguien ha registrado el cobro mientras tenías la ventana abierta. No se ha guardado nada.',
                ],
                'wrong_currency' => [
                    'title' => 'No se ha registrado el pago',
                    'body' => 'Su moneda no es un código de tres letras. Corrígela en Editar y vuelve a registrar el pago.',
                ],
            ],
            'empty_state_description' => 'Añada un pago para empezar.',
            'delete_confirmation_check' => 'Entiendo que el pago se borrará y que no se puede deshacer.',
            'columns' => [
                'due_date' => 'Vencimiento',
                'payment_status' => 'Estado',
                'paid_at' => 'Pagado el',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    */
    'permissions' => [
        'members' => [
            'view_any' => 'Ver listado de socios',
            'view' => 'Ver socio',
            'create' => 'Crear socio',
            'update' => 'Editar socio',
            'delete' => 'Eliminar socio',
            'view_blocked' => 'Ver fichas bloqueadas',
            'view_blocked_help' => 'Ver las fichas de quien ha dejado la asociación. Con "Editar socio", también reactivarlas y corregir su fecha de baja. La ley las reserva para atender a jueces, fiscales y administraciones. También necesita "Ver listado de socios".',
            'anonymize' => 'Vaciar fichas de baja',
            'anonymize_help' => 'Quitar el nombre, el contacto y las notas de una ficha de baja antes de que termine su plazo, cuando la persona lo pide. No se puede deshacer. También necesita "Ver listado de socios" y "Ver fichas bloqueadas".',
            'import' => 'Importar socios',
            'import_help' => 'Dar de alta socios en bloque desde un fichero .csv o .xlsx, con su cuota actual, y vincularlos por email con sus cuentas.',
        ],
        'memberships' => [
            'view_any' => 'Ver listado de cuotas',
            'view' => 'Ver cuota',
            'create' => 'Crear cuota',
            'update' => 'Editar cuota',
            'delete' => 'Eliminar cuota',
        ],
        'fee_structures' => [
            'view_any' => 'Ver listado de tarifas',
            'view' => 'Ver tarifa',
            'create' => 'Crear tarifa',
            'update' => 'Editar tarifa',
            'delete' => 'Eliminar tarifa',
        ],
        'fees' => [
            'view_any' => 'Ver los pagos de los socios',
            'manage' => 'Gestionar los pagos de los socios',
            'manage_help' => 'Crear pagos, registrar cobros, editarlos y borrarlos en la pestaña Pagos de la ficha del socio.',
        ],
        'settings' => [
            'group' => 'Configuración',
            'manage' => 'Gestionar la configuración del módulo',
            'manage_help' => 'Incluye la asignación automática del rol de socio y los tipos de socio permanentes: decide quién recibe el rol de socio.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Activity (years as a member)
    |--------------------------------------------------------------------------
    */
    'activity' => [
        'year_label' => 'Años como socio',
        'year_title' => 'Socio en :year',
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment source (core's payment sources contract)
    |--------------------------------------------------------------------------
    */
    'payment_source' => [
        'label' => 'Cuotas de socios',
        'concept' => 'Cuota :years',
        'neutral_title' => 'Cuota de socio',
    ],

    /*
    |--------------------------------------------------------------------------
    | Member import
    |--------------------------------------------------------------------------
    */
    'import' => [
        'columns' => [
            'first_name' => 'Nombre',
            'last_name' => 'Apellidos',
            'email' => 'Email',
            'phone' => 'Teléfono',
            'birth_date' => 'Fecha de nacimiento',
            'address' => 'Dirección',
            'member_type' => 'Tipo de socio',
            'joined_at' => 'Fecha de alta',
            'member_number' => 'Número de socio',
            'notes' => 'Notas',
            'period_type' => 'Tipo de periodo',
            'period_start' => 'Inicio del periodo',
            'period_end' => 'Fin del periodo',
            'fee_amount' => 'Importe',
            'fee_due_date' => 'Vencimiento',
            'fee_paid_at' => 'Pagada el',
            'payment_method' => 'Forma de pago',
            'payment_reference' => 'Referencia',
        ],
        'last_separator' => ' y ',
        'action' => [
            'label' => 'Importar socios',
            'heading' => 'Importar socios',
            'description' => 'Da de alta socios desde un fichero .csv o .xlsx, con su cuota actual. Antes de importar verás cuántos se crearán y qué filas se saltarán, tienen errores o se vincularán a una cuenta.',
            'submit' => 'Importar',
        ],
        'steps' => [
            'file' => 'Fichero',
            'preview' => 'Vista previa',
        ],
        'fields' => [
            'file' => 'Fichero de socios',
            'file_help' => 'Un .csv o .xlsx de 2 MB como máximo y 1000 filas como mucho, con una fila de cabeceras. Solo Nombre y Apellidos son obligatorios.',
            'file_too_large' => 'El fichero no puede ocupar más de 2 MB.',
            'link_by_email' => 'Vincular por email con cuentas verificadas',
            'link_by_email_help' => 'Cada socio nuevo se vincula a la única cuenta activa y verificada con su email que no tenga ya una ficha. Si la cuenta recibe el rol de socio, se activan también sus roles que exigen ser socio. Si alguno exige doble factor y la cuenta no lo tiene, esa persona recibe un aviso para activarlo.',
        ],
        'template' => [
            'label' => 'Descargar la plantilla',
            'file_name' => 'plantilla-socios.xlsx',
            'sheet_name' => 'Socios',
            'example_address' => 'Calle Mayor 1, 28001 Madrid',
            'example_reference' => 'TRF-0001',
        ],
        'preview' => [
            'no_file' => 'Sube un fichero para ver la vista previa.',
            'new' => '{1} Se creará :count socio|[2,*] Se crearán :count socios|[0] No se creará ningún socio',
            'duplicate' => '{1} :count ya existe y se saltará|[2,*] :count ya existen y se saltarán',
            'invalid' => '{1} :count fila tiene errores|[2,*] :count filas tienen errores',
            'linked' => '{1} :count se vinculará a una cuenta|[2,*] :count se vincularán a una cuenta',
            'ready' => 'Pulsa "Importar" para crearlos.',
            'blocked_by_errors' => 'No se importará nada mientras haya filas con errores. Corrígelas en el fichero y vuelve a subirlo.',
            'nothing_new' => 'No hay ningún socio nuevo que importar.',
            'too_many_rows' => 'El fichero tiene más de :max filas. Divídelo en varios.',
            'repeated_columns' => 'Hay dos cabeceras para la misma columna (:columns). Deja solo una y vuelve a subir el fichero.',
            'unknown_columns' => 'Estas columnas no se reconocen y no se importarán: :columns.',
            'table_heading' => 'Filas que no se crearán o que se vincularán a una cuenta',
            'no_name' => 'Sin nombre',
            'links_to' => 'Se vinculará a la cuenta de :account.',
            'columns' => [
                'line' => 'Fila',
                'member' => 'Socio',
                'outcome' => 'Qué pasará',
            ],
            'status' => [
                'new' => 'Se creará',
                'duplicate' => 'Ya existe',
                'invalid' => 'Con errores',
            ],
            'duplicate_reason' => [
                'member_number' => 'Ya hay un socio con este número de socio.',
                'email' => 'Ya hay un socio con este email.',
            ],
        ],
        'notifications' => [
            'imported_title' => '{1} Se ha importado :count socio|[2,*] Se han importado :count socios',
            'skipped' => '{1} :count fila se ha saltado porque el socio ya existía.|[2,*] :count filas se han saltado porque los socios ya existían.',
            'linked' => '{1} :count socio se ha vinculado a su cuenta.|[2,*] :count socios se han vinculado a su cuenta.',
            'not_imported_title' => 'No se ha importado ningún socio',
            'busy_title' => 'Hay otra importación en marcha',
            'busy_body' => 'No se ha importado nada. Vuelve a intentarlo en un momento.',
            'failed_title' => 'No se ha podido guardar la importación',
            'failed_body' => 'No se ha creado ningún socio. Vuelve a intentarlo y, si se repite, avisa a la administración del sitio.',
            'unreadable_title' => 'No se ha podido leer el fichero',
            'not_allowed_title' => 'No puedes importar socios',
            'not_allowed_body' => 'No se ha importado nada.',
            'template_failed_title' => 'No se ha podido preparar la plantilla',
            'template_failed_body' => 'Vuelve a intentarlo en un momento.',
        ],
        'busy' => 'Ya hay otra importación de socios en marcha. Inténtalo de nuevo en un momento.',
        'link_skipped' => [
            'would_remove_association_role' => 'No se vincula a la cuenta: perdería el rol de socio que ya tiene, porque esta ficha no tiene un periodo en curso.',
        ],
        'errors' => [
            'required' => 'Falta este dato.',
            'too_long' => 'Admite como mucho :max caracteres.',
            'email' => 'No es un email válido.',
            'date' => 'Escribe la fecha como 31/12/2025 o 2025-12-31.',
            'future_date' => 'No puede ser una fecha futura.',
            'member_type' => 'No es un tipo de socio. Usa uno de estos: :options.',
            'period_type' => 'No es un tipo de periodo. Usa uno de estos: :options.',
            'payment_method' => 'No es una forma de pago. Usa una de estas: :options.',
            'member_number' => 'Escribe el número como AAAA-NNNN, por ejemplo 2025-0001.',
            'member_numbers_exhausted' => 'No quedan números de socio libres en :year.',
            'repeated_in_file' => 'Se repite en las filas :lines.',
            'amount' => 'Escribe el importe como 25, 25,00 o 25.00, sin signo negativo.',
            'fee_needs_period' => 'La cuota necesita un periodo: indica su inicio, su fin o su tipo.',
            'period_type_required' => 'Indica el tipo de periodo: las fechas no encajan con ninguno.',
            'period_end_before_start' => 'El fin del periodo no puede ser anterior a su inicio.',
            'period_end_required' => 'Indica el fin del periodo: no se puede deducir de su inicio.',
            'paid_at_required' => 'Indica la fecha de pago para guardar la forma de pago o la referencia.',
            'fee_currency' => 'La tarifa por defecto de este tipo de socio y periodo tiene una moneda no válida. Corrígela en Tarifas.',
        ],
    ],
];
