<?php

declare(strict_types=1);

return [
    // Button of the notices sent to an account: it opens the member tab of the account settings
    'see_situation' => 'Ver tu situación de socio',

    /*
    |--------------------------------------------------------------------------
    | Membership expiring notification
    |--------------------------------------------------------------------------
    */
    'membership_expiring' => [
        'subject' => 'Tu membresía está a punto de expirar',
        'greeting' => '¡Hola, :name!',
        'line1' => 'Tu membresía expirará en :days días (el :date).',
        'line2' => 'Para renovarla, ponte en contacto con la asociación.',
        'action' => 'Contactar con la asociación',
        'salutation' => 'Gracias por ser parte de nuestra asociación.',
        'site' => [
            'title' => 'Tu membresía expira pronto',
            'body' => 'Expira en :days días (el :date). Ponte en contacto con la asociación para renovarla.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Membership expired notification
    |--------------------------------------------------------------------------
    */
    'membership_expired' => [
        'subject' => 'Tu membresía ha expirado',
        'greeting' => '¡Hola, :name!',
        'line1' => 'Tu membresía ha expirado el :date.',
        'line2' => 'Para renovarla y seguir disfrutando de las ventajas de socio, ponte en contacto con la asociación.',
        'action' => 'Contactar con la asociación',
        'salutation' => 'Esperamos verte pronto.',
        'site' => [
            'title' => 'Tu membresía ha expirado',
            'body' => 'Expiró el :date. Ponte en contacto con la asociación para renovarla.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment overdue notification
    |--------------------------------------------------------------------------
    */
    'payment_overdue' => [
        'subject' => 'Cuota pendiente de pago',
        'greeting' => '¡Hola, :name!',
        'line1' => 'Tienes una cuota de :amount con fecha de vencimiento :date que aún no ha sido abonada.',
        'line2' => 'El pago tiene :days días de retraso.',
        'line3' => 'Si ya la has pagado, puedes ignorar este mensaje. Si tienes dudas, ponte en contacto con la asociación.',
        'action' => 'Contactar con la asociación',
        'salutation' => 'Gracias por tu colaboración.',
        'site' => [
            'title' => 'Tienes una cuota pendiente de pago',
            'body' => 'Cuota de :amount con vencimiento el :date, con :days días de retraso.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Command output
    |--------------------------------------------------------------------------
    */
    'command' => [
        'processing' => 'Procesando membresías expiradas...',
        'expired_processed' => 'Membresías marcadas como expiradas',
        'expiring_notified' => 'Notificaciones de expiración enviadas',
        'overdue_dispatched' => 'Eventos de cuotas vencidas despachados',
    ],

    /*
    |--------------------------------------------------------------------------
    | Editable mails (memberships#113): names and help shown in the panel's
    | «Contenido de los correos» page, and the preview's sample data
    |--------------------------------------------------------------------------
    */
    'editable' => [
        'variants' => [
            'account' => 'Socio con cuenta',
            'address' => 'Socio sin cuenta (solo dirección de correo)',
        ],
        'sample_name' => 'Ana García',
        'sample_amount' => '30,00 €',
        'placeholders' => [
            'name' => 'Nombre del socio',
            'end_date' => 'Fecha de expiración de la membresía',
            'days_left' => 'Días que faltan para que expire',
            'amount' => 'Importe de la cuota',
            'due_date' => 'Fecha de vencimiento de la cuota',
            'days_overdue' => 'Días de retraso del pago',
            'situation_url' => 'Enlace a la situación de socio (con cuenta, la pestaña "Socio" de Ajustes de la cuenta y, sin cuenta, la página "Nosotros")',
        ],
        'membership_expiring' => [
            'label' => 'Membresía por expirar',
            'description' => 'Aviso que reciben los socios unos días antes de que expire su membresía.',
        ],
        'membership_expired' => [
            'label' => 'Membresía expirada',
            'description' => 'Aviso que reciben los socios cuando su membresía ha expirado.',
        ],
        'payment_overdue' => [
            'label' => 'Cuota atrasada',
            'description' => 'Recordatorio a los socios con una cuota vencida sin pagar.',
        ],
    ],
];
