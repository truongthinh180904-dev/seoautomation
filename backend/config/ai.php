<?php

return [
    'default_provider' => env('AI_DEFAULT_PROVIDER', 'openai'),

    'providers' => [
        'openai' => [
            'api_key' => env('OPENAI_API_KEY'),
            'default_model' => env('OPENAI_DEFAULT_MODEL', 'gpt-4.1-mini'),
            'premium_model' => env('OPENAI_PREMIUM_MODEL', 'gpt-4.1'),
            'max_tokens' => (int) env('OPENAI_MAX_TOKENS', 8000),
        ],
        'anthropic' => [
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
            'api_key' => env('ANTHROPIC_API_KEY') ?: env('ANTHROPIC_AUTH_TOKEN'),
            'fallback_base_url' => env('ANTHROPIC_OFFICIAL_BASE_URL', 'https://api.anthropic.com'),
            'fallback_api_key' => env('ANTHROPIC_OFFICIAL_API_KEY'),
            'default_model' => env('ANTHROPIC_DEFAULT_MODEL', 'claude-sonnet-4-6'),
            'premium_model' => env('ANTHROPIC_PREMIUM_MODEL', 'claude-sonnet-4-6'),
            'fallback_models' => array_values(array_filter(explode(',', env('ANTHROPIC_FALLBACK_MODELS', 'claude-sonnet-4-6,claude-sonnet-5,claude-sonnet-4-20250514')))),
            'max_tokens' => (int) env('ANTHROPIC_MAX_TOKENS', 12000),
            'prompt_caching' => filter_var(env('ANTHROPIC_PROMPT_CACHING', true), FILTER_VALIDATE_BOOLEAN),
        ],
        'gemini' => [
            'api_key' => env('GEMINI_API_KEY'),
            'default_model' => env('GEMINI_DEFAULT_MODEL', 'gemini-2.5-flash'),
            'content_model' => env('GEMINI_CONTENT_MODEL', 'gemini-2.5-flash'),
            'fallback_models' => array_values(array_filter(explode(',', env('GEMINI_FALLBACK_MODELS', 'gemini-2.5-flash,gemini-1.5-flash')))),
        ],
        'deepseek' => [
            'api_key' => env('DEEPSEEK_API_KEY'),
            'default_model' => env('DEEPSEEK_DEFAULT_MODEL', 'deepseek-chat'),
        ],
    ],

    'task_routing' => [
        'enabled' => filter_var(env('AI_HYBRID_ROUTING_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'default_quality_tier' => env('AI_DEFAULT_QUALITY_TIER', 'standard'),
        'writing' => [
            'standard' => [
                'provider' => env('AI_WRITING_STANDARD_PROVIDER', 'openai'),
                'model' => env('AI_WRITING_STANDARD_MODEL', 'gpt-4.1-mini'),
            ],
            'premium' => [
                'provider' => env('AI_WRITING_PREMIUM_PROVIDER', 'openai'),
                'model' => env('AI_WRITING_PREMIUM_MODEL', 'gpt-4.1'),
            ],
            'fallback_provider' => env('AI_WRITING_FALLBACK_PROVIDER', 'gemini'),
            'fallback_model' => env('AI_WRITING_FALLBACK_MODEL', 'gemini-2.5-flash'),
        ],
        'utility' => [
            'provider' => env('AI_UTILITY_PROVIDER', 'gemini'),
            'model' => env('AI_UTILITY_MODEL', 'gemini-2.5-flash'),
            'fallback_provider' => env('AI_UTILITY_FALLBACK_PROVIDER', 'openai'),
            'fallback_model' => env('AI_UTILITY_FALLBACK_MODEL', 'gpt-4.1-mini'),
        ],
    ],

    'fallback_chain' => array_values(array_filter(explode(',', env('AI_FALLBACK_CHAIN', 'openai,anthropic,gemini')))),

    'http' => [
        'verify_ssl' => filter_var(env('AI_HTTP_VERIFY_SSL', true), FILTER_VALIDATE_BOOLEAN),
    ],

    'image_generation' => [
        'enabled' => filter_var(env('AI_IMAGE_GENERATION_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'provider' => env('AI_IMAGE_PROVIDER', 'gemini'),
        'source_strategy' => env('AI_IMAGE_SOURCE_STRATEGY', 'stock'),
        'model' => env('GEMINI_IMAGE_MODEL', 'gemini-2.5-flash-image'),
        'default_inline_count' => (int) env('AI_DEFAULT_INLINE_IMAGES', 3),
        'max_inline_count' => (int) env('AI_MAX_INLINE_IMAGES', 10),
        'aspect_ratio' => env('AI_IMAGE_ASPECT_RATIO', '16:9'),
        'image_size' => env('AI_IMAGE_SIZE', '1K'),
        'stock' => [
            'enabled' => filter_var(env('STOCK_IMAGE_SEARCH_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'pexels_api_key' => env('PEXELS_API_KEY'),
            'unsplash_access_key' => env('UNSPLASH_ACCESS_KEY'),
        ],
    ],
];
