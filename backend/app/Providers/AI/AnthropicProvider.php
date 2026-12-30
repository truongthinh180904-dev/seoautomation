<?php

namespace App\Providers\AI;

use App\DTOs\AIRequestDTO;
use App\DTOs\AIResponseDTO;
use App\Enums\AIProvider;
use App\Exceptions\AI\ProviderException;
use App\Exceptions\AI\RateLimitException;
use App\Providers\AI\Contracts\AIProviderInterface;
use App\Services\AI\WorkspaceAIConfigService;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AnthropicProvider implements AIProviderInterface
{
    public function complete(AIRequestDTO $request): AIResponseDTO
    {
        $startTime = microtime(true);
        $apiKey = app(WorkspaceAIConfigService::class)->resolveApiKey('anthropic', $request->workspaceId);

        if ($apiKey === '') {
            throw new ProviderException('Anthropic API key is missing', $this->getProvider());
        }

        $defaultModel = (string) config('ai.providers.anthropic.default_model', 'claude-sonnet-4-6');
        $model = trim((string) $request->model);

        // If a non-Claude model name (e.g. gpt-* or gemini-*) was passed via fallback chain, map to configured Claude Sonnet
        if ($model === '' || ! str_starts_with(strtolower($model), 'claude-')) {
            $model = $defaultModel;
        }

        $configuredMaxTokens = (int) config('ai.providers.anthropic.max_tokens', 12000);
        $maxTokens = max(1024, min(16000, $request->maxTokens > 0 ? $request->maxTokens : $configuredMaxTokens));

        $primaryBaseUrl = (string) config('ai.providers.anthropic.base_url', 'https://api.anthropic.com');
        $officialBaseUrl = (string) config('ai.providers.anthropic.fallback_base_url', 'https://api.anthropic.com');
        $officialApiKey = trim((string) config('ai.providers.anthropic.fallback_api_key', ''));

        $candidateModels = array_values(array_unique(array_filter(array_merge(
            [$model, $defaultModel],
            (array) config('ai.providers.anthropic.fallback_models', [])
        ))));

        try {
            return $this->attemptEndpoint($primaryBaseUrl, $apiKey, $candidateModels, $maxTokens, $request, $startTime);
        } catch (RateLimitException|ProviderException $primaryError) {
            // If a custom gateway (e.g. Gamikey) failed and an official Anthropic fallback key exists, try official endpoint
            $isCustomGateway = rtrim($primaryBaseUrl, '/') !== rtrim($officialBaseUrl, '/');
            if ($isCustomGateway && $officialApiKey !== '' && $officialApiKey !== $apiKey) {
                Log::warning('AnthropicProvider: Primary gateway failed, falling back to official Anthropic API.', [
                    'primary_base_url' => $primaryBaseUrl,
                    'error' => $primaryError->getMessage(),
                ]);

                return $this->attemptEndpoint($officialBaseUrl, $officialApiKey, $candidateModels, $maxTokens, $request, $startTime);
            }

            throw $primaryError;
        }
    }

    /**
     * @param  string[]  $candidateModels
     */
    protected function attemptEndpoint(
        string $baseUrl,
        string $apiKey,
        array $candidateModels,
        int $maxTokens,
        AIRequestDTO $request,
        float $startTime
    ): AIResponseDTO {
        $endpoint = $this->buildMessagesEndpoint($baseUrl);
        $lastResponse = null;
        $usedModel = $candidateModels[0] ?? 'claude-sonnet-4-6';
        $isOfficialEndpoint = str_contains(strtolower($baseUrl), 'api.anthropic.com');
        $usePromptCaching = (bool) config('ai.providers.anthropic.prompt_caching', true)
            && mb_strlen($request->systemPrompt) >= 1500
            && ($isOfficialEndpoint || (bool) config('ai.providers.anthropic.gateway_prompt_caching', false));

        $thinkingBudget = $request->thinkingBudgetTokens !== null && $request->thinkingBudgetTokens >= 1024
            && ($isOfficialEndpoint || (bool) config('ai.providers.anthropic.gateway_extended_thinking', false))
            ? min(8192, $request->thinkingBudgetTokens)
            : null;

        $systemPayload = $usePromptCaching
            ? [[
                'type' => 'text',
                'text' => $request->systemPrompt,
                'cache_control' => ['type' => 'ephemeral'],
            ]]
            : $request->systemPrompt;

        try {
            foreach ($candidateModels as $index => $candidateModel) {
                $usedModel = $candidateModel;
                $effectiveMaxTokens = $thinkingBudget !== null
                    ? max($maxTokens, $thinkingBudget + 2048)
                    : $maxTokens;

                $payload = [
                    'model' => $candidateModel,
                    'system' => $systemPayload,
                    'messages' => [
                        ['role' => 'user', 'content' => $request->userPrompt],
                    ],
                    'max_tokens' => min(16000, $effectiveMaxTokens),
                ];

                if ($thinkingBudget !== null) {
                    $payload['thinking'] = [
                        'type' => 'enabled',
                        'budget_tokens' => $thinkingBudget,
                    ];
                } elseif ($request->temperature !== null) {
                    $payload['temperature'] = max(0.0, min(1.0, (float) $request->temperature));
                }

                $response = $this->sendRequest($endpoint, $apiKey, $payload);

                // Fallback an toàn nếu model/gateway không hỗ trợ thinking -> gọi lại không có thinking
                if ($thinkingBudget !== null && $response->status() === 400 && str_contains(strtolower($response->body()), 'thinking')) {
                    unset($payload['thinking']);
                    if ($request->temperature !== null) {
                        $payload['temperature'] = max(0.0, min(1.0, (float) $request->temperature));
                    }
                    $response = $this->sendRequest($endpoint, $apiKey, $payload);
                }

                $lastResponse = $response;

                if ($response->successful()) {
                    return $this->toResponseDto($response, $candidateModel, $startTime);
                }

                if ($response->status() === 429) {
                    throw new RateLimitException('Anthropic Rate Limit Exceeded');
                }

                // Retry next fallback model only when model is unsupported/not found (400/404)
                $bodyLower = strtolower($response->body());
                $isModelNotFound = in_array($response->status(), [400, 404], true)
                    && (str_contains($bodyLower, 'model') || str_contains($bodyLower, 'not found') || str_contains($bodyLower, 'does not exist'));

                if ($isModelNotFound && $index < count($candidateModels) - 1) {
                    Log::warning("AnthropicProvider: Model {$candidateModel} unavailable on {$baseUrl}, trying fallback model.");

                    continue;
                }

                break;
            }

            $status = $lastResponse ? $lastResponse->status() : 500;
            $body = $lastResponse ? $lastResponse->body() : 'Empty response';
            Log::error('Anthropic API Error: '.$body);
            throw new ProviderException('Anthropic API Error: '.$status.' ('.$usedModel.')', $this->getProvider(), $status);
        } catch (RateLimitException|ProviderException $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('Anthropic Connection Error: '.$e->getMessage());
            throw new ProviderException('Anthropic Connection Error: '.$e->getMessage(), $this->getProvider(), (int) $e->getCode(), $e);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function sendRequest(string $endpoint, string $apiKey, array $payload): Response
    {
        return Http::withHeaders([
            'x-api-key' => $apiKey,
            'Authorization' => 'Bearer '.$apiKey,
            'anthropic-version' => '2023-06-01',
            'content-type' => 'application/json',
        ])
            ->withOptions(['verify' => (bool) config('ai.http.verify_ssl', true)])
            ->timeout(180)
            ->post($endpoint, $payload);
    }

    protected function toResponseDto(Response $response, string $model, float $startTime): AIResponseDTO
    {
        $latencyMs = (int) round((microtime(true) - $startTime) * 1000);
        $data = $response->json();

        $textParts = [];
        foreach ((array) ($data['content'] ?? []) as $block) {
            if (($block['type'] ?? '') === 'text' && isset($block['text'])) {
                $textParts[] = (string) $block['text'];
            }
        }
        $content = implode("\n", $textParts);

        $baseInputTokens = (int) ($data['usage']['input_tokens'] ?? 0);
        $cacheCreationTokens = (int) ($data['usage']['cache_creation_input_tokens'] ?? 0);
        $cacheReadTokens = (int) ($data['usage']['cache_read_input_tokens'] ?? 0);
        // Reflect Anthropic's 90% discount on cached input reads in effective prompt token billing
        $effectivePromptTokens = $baseInputTokens
            + (int) round($cacheCreationTokens * 1.25)
            + (int) round($cacheReadTokens * 0.10);
        $completionTokens = (int) ($data['usage']['output_tokens'] ?? 0);

        return new AIResponseDTO(
            content: $content,
            promptTokens: $effectivePromptTokens,
            completionTokens: $completionTokens,
            totalTokens: $effectivePromptTokens + $completionTokens,
            provider: $this->getProvider(),
            model: (string) ($data['model'] ?? $model),
            latencyMs: $latencyMs,
            rawResponse: is_array($data) ? $data : []
        );
    }

    protected function buildMessagesEndpoint(string $baseUrl): string
    {
        $normalized = rtrim(trim($baseUrl), '/');
        if ($normalized === '') {
            $normalized = 'https://api.anthropic.com';
        }
        if (str_ends_with($normalized, '/v1/messages')) {
            return $normalized;
        }
        if (str_ends_with($normalized, '/v1')) {
            return $normalized.'/messages';
        }

        return $normalized.'/v1/messages';
    }

    public function getProvider(): AIProvider
    {
        return AIProvider::ANTHROPIC;
    }

    public function isAvailable(): bool
    {
        return ! empty(config('ai.providers.anthropic.api_key'))
            || ! empty(config('ai.providers.anthropic.fallback_api_key'));
    }
}
