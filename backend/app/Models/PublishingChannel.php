<?php

namespace App\Models;

use App\Traits\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublishingChannel extends Model
{
    use BelongsToTenant;

    protected $table = 'publishing_channels';

    public const PLATFORM_WORDPRESS = 'wordpress';
    public const PLATFORM_WORDPRESS_COM = 'wordpress_com';
    public const PLATFORM_GHOST = 'ghost';
    public const PLATFORM_WEBFLOW = 'webflow';
    public const PLATFORM_WEBHOOK = 'webhook';
    public const PLATFORM_SHOPIFY = 'shopify';
    public const PLATFORM_HARAVAN = 'haravan';

    public const PLATFORMS = [
        self::PLATFORM_WORDPRESS,
        self::PLATFORM_WORDPRESS_COM,
        self::PLATFORM_GHOST,
        self::PLATFORM_WEBFLOW,
        self::PLATFORM_WEBHOOK,
        self::PLATFORM_SHOPIFY,
        self::PLATFORM_HARAVAN,
    ];

    protected $fillable = [
        'tenant_id',
        'workspace_id',
        'website_id',
        'platform',
        'name',
        'site_url',
        'credentials',
        'config',
        'is_active',
        'is_default',
        'connection_status',
        'last_connected_at',
        'last_error',
    ];

    protected $hidden = [
        'credentials',
    ];

    protected $casts = [
        'credentials' => 'encrypted:array',
        'config' => 'array',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'last_connected_at' => 'datetime',
    ];

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function website(): BelongsTo
    {
        return $this->belongsTo(Website::class);
    }

    /**
     * Return safe masked summary of stored credentials for API responses.
     *
     * @return array<string, mixed>
     */
    public function maskedCredentials(): array
    {
        $creds = is_array($this->credentials) ? $this->credentials : [];
        $masked = [];

        foreach ($creds as $key => $value) {
            if (! is_string($value) || $value === '') {
                continue;
            }
            if (in_array($key, ['username', 'shop_domain', 'site_identifier'], true)) {
                $masked[$key] = $value;
            } else {
                $len = strlen($value);
                $masked[$key] = $len <= 8
                    ? str_repeat('*', $len)
                    : substr($value, 0, 4).'...'.substr($value, -4);
            }
        }

        return $masked;
    }
}
