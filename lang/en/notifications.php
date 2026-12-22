<?php

declare(strict_types=1);

return [
    // Button of the notices sent to an account: it opens the member tab of the account settings
    'see_situation' => 'See your membership',

    /*
    |--------------------------------------------------------------------------
    | Membership expiring notification
    |--------------------------------------------------------------------------
    */
    'membership_expiring' => [
        'subject' => 'Your membership is about to expire',
        'greeting' => 'Hello :name,',
        'line1' => 'Your membership will expire in :days days (on :date).',
        'line2' => 'To renew it, get in touch with the association.',
        'action' => 'Contact the association',
        'salutation' => 'Thank you for being part of our association.',
        'site' => [
            'title' => 'Your membership expires soon',
            'body' => 'Expires in :days days (on :date). Get in touch with the association to renew it.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Membership expired notification
    |--------------------------------------------------------------------------
    */
    'membership_expired' => [
        'subject' => 'Your membership has expired',
        'greeting' => 'Hello :name,',
        'line1' => 'Your membership expired on :date.',
        'line2' => 'To renew it and keep your member benefits, get in touch with the association.',
        'action' => 'Contact the association',
        'salutation' => 'We hope to see you soon.',
        'site' => [
            'title' => 'Your membership has expired',
            'body' => 'Expired on :date. Get in touch with the association to renew it.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment overdue notification
    |--------------------------------------------------------------------------
    */
    'payment_overdue' => [
        'subject' => 'Payment overdue',
        'greeting' => 'Hello :name,',
        'line1' => 'You have a fee of :amount due on :date that has not been paid yet.',
        'line2' => 'The payment is :days days overdue.',
        'line3' => 'If you have already paid it, you can ignore this message. If in doubt, get in touch with the association.',
        'action' => 'Contact the association',
        'salutation' => 'Thank you for your cooperation.',
        'site' => [
            'title' => 'You have a fee pending payment',
            'body' => 'Fee of :amount due on :date, :days days overdue.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Command output
    |--------------------------------------------------------------------------
    */
    'command' => [
        'processing' => 'Processing expired memberships...',
        'expired_processed' => 'Memberships marked as expired',
        'expiring_notified' => 'Expiring notifications sent',
        'overdue_dispatched' => 'Overdue fee events dispatched',
    ],

    /*
    |--------------------------------------------------------------------------
    | Editable mails (memberships#113): names and help shown in the panel's
    | mail content page, and the preview's sample data
    |--------------------------------------------------------------------------
    */
    'editable' => [
        'variants' => [
            'account' => 'Member with an account',
            'address' => 'Member without an account (email address only)',
        ],
        'sample_name' => 'Jane Doe',
        'sample_amount' => '30,00 €',
        'placeholders' => [
            'name' => 'Member name',
            'end_date' => 'Membership end date',
            'days_left' => 'Days left until it expires',
            'amount' => 'Fee amount',
            'due_date' => 'Fee due date',
            'days_overdue' => 'Days the payment is overdue',
            'situation_url' => 'Link to the membership situation (with an account, the "Membership" tab of the account settings or, without one, the "About us" page)',
        ],
        'membership_expiring' => [
            'label' => 'Membership expiring',
            'description' => 'Notice members get a few days before their membership expires.',
        ],
        'membership_expired' => [
            'label' => 'Membership expired',
            'description' => 'Notice members get when their membership has expired.',
        ],
        'payment_overdue' => [
            'label' => 'Overdue fee',
            'description' => 'Reminder to members with an unpaid overdue fee.',
        ],
    ],
];
