<?php

namespace App\DTOs;

use App\Enums\AIProvider;
use Spatie\LaravelData\Data;

class AIResponseDTO extends Data
{
    public function __construct(
        public string $content,
        public AIProvider $provider,
        public string $model,
        public int $promptTokens,
        public int $completionTokens,
        public int $totalTokens,
        public int $latencyMs,
        public array $rawResponse,
    ) {}

    public function totalCostUsd(): float
    {
        $model = strtolower(trim($this->model));
        $configuredModels = (array) config('ai_costs.models', []);

        $inputPricePerM = null;
        $outputPricePerM = null;

        // 1. Exact match from config('ai_costs.models')
        foreach ($configuredModels as $configKey => $rates) {
            if (strtolower((string) $configKey) === $model && is_array($rates)) {
                $inputPricePerM = (float) ($rates['input'] ?? 0);
                $outputPricePerM = (float) ($rates['output'] ?? 0);
                break;
            }
        }

        // 2. Prefix / partial match (longest key first so gpt-4.1-mini matches before gpt-4.1)
        if ($inputPricePerM === null) {
            $keys = array_keys($configuredModels);
            usort($keys, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

            foreach ($keys as $configKey) {
                $lowerKey = strtolower((string) $configKey);
                if ($lowerKey !== '' && str_contains($model, $lowerKey) && is_array($configuredModels[$configKey])) {
                    $inputPricePerM = (float) ($configuredModels[$configKey]['input'] ?? 0);
                    $outputPricePerM = (float) ($configuredModels[$configKey]['output'] ?? 0);
                    break;
                }
            }
        }

        // 3. Fallback rate
        if ($inputPricePerM === null) {
            $fallback = (array) config('ai_costs.fallback_model_rate', ['input' => 1.0, 'output' => 2.0]);
            $inputPricePerM = (float) ($fallback['input'] ?? 1.0);
            $outputPricePerM = (float) ($fallback['output'] ?? 2.0);
        }

        $inputCost = ($this->promptTokens / 1000000) * $inputPricePerM;
        $outputCost = ($this->completionTokens / 1000000) * $outputPricePerM;

        return round($inputCost + $outputCost, 8);
    }
}
