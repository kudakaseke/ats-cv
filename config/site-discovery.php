<?php

return [
    // Update a date when the associated page changes substantially.
    'pages' => [
        'home' => ['title' => 'Home', 'lastmod' => '2026-12-15'],
        'about' => ['title' => 'About ATS CV Detector', 'lastmod' => '2026-10-22'],
        'ats.explained' => ['title' => 'ATS explained', 'lastmod' => '2026-10-22'],
        'features' => ['title' => 'CV tools and features', 'lastmod' => '2026-10-22'],
        'pricing' => ['title' => 'Current plans and pricing', 'lastmod' => '2026-11-20'],
        'contact' => ['title' => 'Contact support', 'lastmod' => '2026-12-15'],
        'terms' => ['title' => 'Terms and Conditions', 'lastmod' => '2026-12-12'],
        'privacy' => ['title' => 'Privacy Policy', 'lastmod' => '2026-12-12'],
        'refund' => ['title' => 'Refund Policy', 'lastmod' => '2026-12-12'],
    ],

    // These values appear on the public Contact page and in Organization JSON-LD.
    'telephone' => env('SITE_BUSINESS_PHONE'),
    'address' => [
        'streetAddress' => env('SITE_BUSINESS_STREET'),
        'addressLocality' => env('SITE_BUSINESS_CITY'),
        'addressRegion' => env('SITE_BUSINESS_REGION'),
        'postalCode' => env('SITE_BUSINESS_POSTCODE'),
        'addressCountry' => env('SITE_BUSINESS_COUNTRY'),
    ],
    'profiles' => [
        'LinkedIn' => 'https://www.linkedin.com/company/ats-cv-detector/',
        'Instagram' => 'https://www.instagram.com/atscvdetector/',
    ],
];
