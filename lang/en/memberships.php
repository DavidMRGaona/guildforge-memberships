<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Navigation & UI Labels
    |--------------------------------------------------------------------------
    */
    'navigation' => [
        'members' => 'Members',
        'memberships' => 'Memberships',
        'fee_structures' => 'Fee structures',
        'settings' => 'Members',
    ],

    'model' => [
        'member' => [
            'singular' => 'member',
            'plural' => 'Members',
        ],
        'membership' => [
            'singular' => 'membership',
            'plural' => 'memberships',
        ],
        'fee' => [
            'singular' => 'payment',
            'plural' => 'payments',
        ],
        'fee_structure' => [
            'singular' => 'fee structure',
            'plural' => 'Fee structures',
        ],
    ],

    'pages' => [
        'create_member' => 'Create member',
        'edit_member' => 'Edit member',
        'blocked_member' => 'Blocked record',
        'create_membership' => 'Create membership',
        'edit_membership' => 'Edit membership',
        'create_fee_structure' => 'Create fee structure',
        'edit_fee_structure' => 'Edit fee structure',
    ],

    /*
    |--------------------------------------------------------------------------
    | Form Fields
    |--------------------------------------------------------------------------
    */
    'fields' => [
        'member_number' => 'Member number',
        'first_name' => 'First name',
        'last_name' => 'Last name',
        'full_name' => 'Full name',
        'email' => 'Email',
        'email_is_shared' => 'Several people use this email',
        'email_is_shared_help' => 'Tick it if it is a family address, or a parent\'s. That way the data of this record is neither handed over nor erased for whoever asks with that email alone.',
        'phone' => 'Phone',
        'birth_date' => 'Birth date',
        'address' => 'Address',
        'member_type' => 'Member type',
        'status' => 'Status',
        'user_id' => 'Linked user',
        'user_id_help' => 'System user linked to this member',
        'notes' => 'Notes',
        'notes_help' => 'The person can read these notes if they ask for a copy of their data.',
        'joined_at' => 'Joined date',
        'status_help' => 'With "Inactive" or "Expelled" the person is no longer a member and their record is blocked: it leaves the lists and only whoever has the permission sees it.',
        'left_on' => 'Leaving date',
        'left_on_help' => 'If you leave it empty, today is saved. The retention period counts from it.',
        'left_on_estimated_help' => 'It is an estimated date, because nobody kept the exact day. The retention period counts from it.',
        'left_on_before_joining' => 'The leaving date cannot be before the joining date.',
        'retention_over' => 'I understand that the retention period of this record is over or ends tonight: it will be anonymized in the next nightly run, unless it has a membership that has not ended, and its data cannot be recovered.',
        'retention_over_unreadable' => 'Right now it cannot be read whether there is a retention period. I understand that, if there is and it is over or ends tonight for somebody who left that day, the record will be anonymized in the next nightly run, unless it has a membership that has not ended, and its data cannot be recovered.',
        'retention_over_required' => 'Tick the box to go on, or change the leaving date.',
        'blocked' => 'Blocked record',
        'created_at' => 'Created',
        'start_date' => 'Start date',
        'end_date' => 'End date',
        'period_type' => 'Period type',
        'amount' => 'Amount',
        'currency' => 'Currency',
        'currency_help' => 'ISO 4217 code (e.g., EUR, USD)',
        'currency_invalid' => 'The currency code must be three letters (e.g., EUR).',
        'due_date' => 'Due date',
        'paid_at' => 'Paid at',
        'payment_method' => 'Payment method',
        'transaction_reference' => 'Transaction reference',
        'membership' => 'Membership',
        'membership_help' => 'The amount is filled in with the default fee for this member type and period, if there is one. You can change it.',
        'is_paid' => 'Already paid',
        'paid_on' => 'Payment date',
        'payment_status' => 'Payment status',
        'valid_from' => 'Valid from',
        'valid_until' => 'Valid until',
        'valid_until_help' => 'Leave empty for indefinite validity',
        'is_default' => 'Default',
        'is_default_help' => 'The usual fee for this member type and period. There can only be one per member type and period type: marking this one unmarks the previous one.',
        'description' => 'Description',
        'activated_at' => 'Activated at',
    ],

    /*
    |--------------------------------------------------------------------------
    | Sections
    |--------------------------------------------------------------------------
    */
    'sections' => [
        'personal_data' => 'Personal data',
        'contact_data' => 'Contact data',
        'status' => 'Status and linking',
        'fee_structure_data' => 'Fee structure data',
        'validity' => 'Validity',
        'additional_info' => 'Additional information',
        'memberships' => 'Memberships',
    ],

    'tabs' => [
        'member_data' => 'Member data',
    ],

    /*
    |--------------------------------------------------------------------------
    | Filters
    |--------------------------------------------------------------------------
    */
    'filters' => [
        'member_type' => 'Member type',
        'status' => 'Status',
        'period_type' => 'Period type',
        'blocked' => 'Blocked records',
        'blocked_without' => 'Without blocked records',
        'blocked_only' => 'Only blocked records',
        'blocked_estimated_day' => 'Only with an estimated leaving date',
        'blocked_with' => 'Every record',
    ],

    'actions' => [
        'view_blocked' => 'View record',
        'reactivate' => 'Reactivate',
        'reactivate_description' => 'The person is an active member again, with their number, memberships and payments. Their record is no longer blocked.',
        'reactivated' => 'Member reactivated',
        'not_reactivated' => 'The record has not been reactivated',
        'not_reactivated_description' => 'It has changed in the meantime, or it no longer has the data of the person. Open it again to see how it is.',
    ],

    /*
    |--------------------------------------------------------------------------
    | Status Labels
    |--------------------------------------------------------------------------
    */
    'status' => [
        'indefinite' => 'Indefinite',
        'deleted' => 'Deleted',
        'anonymized' => 'Anonymized',
        'estimated_day' => 'Estimated',
    ],

    /*
    |--------------------------------------------------------------------------
    | Enums
    |--------------------------------------------------------------------------
    */
    'enums' => [
        'member_type' => [
            'regular' => 'Regular',
            'student' => 'Student',
            'senior' => 'Senior',
            'honorary' => 'Honorary',
            'founder' => 'Founder',
        ],
        'member_status' => [
            'active' => 'Active',
            'inactive' => 'Inactive',
            'suspended' => 'Suspended',
            'expelled' => 'Expelled',
        ],
        'membership_status' => [
            'pending' => 'Pending',
            'active' => 'Active',
            'expired' => 'Expired',
            'cancelled' => 'Cancelled',
        ],
        'membership_period_type' => [
            'calendar_year' => 'Calendar year',
            'academic_year' => 'Academic year',
            'rolling' => 'Rolling',
        ],
        'payment_method' => [
            'cash' => 'Cash',
            'bank_transfer' => 'Bank transfer',
            'card' => 'Card',
            'other' => 'Other',
        ],
        'payment_status' => [
            'paid' => 'Paid',
            'pending' => 'Pending',
            'overdue' => 'Overdue',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Widgets
    |--------------------------------------------------------------------------
    */
    'widgets' => [
        'day_count' => '{1} :count day|[0,*] :count days',
        'stats' => [
            'total_members' => 'Total members',
            'total_members_description' => 'Not counting those who left',
            'active_members' => 'Active members',
            'active_members_description' => 'Members with active status',
            'members_with_membership' => 'With active membership',
            'members_with_membership_description' => 'Members with current membership',
            'pending_payments' => 'Pending payments',
            'pending_payments_description' => 'Unpaid fees',
        ],
        'expiring_memberships' => [
            'title' => 'Memberships expiring soon',
            'member' => 'Member',
            'end_date' => 'End date',
            'days_remaining' => 'Days remaining',
            'view_member' => 'View member',
        ],
        'overdue_fees' => [
            'title' => 'Overdue unpaid fees',
            'member' => 'Member',
            'amount' => 'Amount',
            'due_date' => 'Due date',
            'days_overdue' => 'Days overdue',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    */
    'settings' => [
        'title' => 'Module settings',
        'sections' => [
            'membership_period' => 'Membership period settings',
            'role_integration' => 'Role integration',
            'permanent_members' => 'Permanent members',
            'notifications' => 'Notifications',
        ],
        'fields' => [
            'default_period_type' => 'Default period type',
            'default_period_type_help' => 'Defines how membership start and end dates are calculated',
            'academic_start_month' => 'Academic year start month',
            'academic_start_month_help' => 'Only applies if period type is academic year',
            'enable_role_assignment' => 'Assign role automatically',
            'enable_role_assignment_help' => 'Grants the association member role (chosen in Site settings → Authentication) to the linked user while their record is active and they have an active membership in force or a permanent type, and removes it when they no longer qualify',
            'permanent_member_types' => 'Permanent member types',
            'permanent_member_types_help' => 'While their record is active, members of these types hold the association member role without a membership and are left out of expiry warnings and overdue fees. After changing the list, run memberships:sync-roles to update the roles',
            'expiration_warning_days' => 'Warning days before expiration',
            'expiration_warning_days_help' => 'Days before expiration to send notification',
            'send_expired_email' => 'Notify expired memberships',
            'send_expired_email_help' => 'Emails the member when their membership expires, unless they already renewed. Only memberships that expire after turning it on.',
            'send_overdue_email' => 'Notify overdue fees',
            'send_overdue_email_help' => 'Sends a monthly reminder for every unpaid overdue fee, old ones included (fees already checked this month wait for the next one). Before turning it on, check that paid fees are marked as paid.',
        ],
        'months' => [
            '1' => 'January',
            '2' => 'February',
            '3' => 'March',
            '4' => 'April',
            '5' => 'May',
            '6' => 'June',
            '7' => 'July',
            '8' => 'August',
            '9' => 'September',
            '10' => 'October',
            '11' => 'November',
            '12' => 'December',
        ],
        'saved' => 'Settings saved successfully',
    ],

    /*
    |--------------------------------------------------------------------------
    | Console Commands
    |--------------------------------------------------------------------------
    */
    'commands' => [
        'sync_roles' => [
            'disabled' => 'Association member role assignment is disabled in the module settings: nothing was changed.',
            'role_unavailable' => 'The association member role set in the core does not exist or cannot be used (Site settings → Authentication): nothing was changed.',
            'summary' => ':checked users checked, :added granted the role, :removed had the role removed',
            'dry_run' => 'Dry run: no role was changed.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fee Schedule (fees in force offered to other modules)
    |--------------------------------------------------------------------------
    */
    'fee_schedule' => [
        'labels' => [
            'regular' => 'Regular member fee',
            'student' => 'Student fee',
            'senior' => 'Senior member fee',
            'honorary' => 'Honorary member fee',
            'founder' => 'Founding member fee',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fee Structure Fields
    |--------------------------------------------------------------------------
    */
    'fee_structure' => [
        'fields' => [
            'member_type' => 'Member type',
            'period_type' => 'Period type',
            'amount' => 'Amount',
            'currency' => 'Currency',
            'valid_from' => 'Valid from',
            'valid_until' => 'Valid until',
            'description' => 'Description',
            'is_default' => 'Default',
            'proration_rules' => 'Proration rules',
        ],
        'default_moved_title' => 'Default fee changed',
        'default_moved' => 'The :amount fee valid from :date is no longer the default for ":member_type" in ":period_type".',
        'refused' => [
            'gone' => [
                'title' => 'The fee structure no longer exists',
                'body' => 'Somebody deleted it in the meantime. Nothing was saved.',
            ],
            'changed' => [
                'title' => 'The fee structure has changed',
                'body' => 'Somebody changed it since you opened it, and nothing was saved. Copy what you need and reload the page to see how it is.',
            ],
        ],
        'sections' => [
            'fee_data' => 'Fee data',
            'validity' => 'Validity',
            'additional' => 'Additional information',
        ],
    ],

    'leaving' => [
        'heading' => 'Mark this member as gone',
        'description' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it, and its retention period begins. When it ends, the record is anonymized. Reactivating it before brings it back with its history.',
        'confirm' => 'Mark as gone',
        'delete_description' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it, and its retention period begins. When it ends, the record is anonymized. Restoring it before brings it back with its history.',
        'description_no_end' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it. It will be kept without an end date, because the period of former members is off. Reactivating it brings it back with its history.',
        'delete_description_no_end' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it. It will be kept without an end date, because the period of former members is off. Restoring it brings it back with its history.',
        'description_unreadable' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it. Right now it cannot be read whether it will have a retention period. If it does, the record is anonymized when it ends. Reactivating it before brings it back with its history.',
        'delete_description_unreadable' => 'The record will be blocked: whoever lacks the "View blocked records" permission will no longer see it. Right now it cannot be read whether it will have a retention period. If it does, the record is anonymized when it ends. Restoring it before brings it back with its history.',
    ],

    'former_members' => [
        'hidden' => [
            'heading' => 'This list does not show every member',
            'description' => 'The records of former members (inactive, expelled or deleted) are still in the register, but they do not appear here nor in the search.',
        ],
        'shown' => [
            'heading' => 'The list is showing records of former members',
            'description' => 'They belong to people who are no longer members (inactive, expelled or deleted). They are still in the register, but they do not appear in the panel search.',
        ],
        'period' => 'They are kept for :period after leaving. Then each record keeps its number, dates and fees, without name, contact details or other personal data, and it cannot be undone.',
        'no_end' => 'They are kept without an end date, because the period of former members is off.',
        'unreadable' => 'Right now it cannot be read whether they have a retention period, nor how long it is. If they do, when it ends each record keeps its number, dates and fees, without name, contact details or other personal data, and it cannot be undone.',
        'units' => [
            'days' => '{1} :count day|[2,*] :count days',
            'years' => '{1} :count year|[2,*] :count years',
        ],
        'count' => '{0} There are none now.|{1} There is :count now.|[2,*] There are :count now.',
        'ask' => 'The administration looks after them.',
        'show' => 'See former members',
        'hide' => 'Hide former members',
        'privacy' => 'Open Privacy',
        'record' => [
            'day' => 'It will lose its personal data on :day.',
            'over' => 'Its retention period has ended: it will lose its personal data in the next nightly run.',
            'no_end' => 'It is kept without an end date.',
            'unreadable' => 'Right now it cannot be read whether it has an end date.',
        ],
    ],

    'empty_record' => [
        'label' => 'Empty record',
        'heading' => 'Empty this former member\'s record',
        'description' => 'Do it only if the person has asked for their data to be deleted. The record will lose the name, contact details, address, date of birth and notes, and the notes and references of its fees and payments too. It will keep its number, dates, fees and amounts. It cannot be undone.',
        'check' => [
            'heading' => 'First, check whether the association needs to keep something',
            'description' => 'For example, if the person owes money or there is an open claim.',
        ],
        'account' => [
            'heading' => 'The record is linked to a web account',
            'description' => 'The link will be lost. The account will stay as it is.',
        ],
        'confirmation' => 'I understand that this data cannot be recovered and I have checked that the association does not need it',
        'outcomes' => [
            'emptied' => [
                'title' => 'Record emptied',
                'body' => 'It keeps its number, dates, fees and amounts.',
            ],
            'impersonating' => [
                'title' => 'A record cannot be emptied while impersonating',
                'body' => 'Go back to your account to do it. Nothing was changed.',
            ],
            'gone' => [
                'title' => 'The record no longer exists',
                'body' => 'Somebody deleted it meanwhile. Nothing was changed.',
            ],
            'still_member' => [
                'title' => 'This person is a member',
                'body' => 'Somebody brought their record back meanwhile. Nothing was changed.',
            ],
            'already_empty' => [
                'title' => 'The record was already empty',
                'body' => 'Somebody emptied it meanwhile, or its period ended.',
            ],
            'unfinished_membership' => [
                'title' => 'This record cannot be emptied yet',
                'body' => 'It has an active or pending membership that has not ended. Nothing was changed.',
            ],
        ],
    ],

    'correct_leaving_day' => [
        'label' => 'Correct the leaving date',
        'description' => 'Only the date changes. The person is still a former member, and their account and role stay as they are. This date tells on which days they were a member and from when the retention period counts.',
        'submit' => 'Save the date',
        'estimated' => [
            'heading' => ':day is an estimated date',
            'description' => 'Nobody kept the exact day this person left the association. Write the real day. If it is that very one, write it all the same: it will no longer be an estimate.',
        ],
        'real' => [
            'heading' => ':day is recorded as the real date',
            'description' => 'Change it only if it is not the day this person left the association.',
        ],
        'outcomes' => [
            'corrected' => [
                'title' => 'Leaving date saved',
                'body' => 'It is recorded as the real date.',
            ],
            'impersonating' => [
                'title' => 'The date cannot be corrected while only looking',
                'body' => 'Go back to your account to do it. Nothing has changed.',
            ],
            'gone' => [
                'title' => 'The record no longer exists',
                'body' => 'Somebody has deleted it in the meantime. Nothing has changed.',
            ],
            'still_member' => [
                'title' => 'This person is a member',
                'body' => 'Somebody has reactivated their record in the meantime. Nothing has changed.',
            ],
            'deleted' => [
                'title' => 'The record is deleted',
                'body' => 'Somebody has deleted it in the meantime. Restore it before correcting the date. Nothing has changed.',
            ],
            'anonymized' => [
                'title' => 'The record no longer has the data of the person',
                'body' => 'Somebody has emptied it in the meantime, or its period is over. Nothing has changed.',
            ],
            'changed' => [
                'title' => 'The leaving date has changed',
                'body' => 'Somebody has changed it since you opened the window and yours has not been saved. See which one it is now before correcting it.',
            ],
            'to_come' => [
                'title' => 'The leaving date cannot be in the future',
                'body' => 'Nothing has changed.',
            ],
            'before_joining' => [
                'title' => 'The leaving date cannot be before the joining date',
                'body' => 'Nothing has changed.',
            ],
            'retention_over' => [
                'title' => 'You have to confirm that the record may lose its data',
                'body' => 'With that date the record may lose its data in the next nightly run. Open the window again and tick the box. Nothing has changed.',
            ],
            'not_allowed' => [
                'title' => 'You are not allowed to correct this date',
                'body' => 'Nothing has changed.',
            ],
        ],
    ],

    'restore_record' => [
        'one' => [
            'impersonating' => [
                'title' => 'A record cannot be restored while only looking',
                'body' => 'Go back to your account to do it. Nothing has been changed.',
            ],
            'gone' => [
                'title' => 'The record no longer exists',
                'body' => 'Somebody has deleted it for good meanwhile. Nothing has been changed.',
            ],
            'anonymized' => [
                'title' => 'This record can no longer be restored',
                'body' => 'Somebody has emptied it meanwhile, or its period is over, and it no longer has the data of the person. Nothing has been changed.',
            ],
            'not_deleted' => [
                'title' => 'The record was already restored',
                'body' => 'Somebody has restored it meanwhile. Nothing has been changed.',
            ],
            'not_allowed' => [
                'title' => 'You may not restore this record',
                'body' => 'Nothing has been changed.',
            ],
        ],
        'several' => [
            'restored' => '{0} No record has been restored|{1} :count record of :total has been restored|[2,*] :count records of :total have been restored',
            'failed' => '{1} :count record could not be restored. Try again.|[2,*] :count records could not be restored. Try again.',
            'impersonating' => 'Records cannot be restored while only looking.',
            'gone' => '{1} :count record no longer exists.|[2,*] :count records no longer exist.',
            'anonymized' => '{1} :count record has not been restored: it no longer has the data of the person.|[2,*] :count records have not been restored: they no longer have the data of the person.',
            'not_deleted' => '{1} :count record was not deleted.|[2,*] :count records were not deleted.',
            'already_restored' => '{1} :count record was already restored.|[2,*] :count records were already restored.',
            'changed' => '{1} :count record has changed meanwhile and has not been restored.|[2,*] :count records have changed meanwhile and have not been restored.',
            'not_allowed' => '{1} You may not restore :count record.|[2,*] You may not restore :count records.',
        ],
    ],

    'blocked_exists' => [
        'title' => 'There is already a record with this email or this account',
        'body' => 'Check with the administration.',
        'confirm_heading' => 'There is a blocked record with this email',
        'confirm_description' => 'If it is the same person, cancel and reactivate their record: they will be back with their number and history. Go on only if it is somebody else who shares the email.',
        'confirm' => 'It is somebody else',
    ],

    'anonymous' => [
        'first_name' => 'Member',
        'last_name' => 'no. :number',
    ],

    'personal_data' => [
        'label' => 'Member record',
        'categories' => [
            'register' => [
                'label' => 'Name, surname, member number and type, and joining and leaving dates',
                'purpose' => 'Keep the register of members the law requires of the association.',
            ],
            'contact' => [
                'label' => 'Email, phone, address, date of birth and internal notes',
                'purpose' => 'Manage your membership of the association and communicate with you.',
            ],
            'fees' => [
                'label' => 'Membership periods, fees and payments',
                'purpose' => 'Manage the members\' fees and keep the accounts of the association.',
            ],
        ],
        'records' => [
            'member' => 'Member record :number',
            'period' => 'Period from :start to :end',
            'fee' => 'Fee due on :due',
        ],
        'unpaid' => 'Unpaid',
        'blocked_reason' => 'Blocked because you are no longer a member (art. 32 of Organic Law 3/2018).',
        'blocked_until' => 'It is kept until :day and then anonymized.',
        'blocked_until_unknown' => 'Right now we cannot tell you until when it is kept. If the association has a period for these records, it is anonymized when it ends.',
        'blocked_without_end' => 'The association keeps it without an end date.',
        'estimated_day' => ':day (estimated, the exact day is not known)',
        'notice' => 'Notice',
        'shared' => [
            'copy' => 'We cannot confirm which data is yours with this email. Write to the association to ask for your copy.',
            'erasure' => 'We cannot confirm which data is yours with this email, so nothing is changed. Write to the association so they can look into it. The date is how long they have to answer you (art. 12.3 GDPR).',
            // Only for whoever answers the request, in the panel
            'staff' => [
                'marked' => 'One member record has this email, with the box "Several people use this email" ticked. Search for the email in Members, with "Every record" in the filter "Blocked records", and check with the person whether it is theirs. If not, leave it alone. If it is and only they use the email, untick it and search for the email again in "Personal data". If others use it too, copy what that record holds by hand. To erase it, use "Empty record": only for a former member with no active or pending membership.',
                'of_account' => 'One member record has this email, but it belongs to a web account that has not verified it. Search for the email in Members, with "Every record" in the filter "Blocked records", and check with the person whether the record is theirs. If it is somebody else\'s, leave it alone. If it is theirs, deal with the rest of what this email has here and also open that account in Users and press "Personal data": the record comes out from there.',
                'several' => ':count member records have this email. Search for the email in Members, with "Every record" in the filter "Blocked records", and check with the person which ones are theirs. Leave the others alone. Copy by hand what theirs hold. If one is linked to their account, first open that account in Users and press "Personal data". To erase what a record holds, use "Empty record": only for a former member with no active or pending membership.',
            ],
        ],
        'retained' => [
            'member' => 'The association keeps your record because you are still listed as a member, and it must keep the register of its members (Organic Law 1/2002, art. 14) and its accounts. If you want to leave, you have to ask it to.',
            'former' => 'The association must keep the register of its members (Organic Law 1/2002, art. 14) and its accounts, also of those who left. Your record stays blocked and is anonymized when the period ends.',
        ],
        'retained_no_end' => [
            'member' => 'The association keeps your record because you are still listed as a member, and it must keep the register of its members (Organic Law 1/2002, art. 14) and its accounts. If you want to leave, you have to ask it to. It has decided to keep the records of those who leave too, without an end date.',
            'former' => 'The association must keep the register of its members (Organic Law 1/2002, art. 14) and its accounts, and it has decided to keep the records of those who left without an end date. Your record stays blocked. If you want your data deleted, ask the association.',
        ],
    ],

    'shared_address' => [
        'mark' => [
            'label' => 'Several people use this email',
            'description' => 'Whoever asks for their data with this email alone will not get that of this record, nor will it be erased. They will be told to write to the association.',
            'done' => 'Email marked as shared',
        ],
        'unmark' => [
            'label' => 'This email is only this person\'s',
            'description' => 'Do it only if you have checked that nobody else uses this email. Whoever has it verified in their account will be able to ask for a copy of the data of this record.',
            'done' => 'The email is no longer marked as shared',
        ],
    ],

    'member_refused' => [
        'gone' => [
            'title' => 'The member is deleted',
            'body' => 'Somebody deleted this member in the meantime. Nothing was saved.',
        ],
        'changed' => [
            'title' => 'The member has changed',
            'body' => 'Somebody changed the record since you opened it, and nothing was saved. Copy what you need and reload the page to see how it is.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Relation Managers
    |--------------------------------------------------------------------------
    */
    'relation_managers' => [
        'memberships' => [
            'title' => 'Memberships',
            'activated_at' => 'Activated',
            'empty_state_description' => 'Create a membership to get started.',
            'has_payments_title' => 'The membership cannot be deleted',
            'has_payments_body' => 'It has paid fees, which would be deleted with it. Delete them first in the Payments tab.',
            'refused' => [
                'gone' => [
                    'title' => 'The membership no longer exists',
                    'body' => 'Somebody deleted it in the meantime. Nothing was saved.',
                ],
                'changed' => [
                    'title' => 'The membership has changed',
                    'body' => 'Somebody changed it while you had the window open, and nothing was saved. Close the window and open it again to see how it is.',
                ],
                'changed_not_deleted' => [
                    'title' => 'The membership has changed',
                    'body' => 'Somebody changed it while you had the window open, and it was not deleted. See how it is before deleting it.',
                ],
            ],
        ],
        'fees' => [
            'title' => 'Payments',
            'create' => 'New payment',
            'edit' => 'Edit payment',
            'record_payment' => 'Record payment',
            'payment_recorded' => 'Payment recorded',
            'shown' => [
                'paid' => 'Paid on :day',
                'pending' => 'Pending, due on :day',
                'overdue' => 'Overdue, due on :day',
                'delete_paid' => 'This payment has been collected: deleting it annuls it.',
            ],
            'refused' => [
                'gone' => [
                    'title' => 'The payment no longer exists',
                    'body' => 'Somebody deleted it, or its membership, in the meantime. Nothing was saved.',
                ],
                'changed' => [
                    'title' => 'The payment has changed',
                    'body' => 'Somebody changed it while you had the window open, and nothing was saved. Close it and open it again to see how it is.',
                ],
                'changed_not_deleted' => [
                    'title' => 'The payment has changed',
                    'body' => 'Somebody changed it while you had the window open, and it was not deleted. See how it is before deleting it.',
                ],
                'already_paid' => [
                    'title' => 'This payment is already recorded',
                    'body' => 'Somebody recorded it while you had the window open. Nothing was saved.',
                ],
                'wrong_currency' => [
                    'title' => 'The payment was not recorded',
                    'body' => 'Its currency is not a three-letter code. Correct it in Edit and record the payment again.',
                ],
            ],
            'empty_state_description' => 'Add a payment to get started.',
            'delete_confirmation_check' => 'I understand that the payment will be deleted and that this cannot be undone.',
            'columns' => [
                'due_date' => 'Due',
                'payment_status' => 'Status',
                'paid_at' => 'Paid on',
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
            'view_any' => 'View members list',
            'view' => 'View member',
            'create' => 'Create member',
            'update' => 'Edit member',
            'delete' => 'Delete member',
            'view_blocked' => 'View blocked records',
            'view_blocked_help' => 'See the records of those who left the association. With "Edit member", also reactivate them and correct their leaving date. The law keeps them for judges, prosecutors and public administrations. It also needs "View members list".',
            'anonymize' => 'Empty records of former members',
            'anonymize_help' => 'Take the name, contact details and notes away from the record of a former member before its period ends, when the person asks for it. It cannot be undone. It also needs "View members list" and "View blocked records".',
            'import' => 'Import members',
            'import_help' => 'Add members in bulk from a .csv or .xlsx file, with their current fee, and link them to their accounts by email.',
        ],
        'memberships' => [
            'view_any' => 'View memberships list',
            'view' => 'View membership',
            'create' => 'Create membership',
            'update' => 'Edit membership',
            'delete' => 'Delete membership',
        ],
        'fee_structures' => [
            'view_any' => 'View fee structures list',
            'view' => 'View fee structure',
            'create' => 'Create fee structure',
            'update' => 'Edit fee structure',
            'delete' => 'Delete fee structure',
        ],
        'fees' => [
            'view_any' => 'View member payments',
            'manage' => 'Manage member payments',
            'manage_help' => 'Create payments, record what is paid, edit and delete them in the Payments tab of the member.',
        ],
        'settings' => [
            'group' => 'Settings',
            'manage' => 'Manage the module settings',
            'manage_help' => 'Includes the automatic association member role and the permanent member types: it decides who gets the association member role.',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Activity (years as a member)
    |--------------------------------------------------------------------------
    */
    'activity' => [
        'year_label' => 'Years as a member',
        'year_title' => 'Member in :year',
    ],

    /*
    |--------------------------------------------------------------------------
    | Payment source (core's payment sources contract)
    |--------------------------------------------------------------------------
    */
    'payment_source' => [
        'label' => 'Member fees',
        'concept' => 'Fee :years',
        'neutral_title' => 'Member fee',
    ],

    /*
    |--------------------------------------------------------------------------
    | Member import
    |--------------------------------------------------------------------------
    */
    'import' => [
        'columns' => [
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'email' => 'Email',
            'phone' => 'Phone',
            'birth_date' => 'Birth date',
            'address' => 'Address',
            'member_type' => 'Member type',
            'joined_at' => 'Joined on',
            'member_number' => 'Member number',
            'notes' => 'Notes',
            'period_type' => 'Period type',
            'period_start' => 'Period start',
            'period_end' => 'Period end',
            'fee_amount' => 'Amount',
            'fee_due_date' => 'Due date',
            'fee_paid_at' => 'Paid on',
            'payment_method' => 'Payment method',
            'payment_reference' => 'Reference',
        ],
        'last_separator' => ' and ',
        'action' => [
            'label' => 'Import members',
            'heading' => 'Import members',
            'description' => 'Adds members from a .csv or .xlsx file, with their current fee. Before importing you will see how many will be created and which rows will be skipped, have errors or will be linked to an account.',
            'submit' => 'Import',
        ],
        'steps' => [
            'file' => 'File',
            'preview' => 'Preview',
        ],
        'fields' => [
            'file' => 'Members file',
            'file_help' => 'A .csv or .xlsx of 2 MB and 1000 rows at most, with a header row. Only First name and Last name are required.',
            'file_too_large' => 'The file cannot be larger than 2 MB.',
            'link_by_email' => 'Link by email to verified accounts',
            'link_by_email_help' => 'Each new member is linked to the only active, verified account with their email that has no member record yet. If the account gets the association member role, its roles that require being an association member are activated too. If any of them requires two-factor authentication and the account does not have it, that person gets a notice to turn it on.',
        ],
        'template' => [
            'label' => 'Download the template',
            'file_name' => 'members-template.xlsx',
            'sheet_name' => 'Members',
            'example_address' => '1 Main Street, 28001 Madrid',
            'example_reference' => 'TRF-0001',
        ],
        'preview' => [
            'no_file' => 'Upload a file to see the preview.',
            'new' => '{1} :count member will be created|[2,*] :count members will be created|[0] No member will be created',
            'duplicate' => '{1} :count already exists and will be skipped|[2,*] :count already exist and will be skipped',
            'invalid' => '{1} :count row has errors|[2,*] :count rows have errors',
            'linked' => '{1} :count will be linked to an account|[2,*] :count will be linked to an account',
            'ready' => 'Press "Import" to create them.',
            'blocked_by_errors' => 'Nothing will be imported while any row has errors. Correct them in the file and upload it again.',
            'nothing_new' => 'There are no new members to import.',
            'too_many_rows' => 'The file has more than :max rows. Split it into several.',
            'repeated_columns' => 'Two headers stand for the same column (:columns). Leave only one and upload the file again.',
            'unknown_columns' => 'These columns are not recognized and will not be imported: :columns.',
            'table_heading' => 'Rows that will not be created or will be linked to an account',
            'no_name' => 'No name',
            'links_to' => 'It will be linked to the account of :account.',
            'columns' => [
                'line' => 'Row',
                'member' => 'Member',
                'outcome' => 'What will happen',
            ],
            'status' => [
                'new' => 'Will be created',
                'duplicate' => 'Already exists',
                'invalid' => 'With errors',
            ],
            'duplicate_reason' => [
                'member_number' => 'There is already a member with this member number.',
                'email' => 'There is already a member with this email.',
            ],
        ],
        'notifications' => [
            'imported_title' => '{1} :count member imported|[2,*] :count members imported',
            'skipped' => '{1} :count row was skipped because the member already existed.|[2,*] :count rows were skipped because the members already existed.',
            'linked' => '{1} :count member was linked to their account.|[2,*] :count members were linked to their accounts.',
            'not_imported_title' => 'No member was imported',
            'busy_title' => 'Another import is running',
            'busy_body' => 'Nothing was imported. Try again in a moment.',
            'failed_title' => 'The import could not be saved',
            'failed_body' => 'No member was created. Try again and, if it happens again, tell the site administrators.',
            'unreadable_title' => 'The file could not be read',
            'not_allowed_title' => 'You cannot import members',
            'not_allowed_body' => 'Nothing was imported.',
            'template_failed_title' => 'The template could not be prepared',
            'template_failed_body' => 'Try again in a moment.',
        ],
        'busy' => 'Another member import is running. Try again in a moment.',
        'link_skipped' => [
            'would_remove_association_role' => 'Not linked to the account: it would lose the association member role it holds, because this member has no running period.',
        ],
        'errors' => [
            'required' => 'This value is missing.',
            'too_long' => 'It takes :max characters at most.',
            'email' => 'This is not a valid email.',
            'date' => 'Write the date as 31/12/2025 or 2025-12-31.',
            'future_date' => 'It cannot be a future date.',
            'member_type' => 'This is not a member type. Use one of these: :options.',
            'period_type' => 'This is not a period type. Use one of these: :options.',
            'payment_method' => 'This is not a payment method. Use one of these: :options.',
            'member_number' => 'Write the number as YYYY-NNNN, for example 2025-0001.',
            'member_numbers_exhausted' => 'There are no free member numbers left in :year.',
            'repeated_in_file' => 'It is repeated in rows :lines.',
            'amount' => 'Write the amount as 25, 25,00 or 25.00, without a minus sign.',
            'fee_needs_period' => 'The fee needs a period: give its start, its end or its type.',
            'period_type_required' => 'Give the period type: the dates fit none.',
            'period_end_before_start' => 'The period cannot end before it starts.',
            'period_end_required' => 'Give the end of the period: it cannot be worked out from its start.',
            'paid_at_required' => 'Give the payment date to keep the payment method or the reference.',
            'fee_currency' => 'The default fee structure of this member type and period has an invalid currency. Correct it in Fee structures.',
        ],
    ],
];
