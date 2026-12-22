<?php

/*
 * Withholding tax (ضريبة الاستقطاع) on payments from a resident to a NON-RESIDENT from a source
 * in the Kingdom — Income Tax Law Art. 68 and Implementing Regulations Art. 63. Default rates;
 * each company can override a rate in its own settings (table withholding_tax_rates).
 * The return and payment are due within the first 10 days of the following month.
 */
return [
    'types' => [
        'management_fees' => ['rate' => 0.20, 'ar' => 'أتعاب إدارة', 'en' => 'Management fees'],
        'royalties' => ['rate' => 0.15, 'ar' => 'إتاوات أو ريع', 'en' => 'Royalties'],
        'related_party_services' => ['rate' => 0.15, 'ar' => 'خدمات مدفوعة للمركز الرئيسي أو شركة مرتبطة', 'en' => 'Services paid to head office or a related party'],
        'other_payments' => ['rate' => 0.15, 'ar' => 'دفعات أخرى', 'en' => 'Other payments'],
        'rent' => ['rate' => 0.05, 'ar' => 'إيجار', 'en' => 'Rent'],
        'technical_services' => ['rate' => 0.05, 'ar' => 'خدمات فنية أو استشارية', 'en' => 'Technical or consulting services'],
        'tickets_freight' => ['rate' => 0.05, 'ar' => 'تذاكر طيران وشحن جوي أو بحري', 'en' => 'Air tickets, air and sea freight'],
        'international_telecom' => ['rate' => 0.05, 'ar' => 'خدمات اتصالات هاتفية دولية', 'en' => 'International telecommunication services'],
        'dividends' => ['rate' => 0.05, 'ar' => 'أرباح موزعة', 'en' => 'Dividends'],
        'interest' => ['rate' => 0.05, 'ar' => 'عوائد قروض (فوائد)', 'en' => 'Loan returns (interest)'],
        'insurance' => ['rate' => 0.05, 'ar' => 'أقساط تأمين أو إعادة تأمين', 'en' => 'Insurance or reinsurance premiums'],
        'goods' => ['rate' => 0.0, 'ar' => 'توريد سلع (لا استقطاع)', 'en' => 'Supply of goods (no withholding)'],
    ],
];
