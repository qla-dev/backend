<?php

// Product defaults, not a declaration of legal requirements. Never turn unreviewed research into a mandatory upload.
return [
    'version' => '2026-10-21-draft',
    'countries' => [
        'BA' => ['name' => 'Bosna i Hercegovina', 'language' => 'bs', 'currency' => 'BAM', 'timezone' => 'Europe/Sarajevo'],
        'HR' => ['name' => 'Hrvatska', 'language' => 'hr', 'currency' => 'EUR', 'timezone' => 'Europe/Zagreb'],
        'RS' => ['name' => 'Srbija', 'language' => 'sr', 'currency' => 'RSD', 'timezone' => 'Europe/Belgrade'],
    ],
    'capabilities' => ['customer', 'carrier', 'forwarder', 'warehouse', 'customs_representative', 'overseas_agent', 'driver'],
    'activities' => ['domestic', 'international', 'own_account'],
    // Suggested evidence for each business activity. Registration may also be shown by URL.
    'document_options' => [
        'customer' => ['registration', 'mandate', 'vat', 'customs_id'],
        'carrier' => ['registration', 'carrier_licence', 'vehicle_copy', 'liability', 'mandate'],
        'forwarder' => ['registration', 'forwarding_order', 'liability', 'customs_mandate', 'customs_id'],
        'warehouse' => ['registration', 'warehouse_use', 'customs_warehouse', 'liability', 'mandate'],
        'customs_representative' => ['registration', 'customs_permit', 'customs_mandate', 'customs_id', 'mandate'],
        'overseas_agent' => ['registration', 'agency', 'maritime', 'liability', 'customs_id'],
    ],
    'sources' => [
        'BA' => 'https://www.transportnedozvole.gov.ba/faq',
        'HR' => 'https://eur-lex.europa.eu/eli/reg/2009/1072',
        'RS' => 'https://www.mgsi.gov.rs/lat/dokumenti/prevoz-tereta',
    ],
    'legal_review' => 'pending',
    'mandatory_uploads' => [],
];
