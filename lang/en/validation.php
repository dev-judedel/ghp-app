<?php

/*
 * Plain-language overrides for validation messages.
 *
 * Only the keys below are overridden; every other message still comes from
 * Laravel's built-in validation file. "attributes" turns internal field names
 * (division_id, or_no ...) into the words staff see on screen, so a message
 * reads "Please select a valid division." instead of "The selected division_id
 * is invalid."
 */
return [
    'custom' => [
        'division_id' => [
            'exists' => 'Please select a valid division.',
        ],
        'department_id' => [
            'exists' => 'Please select a department that belongs to the chosen division.',
        ],
        'member_type' => [
            'required' => 'Please choose whether this member is an Employee or an Agent.',
            'in' => 'Please choose whether this member is an Employee or an Agent.',
        ],
        'role' => [
            'required' => 'Please assign a role to this user.',
            'in' => 'Please choose one of the available roles.',
        ],
        'payment_method' => [
            'required' => 'Please choose how the payment was made.',
            'in' => 'Please choose one of the available payment methods.',
        ],
    ],

    'attributes' => [
        'code' => 'member code',
        'old_code' => 'old member code',
        'user_code' => 'user code',
        'email' => 'email address',
        'member_type' => 'member type',
        'last_name' => 'last name',
        'first_name' => 'first name',
        'middle_name' => 'middle name',
        'birthdate' => 'birthdate',
        'civil_status' => 'civil status',
        'apply_date' => 'application date',
        'deduction_start_date' => 'deduction start date',
        'resignation_date' => 'resignation date',
        'ghp_amount' => 'GHP amount',
        'division_id' => 'division',
        'department_id' => 'department',
        'is_active' => 'status',
        'or_no' => 'OR number',
        'or_date' => 'OR date',
        'or_amount' => 'claim amount',
        'hospital_name' => 'hospital name',
        'reject_reason' => 'rejection reason',
        'payment_date' => 'payment date',
        'payment_method' => 'payment method',
        'payment_reference' => 'payment reference',
        'check_number' => 'check number',
        'request_reference' => 'request reference',
        'password_confirmation' => 'password confirmation',
        'from_date' => 'start date',
        'to_date' => 'end date',
    ],
];
