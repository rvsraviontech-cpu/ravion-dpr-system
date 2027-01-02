<?php

return [
    // Materials and the charges on a delivery are paid without the CEO up to this amount. Every other
    // bill needs the CEO's approval, whatever the amount. It counts the whole bill, not each payment.
    'approval_limit' => 2000,

    // Anything without a vendor's credit days is due this many days after its date.
    'days_to_pay' => 7,

    // Contractor labour from this date on is listed until it is billed.
    'starts_on' => '2027-01-01',

    'categories' => [
        'Materials', 'Auto and transport', 'Hamali and loading', 'Fuel', 'Food and tea',
        'Tools and repairs', 'Machinery hire', 'Rent', 'Electricity', 'Water', 'Internet',
        'Phone', 'Salary', 'Office', 'Other',
    ],
];
