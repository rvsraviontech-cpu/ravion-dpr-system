<?php

return [
    // A bill above this amount needs the CEO's approval. It counts the whole bill, not each payment.
    'approval_limit' => 2000,

    // Anything without a vendor's credit days is due this many days after its date.
    'days_to_pay' => 7,

    // Contractor labour from this date on is listed until it is billed.
    'starts_on' => '2027-01-01',

    'categories' => [
        'Auto and transport', 'Hamali and loading', 'Fuel', 'Food and tea', 'Small materials',
        'Tools and repairs', 'Machinery hire', 'Rent', 'Electricity and water', 'Salary', 'Office', 'Other',
    ],
];
