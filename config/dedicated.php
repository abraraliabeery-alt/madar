<?php

/*
| Dedicated instance: this deployment serves one company only (its own server / database).
| Set DEDICATED_FACILITY_ID to that company's id (after importing it with facility:import).
*/

return [
    'facility_id' => env('DEDICATED_FACILITY_ID') ? (int) env('DEDICATED_FACILITY_ID') : null,

    // "login": the home page opens the sign-in page; "site": the company's public website
    'home' => env('DEDICATED_HOME', 'login'),

    // Platform-admin pages still available (route name prefixes after "admin."): user accounts,
    // reference lists, settings and integrations; no company/plan management for other companies.
    'admin_routes' => array_filter(explode(',', env('DEDICATED_ADMIN_ROUTES',
        'dashboard,profile,change-password,settings,theme,users,roles,permissions,integrations,logs,notifications,statistics,reports,activities,upload,icon-picker,cities,neighborhoods,streets,categories,attributes,features,faqs'))),
];
