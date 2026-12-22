<?php

return [
    // المزود الأساسي الافتراضي لكل ميزات الذكاء. يمكن تغييره (مع المفاتيح والنماذج)
    // من لوحة الأدمن ← مزودو الذكاء الاصطناعي، وتلك الإعدادات تتقدم على .env
    'default' => env('AI_CHAT_PROVIDER', 'openai'),

    'providers' => [
        'openai' => [
            'api_key'  => env('OPENAI_API_KEY'),
            'base_url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
            'model'    => env('OPENAI_MODEL', 'gpt-4o-mini'),
        ],

        'gemini' => [
            'api_key'  => env('GEMINI_API_KEY'),
            'base_url' => env('GEMINI_BASE_URL', 'https://generativelanguage.googleapis.com/v1beta'),
            'model'    => env('GEMINI_MODEL', 'gemini-flash-latest'),
        ],

        'anthropic' => [
            'api_key'  => env('ANTHROPIC_API_KEY'),
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com/v1'),
            'model'    => env('ANTHROPIC_MODEL', 'claude-opus-5-5'),
        ],
    ],
];
