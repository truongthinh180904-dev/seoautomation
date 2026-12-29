<?php

return [
    'serper_cost_per_call_usd' => 0.001,

    // Trần chi phí tối đa (USD) cho mỗi bài viết để tránh đội chi phí AI khi chạy nhiều bước / auto-fix
    'max_cost_per_article_usd' => (float) env('MAX_AI_COST_PER_ARTICLE_USD', 0.50),

    // Unified Credit pricing table across ALL AI features (1 single currency: Credit)
    'credits' => [
        'standard_article' => 20,
        'bulk_article_unit' => 18,
        'keyword_research' => 2,
        'serp_analysis' => 3,
        'content_gap' => 3,
        'content_optimization_plan' => 2,
        'claude_seo_analysis' => 2,
        'seo_autofix' => 2,
        'image_generation' => 5,
        'serp_lookup' => 1,
    ],

    'models' => [
        // USD per 1M tokens.
        'gpt-4.1' => ['input' => 2.00, 'output' => 8.00],
        'gpt-4.1-mini' => ['input' => 0.40, 'output' => 1.60],
        'gpt-4.1-nano' => ['input' => 0.10, 'output' => 0.40],
        'gpt-4o' => ['input' => 2.50, 'output' => 10.00],
        'gpt-4o-mini' => ['input' => 0.15, 'output' => 0.60],
        'claude-sonnet-4-6' => ['input' => 3.00, 'output' => 15.00],
        'claude-sonnet-5' => ['input' => 3.00, 'output' => 15.00],
        'claude-sonnet-5-5' => ['input' => 3.00, 'output' => 15.00],
        'claude-sonnet-4-20250514' => ['input' => 3.00, 'output' => 15.00],
        'claude-3-7-sonnet-20250219' => ['input' => 3.00, 'output' => 15.00],
        'claude-3-7-sonnet-latest' => ['input' => 3.00, 'output' => 15.00],
        'claude-3-5-sonnet-20241022' => ['input' => 3.00, 'output' => 15.00],
        'claude-3-5-haiku-20241022' => ['input' => 0.80, 'output' => 4.00],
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
