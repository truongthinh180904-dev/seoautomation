<?php

namespace App\Models;

use App\Traits\BelongsToWorkspace;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ArticleExternalLink extends Model
{
    use BelongsToWorkspace, HasFactory;

    protected $table = 'article_external_links';

    protected $fillable = [
        'workspace_id',
        'website_id',
        'article_id',
        'url',
        'url_hash',
        'domain',
        'anchor_text',
        'rel_attribute',
        'http_status',
        'is_broken',
        'last_checked_at',
    ];

    protected $casts = [
        'http_status' => 'integer',
        'is_broken' => 'boolean',
        'last_checked_at' => 'datetime',
    ];

    public function article(): BelongsTo
    {
        return $this->belongsTo(Article::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }
}
