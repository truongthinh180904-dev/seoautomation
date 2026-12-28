<?php

namespace App\Providers\AI;

use App\DTOs\AIRequestDTO;
use App\DTOs\AIResponseDTO;
use App\Enums\AIProvider;
use App\Exceptions\AI\ProviderException;
use App\Exceptions\AI\RateLimitException;
use App\Providers\AI\Contracts\AIProviderInterface;
use App\Services\AI\WorkspaceAIConfigService;
use Illuminate\Support\Facades\Http;
use OpenAI\Client;
use Throwable;

class OpenAIProvider implements AIProviderInterface
{
    public function __construct(
        protected ?Client $client = null
    ) {}

    public function complete(AIRequestDTO $request): AIResponseDTO
    {
        $startTime = microtime(true);
        $model = $request->model ?: (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini');

        // Map non-OpenAI model names safely if OpenAI is invoked as fallback
        if (str_starts_with($model, 'gemini-') || str_starts_with($model, 'claude-')) {
            $model = (string) config('ai.providers.openai.default_model', 'gpt-4.1-mini');
        }

        $workspaceKey = $request->workspaceId
            ? app(WorkspaceAIConfigService::class)->resolveApiKey('openai', $request->workspaceId)
            : '';
        $defaultEnvKey = (string) (config('openai.api_key') ?: config('ai.providers.openai.api_key') ?: '');
        $effectiveKey = $workspaceKey !== '' ? $workspaceKey : $defaultEnvKey;

        try {
            if (! $this->client || ($workspaceKey !== '' && $workspaceKey !== $defaultEnvKey)) {
                if ($effectiveKey === '') {
                    throw new ProviderException('OpenAI API key is not configured.', $this->getProvider(), 401);
                }

                return $this->completeViaHttp($effectiveKey, $model, $request, $startTime);
            }

            $response = $this->client->chat()->create([
                'model' => $model,
                'messages' => [
                    ['role' => 'system', 'content' => $request->systemPrompt],
                    ['role' => 'user', 'content' => $request->userPrompt],
                ],
                'temperature' => $request->temperature,
                'max_tokens' => $request->maxTokens,
            ]);

            $content = $response->choices[0]->message->content ?? '';
            $promptTokens = $response->usage->promptTokens ?? 0;
            $completionTokens = $response->usage->completionTokens ?? 0;
            $totalTokens = $response->usage->totalTokens ?? 0;
            $latencyMs = (int) round((microtime(true) - $startTime) * 1000);

            return new AIResponseDTO(
                content: $content,
                provider: $this->getProvider(),
                model: $model,
                promptTokens: $promptTokens,
                completionTokens: $completionTokens,
                totalTokens: $totalTokens,
                latencyMs: $latencyMs,
                rawResponse: $response->toArray()
            );

        } catch (RateLimitException $e) {
            throw $e;
        } catch (ProviderException $e) {
            throw $e;
        } catch (Throwable $e) {
            $message = strtolower($e->getMessage());
            if (str_contains($message, 'rate limit') || $e->getCode() === 429) {
                throw new RateLimitException('OpenAI Rate Limit exceeded: '.$e->getMessage(), 429, $e);
            }
            throw new ProviderException('OpenAI Error: '.$e->getMessage(), $this->getProvider(), (int) $e->getCode(), $e);
        }
    }

    protected function completeViaHttp(string $apiKey, string $model, AIRequestDTO $request, float $startTime): AIResponseDTO
    {
        $http = Http::withToken($apiKey)->timeout(120);
        if (! config('ai.http.verify_ssl', true)) {
            $http = $http->withoutVerifying();
        }

        $response = $http->post('https://api.openai.com/v1/chat/completions', [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $request->systemPrompt],
                ['role' => 'user', 'content' => $request->userPrompt],
            ],
            'temperature' => $request->temperature,
            'max_tokens' => $request->maxTokens,
        ]);

        if ($response->status() === 429) {
            throw new RateLimitException('OpenAI Rate Limit exceeded: '.$response->body(), 429);
        }

        if (! $response->successful()) {
            throw new ProviderException('OpenAI Error: '.$response->body(), $this->getProvider(), $response->status());
        }

        $data = $response->json();
        $content = (string) data_get($data, 'choices.0.message.content', '');
        $promptTokens = (int) data_get($data, 'usage.prompt_tokens', 0);
        $completionTokens = (int) data_get($data, 'usage.completion_tokens', 0);
        $totalTokens = (int) data_get($data, 'usage.total_tokens', $promptTokens + $completionTokens);
        $latencyMs = (int) round((microtime(true) - $startTime) * 1000);

        return new AIResponseDTO(
            content: $content,
            provider: $this->getProvider(),
            model: $model,
            promptTokens: $promptTokens,
            completionTokens: $completionTokens,
            totalTokens: $totalTokens,
            latencyMs: $latencyMs,
            rawResponse: is_array($data) ? $data : []
        );
    }

    public function getProvider(): AIProvider
    {
        return AIProvider::OPENAI;
    }

    public function isAvailable(): bool
    {
        return ! empty(config('openai.api_key')) || ! empty(config('ai.providers.openai.api_key'));
    }
}
