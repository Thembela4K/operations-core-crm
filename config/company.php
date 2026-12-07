<?php

return [
    /*
    | Bank details printed on job cards.
    */
    'bank' => [
        'name' => env('COMPANY_BANK_NAME', 'Datamatics Swaziland'),
        'bank' => env('COMPANY_BANK_BANK', 'Standard Bank Swaziland'),
        'branch' => env('COMPANY_BANK_BRANCH', 'Mbabane'),
        'branch_code' => env('COMPANY_BANK_BRANCH_CODE', '663164'),
        'account_number' => env('COMPANY_BANK_ACCOUNT_NUMBER', '9110003207628'),
        'account_type' => env('COMPANY_BANK_ACCOUNT_TYPE', 'Current Account'),
        'swift' => env('COMPANY_BANK_SWIFT', 'SBICSZMX'),
    ],

    /*
    | Footer line on printed documents.
    */
    'footer' => env('COMPANY_FOOTER', 'Website Design Development and Maintenance: Computer Repairs: Computer Sales: Intranet Design and Implementation: Networking and Infrastructural Development'),

    /*
    | Default text for the "parts used" block when a job is software only.
    */
    'job_card_parts_default' => env('COMPANY_JOB_CARD_PARTS', 'N/A - software development and implementation'),

    /*
    | Eswatini PAYE schedule (ERS 2025/26). Adjust here when ERS changes the
    | bands, the rebate or the ENPF ceiling — no code change needed.
    */
    'payroll' => [
        'bands' => [
            ['up_to' => 100000, 'rate' => 0.20],
            ['up_to' => 150000, 'rate' => 0.25],
            ['up_to' => 200000, 'rate' => 0.30],
            ['up_to' => null, 'rate' => 0.33],
        ],
        'rebate' => (float) env('PAYROLL_REBATE', 8200),
        'enpf_rate' => (float) env('PAYROLL_ENPF_RATE', 0.05),
        'enpf_employer_rate' => (float) env('PAYROLL_ENPF_EMPLOYER_RATE', 0.05),
        'enpf_earnings_cap' => (float) env('PAYROLL_ENPF_EARNINGS_CAP', 4300),
        'enpf_monthly_cap' => (float) env('PAYROLL_ENPF_CAP', 430),
    ],

    'invoice' => [
        'vat_registration' => env('COMPANY_VAT_REGISTRATION'),
        'payment_contact' => env('COMPANY_INVOICE_PAYMENT_CONTACT'),
        'payment_email' => env('COMPANY_INVOICE_PAYMENT_EMAIL'),
        'legal_name' => env('COMPANY_INVOICE_LEGAL_NAME'),
    ],

    'email_signature' => [
        'company' => env('MAIL_SIGNATURE_COMPANY', 'Your Company'),
        'phone' => env('MAIL_SIGNATURE_PHONE'),
        'landline' => env('MAIL_SIGNATURE_LANDLINE'),
        'email' => env('MAIL_SIGNATURE_EMAIL'),
        'website' => env('MAIL_SIGNATURE_WEBSITE'),
        'address' => env('MAIL_SIGNATURE_ADDRESS'),
        'award_text' => env('MAIL_SIGNATURE_AWARD_TEXT'),
        'tagline' => env('MAIL_SIGNATURE_TAGLINE'),
        'image_path' => env('MAIL_SIGNATURE_IMAGE_PATH'),
    ],
];
