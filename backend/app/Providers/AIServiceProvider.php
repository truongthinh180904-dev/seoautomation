<?php

namespace App\Providers;

use App\Providers\AI\AnthropicProvider;
use App\Providers\AI\GeminiProvider;
use App\Providers\AI\OpenAIProvider;
use App\Services\AI\AIProviderService;
use App\Services\AI\TokenUsageService;
use App\Services\Cost\CostTrackingService;
use App\Services\Notifications\NotificationService;
use Illuminate\Support\ServiceProvider;
use OpenAI\Client as OpenAIClient;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(AIProviderService::class, function ($app) {
            $openAiClient = config('openai.api_key') ? $app->make(OpenAIClient::class) : null;
            $providers = [
                new OpenAIProvider($openAiClient),
                $app->make(GeminiProvider::class),
            ];

            if (config('ai.providers.anthropic.api_key')) {
                $providers[] = $app->make(AnthropicProvider::class);
            }

            return new AIProviderService(
                $providers,
                $app->make(TokenUsageService::class),
                $app->make(CostTrackingService::class),
                $app->make(NotificationService::class)
            );
        });
    }

    public function boot(): void
    {
        //
    }
}
