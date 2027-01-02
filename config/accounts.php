<?php

return [
    // Anything without a vendor's credit days is due this many days after its date.
    'days_to_pay' => 7,

    // Lets entries be changed and deleted at any stage. Only for test computers: see App\Support\TestingMode.
    'testing_mode' => (bool) env('ACCOUNTS_TESTING_MODE', false),

    // Testing mode is never on at this address.
    'live_site' => 'erp.ravionvertex.com',

    // Contractor labour from this date on is listed until it is billed.
    'starts_on' => '2027-01-01',

    'categories' => [
        'Materials', 'Auto and transport', 'Hamali and loading', 'Fuel', 'Food and tea',
        'Tools and repairs', 'Machinery hire', 'Rent', 'Electricity', 'Water', 'Internet',
        'Phone', 'Salary', 'Office', 'Other',
    ],
];
