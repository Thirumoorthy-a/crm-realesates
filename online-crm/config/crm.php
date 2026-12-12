<?php

return [
    'sources' => [
        'Facebook Ads',
        'Instagram',
        'Google Ads',
        'Website',
        'IndiaMART',
        'JustDial',
        'Referral',
        'Walk-in',
        'WhatsApp',
        'Other',
        'Housing.com',
        'IndiaProperty',
        'Magicbricks',
        '99acres',
        'Nithrabhoomi',
        'OLX',
    ],
    'statuses' => ['New', 'Contacted', 'Qualified', 'Won', 'Lost'],
    'stages' => ['NEW', 'CONTACT_ATTEMPTED', 'CONTACTED', 'INTERESTED', 'SITE_VISIT_PLANNED', 'SITE_VISIT_COMPLETED', 'NEGOTIATION', 'BOOKED', 'CLOSED_WON', 'CLOSED_LOST', 'DISQUALIFIED'],
    'max_import_bytes' => 5 * 1024 * 1024,
    'max_import_rows' => 5000,
];
