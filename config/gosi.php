<?php

/*
 * GOSI (التأمينات الاجتماعية) contribution rates for Saudi employees.
 *
 * Social Insurance Law (effective 3 July 2024): Saudis whose FIRST registration
 * with GOSI is on or after that date ("new law") pay an annuity (pension) rate
 * that rises 0.5% every 1 July from 2025, for both employee and employer, until
 * it reaches 11% in July 2028. Employees registered before that date ("legacy")
 * stay at 9%. SANED (unemployment) is 0.75% each side and occupational hazards
 * 2% on the employer for everyone; non-Saudis pay hazards only.
 *
 * Each table lists [effective_from => rate]; the rate applied is the last one
 * whose date is on or before the payroll period. Edit here (or override with a
 * published config) when GOSI announces a change: past periods keep their rates.
 */
return [
    'new_law_effective_date' => '2024-07-03',

    // Contribution wage cap (basic + housing), SAR a month
    'wage_cap' => 45000,

    'annuity' => [
        'legacy' => [
            '2000-01-01' => 0.09,
        ],
        'new' => [
            '2024-07-03' => 0.09,
            '2025-07-01' => 0.095,
            '2026-07-01' => 0.10,
            '2027-07-01' => 0.105,
            '2028-07-01' => 0.11,
        ],
    ],

    'saned' => [
        '2000-01-01' => 0.0075,
    ],

    'occupational_hazards' => [
        '2000-01-01' => 0.02,
    ],
];
