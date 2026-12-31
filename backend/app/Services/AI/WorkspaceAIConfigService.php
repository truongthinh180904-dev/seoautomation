<?php

namespace App\Services\AI;

use App\Enums\AgentType;
use App\Enums\AIProvider;
use App\Models\Workspace;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

class WorkspaceAIConfigService
{
    public const SETTINGS_KEY = 'ai_providers';

    /**
     * Get safe, frontend-displayable AI configuration for a workspace.
     * Plaintext API keys are NEVER returned.
     *
     * @return array<string, mixed>
     */
    public function getSafeConfig(Workspace $workspace): array
    {
        $stored = (array) data_get($workspace->settings, self::SETTINGS_KEY, []);

        $workspaceOpenAiKey = $this->decryptStoredKey($stored['openai_api_key_encrypted'] ?? null);
        $workspaceAnthropicKey = $this->decryptStoredKey($stored['anthropic_api_key_encrypted'] ?? null);
        $workspaceGeminiKey = $this->decryptStoredKey($stored['gemini_api_key_encrypted'] ?? null);
        $workspacePexelsKey = $this->decryptStoredKey($stored['pexels_api_key_encrypted'] ?? null);
        $workspaceUnsplashKey = $this->decryptStoredKey($stored['unsplash_access_key_encrypted'] ?? null);

        $envOpenAiKey = (string) (config('ai.providers.openai.api_key') ?: config('openai.api_key') ?: '');
        $envAnthropicKey = (string) (config('ai.providers.anthropic.api_key') ?: '');
        $envGeminiKey = (string) (config('ai.providers.gemini.api_key') ?: '');
        $envPexelsKey = (string) (config('ai.image_generation.stock.pexels_api_key') ?: '');
        $envUnsplashKey = (string) (config('ai.image_generation.stock.unsplash_access_key') ?: '');

        $costDiscount = max(0.01, min(1.0, (float) ($stored['cost_discount_multiplier'] ?? config('ai_costs.cost_discount_multiplier', 1.0))));

        return [
            'hybrid_routing_enabled' => (bool) ($stored['hybrid_routing_enabled'] ?? config('ai.task_routing.enabled', true)),
            'writing_provider' => (string) ($stored['writing_provider'] ?? 'auto'),
            'writing_quality_tier' => (string) ($stored['writing_quality_tier'] ?? config('ai.task_routing.default_quality_tier', 'standard')),
            'image_source_strategy' => (string) ($stored['image_source_strategy'] ?? config('ai.image_generation.source_strategy', 'stock')),
            'cost_discount_multiplier' => $costDiscount,
            'anthropic_writing_model' => (string) ($stored['anthropic_writing_model'] ?? config('ai.providers.anthropic.default_model', 'claude-sonnet-4-6')),
            'openai_writing_model' => (string) ($stored['openai_writing_model'] ?? config('ai.task_routing.writing.standard.model', 'gpt-4.1-mini')),
            'openai_premium_model' => (string) ($stored['openai_premium_model'] ?? config('ai.task_routing.writing.premium.model', 'gpt-4.1')),
            'gemini_utility_model' => (string) ($stored['gemini_utility_model'] ?? config('ai.task_routing.utility.model', 'gemini-2.5-flash')),
            'providers' => [
                'anthropic' => [
                    'configured' => $workspaceAnthropicKey !== '' || $envAnthropicKey !== '',
                    'source' => $workspaceAnthropicKey !== '' ? 'workspace' : ($envAnthropicKey !== '' ? 'env' : 'none'),
                    'masked_key' => $this->maskKey($workspaceAnthropicKey ?: $envAnthropicKey),
                ],
                'openai' => [
                    'configured' => $workspaceOpenAiKey !== '' || $envOpenAiKey !== '',
                    'source' => $workspaceOpenAiKey !== '' ? 'workspace' : ($envOpenAiKey !== '' ? 'env' : 'none'),
                    'masked_key' => $this->maskKey($workspaceOpenAiKey ?: $envOpenAiKey),
                ],
                'gemini' => [
                    'configured' => $workspaceGeminiKey !== '' || $envGeminiKey !== '',
                    'source' => $workspaceGeminiKey !== '' ? 'workspace' : ($envGeminiKey !== '' ? 'env' : 'none'),
                    'masked_key' => $this->maskKey($workspaceGeminiKey ?: $envGeminiKey),
                ],
                'pexels' => [
                    'configured' => $workspacePexelsKey !== '' || $envPexelsKey !== '',
                    'source' => $workspacePexelsKey !== '' ? 'workspace' : ($envPexelsKey !== '' ? 'env' : 'none'),
                    'masked_key' => $this->maskKey($workspacePexelsKey ?: $envPexelsKey),
                ],
                'unsplash' => [
                    'configured' => $workspaceUnsplashKey !== '' || $envUnsplashKey !== '',
                    'source' => $workspaceUnsplashKey !== '' ? 'workspace' : ($envUnsplashKey !== '' ? 'env' : 'none'),
                    'masked_key' => $this->maskKey($workspaceUnsplashKey ?: $envUnsplashKey),
                ],
            ],
            'estimated_cost_per_article' => [
                'standard_usd' => round(0.006 * $costDiscount, 5),
                'standard_vnd' => (int) round(150 * $costDiscount),
                'premium_usd' => round(0.035 * $costDiscount, 5),
                'premium_vnd' => (int) round(880 * $costDiscount),
                'claude_sonnet_usd' => round(0.045 * $costDiscount, 5),
                'claude_sonnet_vnd' => (int) round(1150 * $costDiscount),
                'pillar_hybrid_usd' => round(0.30 * $costDiscount, 5),
                'pillar_hybrid_vnd' => (int) round(7650 * $costDiscount),
            ],
        ];
    }

    /**
     * Update workspace AI provider keys and routing preferences.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateConfig(Workspace $workspace, array $payload): array
    {
        $settings = is_array($workspace->settings) ? $workspace->settings : [];
        $current = (array) ($settings[self::SETTINGS_KEY] ?? []);

        if (array_key_exists('anthropic_api_key', $payload)) {
            $rawKey = trim((string) ($payload['anthropic_api_key'] ?? ''));
            if ($rawKey === '__CLEAR__') {
                unset($current['anthropic_api_key_encrypted']);
            } elseif ($rawKey !== '') {
                $current['anthropic_api_key_encrypted'] = Crypt::encryptString($rawKey);
            }
        }

        if (array_key_exists('openai_api_key', $payload)) {
            $rawKey = trim((string) ($payload['openai_api_key'] ?? ''));
            if ($rawKey === '__CLEAR__') {
                unset($current['openai_api_key_encrypted']);
            } elseif ($rawKey !== '') {
                $current['openai_api_key_encrypted'] = Crypt::encryptString($rawKey);
            }
        }

        if (array_key_exists('gemini_api_key', $payload)) {
            $rawKey = trim((string) ($payload['gemini_api_key'] ?? ''));
            if ($rawKey === '__CLEAR__') {
                unset($current['gemini_api_key_encrypted']);
            } elseif ($rawKey !== '') {
                $current['gemini_api_key_encrypted'] = Crypt::encryptString($rawKey);
            }
        }

        if (array_key_exists('pexels_api_key', $payload)) {
            $rawKey = trim((string) ($payload['pexels_api_key'] ?? ''));
            if ($rawKey === '__CLEAR__') {
                unset($current['pexels_api_key_encrypted']);
            } elseif ($rawKey !== '') {
                $current['pexels_api_key_encrypted'] = Crypt::encryptString($rawKey);
            }
        }

        if (array_key_exists('unsplash_access_key', $payload)) {
            $rawKey = trim((string) ($payload['unsplash_access_key'] ?? ''));
            if ($rawKey === '__CLEAR__') {
                unset($current['unsplash_access_key_encrypted']);
            } elseif ($rawKey !== '') {
                $current['unsplash_access_key_encrypted'] = Crypt::encryptString($rawKey);
            }
        }

        if (! empty($payload['image_source_strategy']) && in_array($payload['image_source_strategy'], ['stock', 'hybrid', 'ai'], true)) {
            $current['image_source_strategy'] = $payload['image_source_strategy'];
        }

        if (array_key_exists('hybrid_routing_enabled', $payload)) {
            $current['hybrid_routing_enabled'] = (bool) $payload['hybrid_routing_enabled'];
        }

        if (! empty($payload['writing_provider']) && in_array($payload['writing_provider'], ['auto', 'anthropic', 'openai', 'gemini'], true)) {
            $current['writing_provider'] = $payload['writing_provider'];
        }

        if (! empty($payload['anthropic_writing_model'])) {
            $current['anthropic_writing_model'] = trim((string) $payload['anthropic_writing_model']);
        }

        if (! empty($payload['writing_quality_tier']) && in_array($payload['writing_quality_tier'], ['standard', 'premium'], true)) {
            $current['writing_quality_tier'] = $payload['writing_quality_tier'];
        }

        if (! empty($payload['openai_writing_model'])) {
            $current['openai_writing_model'] = trim((string) $payload['openai_writing_model']);
        }

        if (! empty($payload['openai_premium_model'])) {
            $current['openai_premium_model'] = trim((string) $payload['openai_premium_model']);
        }

        if (! empty($payload['gemini_utility_model'])) {
            $current['gemini_utility_model'] = trim((string) $payload['gemini_utility_model']);
        }

        if (array_key_exists('cost_discount_multiplier', $payload) && is_numeric($payload['cost_discount_multiplier'])) {
            $current['cost_discount_multiplier'] = max(0.01, min(1.0, round((float) $payload['cost_discount_multiplier'], 4)));
        }

        $settings[self::SETTINGS_KEY] = $current;
        $workspace->forceFill(['settings' => $settings])->save();

        return $this->getSafeConfig($workspace->fresh());
    }

    /**
     * Resolve effective API key for a provider (Workspace encrypted key > .env config).
     */
    public function resolveApiKey(string $provider, ?int $workspaceId = null): string
    {
        if ($workspaceId) {
            $workspace = Workspace::find($workspaceId);
            if ($workspace) {
                $encrypted = data_get($workspace->settings, self::SETTINGS_KEY.".{$provider}_api_key_encrypted");
                $decrypted = $this->decryptStoredKey($encrypted);
                if ($decrypted !== '') {
                    return $decrypted;
                }
            }
        }

        if ($provider === 'openai') {
            return (string) (config('ai.providers.openai.api_key') ?: config('openai.api_key') ?: '');
        }
        if ($provider === 'pexels') {
            return (string) (config('ai.image_generation.stock.pexels_api_key') ?: '');
        }
        if ($provider === 'unsplash') {
            return (string) (config('ai.image_generation.stock.unsplash_access_key') ?: '');
        }

        return (string) (config("ai.providers.{$provider}.api_key") ?: '');
    }

    /**
     * Resolve effective image source strategy for a workspace (default: 'stock' to save AI costs).
     */
    public function resolveImageSourceStrategy(?int $workspaceId = null): string
    {
        if ($workspaceId) {
            $workspace = Workspace::find($workspaceId);
            $stored = $workspace ? (string) data_get($workspace->settings, self::SETTINGS_KEY.'.image_source_strategy', '') : '';
            if (in_array($stored, ['stock', 'hybrid', 'ai'], true)) {
                return $stored;
            }
        }

        $configured = (string) config('ai.image_generation.source_strategy', 'stock');

        return in_array($configured, ['stock', 'hybrid', 'ai'], true) ? $configured : 'stock';
    }

    /**
     * Resolve task-specific provider priority chain and preferred model.
     *
     * @return array{providers: AIProvider[], model_by_provider: array<string, string>, enabled: bool}
     */
    public function resolveTaskRoute(?AgentType $agentType, ?int $workspaceId = null, ?string $qualityTierOverride = null): array
    {
        $stored = [];
        if ($workspaceId) {
            $workspace = Workspace::find($workspaceId);
            $stored = $workspace ? (array) data_get($workspace->settings, self::SETTINGS_KEY, []) : [];
        }

        $enabled = (bool) ($stored['hybrid_routing_enabled'] ?? config('ai.task_routing.enabled', true));
        if (! $enabled || ! $agentType) {
            return [
                'providers' => [],
                'model_by_provider' => [],
                'enabled' => false,
            ];
        }

        $rawTier = strtolower(trim((string) ($qualityTierOverride
            ?: ($stored['writing_quality_tier'] ?? config('ai.task_routing.default_quality_tier', 'standard')))));
        $tier = in_array($rawTier, ['premium', 'pillar', 'advanced'], true) ? 'premium' : 'standard';

        $anthropicWritingModel = (string) ($stored['anthropic_writing_model'] ?? config('ai.providers.anthropic.default_model', 'claude-sonnet-4-6'));
        $openAiWritingModel = (string) ($stored['openai_writing_model'] ?? config('ai.task_routing.writing.standard.model', 'gpt-4.1-mini'));
        $openAiPremiumModel = (string) ($stored['openai_premium_model'] ?? config('ai.task_routing.writing.premium.model', 'gpt-4.1'));
        $geminiUtilityModel = (string) ($stored['gemini_utility_model'] ?? config('ai.task_routing.utility.model', 'gemini-2.5-flash'));
        $geminiResearchModel = (string) (config('ai.providers.gemini.content_model') ?: $geminiUtilityModel);

        if ($agentType === AgentType::ASSISTANT_CHAT) {
            return [
                'providers' => [
                    AIProvider::OPENAI,
                    AIProvider::GEMINI,
                    AIProvider::ANTHROPIC,
                ],
                'model_by_provider' => [
                    'openai' => $openAiWritingModel,
                    'gemini' => $geminiUtilityModel,
                    'anthropic' => $anthropicWritingModel,
                ],
                'enabled' => true,
            ];
        }

        if ($agentType === AgentType::WRITING) {
            $configuredWritingProvider = (string) ($stored['writing_provider'] ?? 'auto');
            $defaultProviderName = (string) config("ai.task_routing.writing.{$tier}.provider", 'openai');
            $primaryProviderName = in_array($configuredWritingProvider, ['anthropic', 'openai', 'gemini'], true)
                ? $configuredWritingProvider
                : $defaultProviderName;

            $fallbackProviderName = (string) config('ai.task_routing.writing.fallback_provider', 'gemini');
            $openAiModel = $tier === 'premium' ? $openAiPremiumModel : $openAiWritingModel;

            $providerOrder = [$primaryProviderName];
            if ($primaryProviderName === 'anthropic') {
                $providerOrder[] = 'openai';
                $providerOrder[] = 'gemini';
            }
            $providerOrder[] = $fallbackProviderName;

            $providers = [];
            foreach ($providerOrder as $name) {
                $enum = AIProvider::tryFrom($name);
                if ($enum && ! in_array($enum, $providers, true)) {
                    $providers[] = $enum;
                }
            }

            return [
                'providers' => $providers,
                'model_by_provider' => [
                    'anthropic' => $anthropicWritingModel,
                    'openai' => $openAiModel,
                    'gemini' => (string) config('ai.task_routing.writing.fallback_model', $geminiUtilityModel),
                ],
                'enabled' => true,
            ];
        }

        // Deep SERP / Competitor research uses Gemini 3.1 Pro (auto-fallback to Gemini 2.5 Flash inside GeminiProvider, then OpenAI)
        $isDeepResearchTask = in_array($agentType, [AgentType::SERP_RESEARCH, AgentType::COMPETITOR_ANALYSIS], true);
        $effectiveGeminiModel = $isDeepResearchTask ? $geminiResearchModel : $geminiUtilityModel;

        // Utility tasks (SERP, Competitor Analysis, Outline, SEO Optimization, Internal Linking, QA)
        $utilityPrimary = (string) config('ai.task_routing.utility.provider', 'gemini');
        $utilityFallback = (string) config('ai.task_routing.utility.fallback_provider', 'openai');

        $providers = array_values(array_filter([
            AIProvider::tryFrom($utilityPrimary),
            AIProvider::tryFrom($utilityFallback),
        ]));

        return [
            'providers' => $providers,
            'model_by_provider' => [
                'gemini' => $effectiveGeminiModel,
                'openai' => $openAiWritingModel,
            ],
            'enabled' => true,
        ];
    }

    protected function decryptStoredKey(mixed $encrypted): string
    {
        if (! is_string($encrypted) || trim($encrypted) === '') {
            return '';
        }

        try {
            return trim(Crypt::decryptString($encrypted));
        } catch (Throwable $e) {
            Log::warning('WorkspaceAIConfigService: Failed to decrypt stored API key: '.$e->getMessage());

            return '';
        }
    }

    protected function maskKey(string $key): ?string
    {
        $key = trim($key);
        if ($key === '') {
            return null;
        }

        $len = strlen($key);
        if ($len <= 10) {
            return str_repeat('*', max(4, $len - 2)).substr($key, -2);
        }

        return substr($key, 0, 6).'...'.substr($key, -4);
    }
}
