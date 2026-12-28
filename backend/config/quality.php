<?php

return [
    'min_word_count' => 800,
    'min_seo_score' => 70,
    'min_readability_score' => 60,
    'min_internal_links' => 2,
    'min_heading_count' => 3,
    'keyword_density_min' => 0.5,
    'keyword_density_max' => 2.5,
    'meta_title_min' => 45,
    'meta_title_max' => 60,
    'meta_desc_min' => 120,
    'meta_desc_max' => 160,
    'featured_image_required' => false,
    'faq_required' => false,
    'auto_publish_threshold' => 80,

    // ContentQualityScoringService: bật chế độ chỉ ghi log trước ('log_only') để đánh giá trên bài cũ trước khi chuyển sang 'enforce'
    'content_quality_scoring' => [
        'enabled' => true,
        'mode' => env('QUALITY_SCORING_MODE', 'log_only'),
    ],
];
