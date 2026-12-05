<?php

return [
    'serper_cost_per_call_usd' => 0.001,

    // Credit consumption defaults per action
    'credits' => [
        'standard_article' => 20,
        'serp_lookup' => 1,
        'image_generation' => 5,
        'seo_autofix' => 2,
    ],

    'models' => [
        // USD per 1M tokens.
        'gpt-4.1' => ['input' => 2.00, 'output' => 8.00],
        'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
        'gpt-4.1-nano' => ['input' => 0.10, 'output' => 0.40],
        'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
        'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
        'claude-3-5-sonnet-20241022' => ['input' => 3.00, 'output' => 15.00],
        'gemini-1.5-pro' => ['input' => 1.25, 'output' => 5.00],
        'gemini-2.5-pro' => ['input' => 1.25, 'output' => 10.00],
        'gemini-3.1-pro-preview' => ['input' => 1.25, 'output' => 10.00],
        'gemini-1.5-flash' => ['input' => 0.075, 'output' => 0.30],
        'gemini-2.5-flash' => ['input' => 0.15, 'output' => 0.60],
        'gemini-3.5-flash' => ['input' => 0.15, 'output' => 0.60],
        'deepseek-chat' => ['input' => 0.14, 'output' => 0.28],
    ],

    'fallback_model_rate' => ['input' => 5.00, 'output' => 15.00],
];
