<?php

namespace App\Services;

use App\Contracts\GeminiClientInterface;
use App\Support\Ai\TransientProviderException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class GeminiHttpClient implements GeminiClientInterface
{
    public function __construct(private readonly RuntimeSettingsService $settings) {}

    public function generateStructured(
        string $model,
        string $systemPrompt,
        string $userInput,
        array $responseSchema,
        int $maxOutputTokens = 1024,
    ): array {
        $apiKey = $this->resolveApiKey();
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $response = $this->post("{$baseUrl}/models/{$model}:generateContent", $apiKey, 25, [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                ['role' => 'user', 'parts' => [['text' => $userInput]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
                'responseSchema' => $responseSchema,
                'maxOutputTokens' => $maxOutputTokens,
                'temperature' => 0.2,
            ],
        ]);

        $json = $response->json();
        $text = data_get($json, 'candidates.0.content.parts.0.text');
        if (! is_string($text)) {
            throw new RuntimeException('Gemini response missing candidate text.');
        }

        return [
            'raw_text' => $text,
            'input_tokens' => (int) data_get($json, 'usageMetadata.promptTokenCount', 0),
            'output_tokens' => (int) data_get($json, 'usageMetadata.candidatesTokenCount', 0),
        ];
    }

    public function embedText(
        string $model,
        string $text,
        string $taskType = 'RETRIEVAL_DOCUMENT',
        int $dimensions = 768,
    ): array {
        $apiKey = $this->resolveApiKey();
        $baseUrl = rtrim((string) config('services.gemini.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');

        $response = $this->post("{$baseUrl}/models/{$model}:embedContent", $apiKey, 20, [
            'model' => "models/{$model}",
            'content' => ['parts' => [['text' => $text]]],
            'taskType' => $taskType,
            'outputDimensionality' => $dimensions,
        ]);

        $values = $response->json('embedding.values');
        if (! is_array($values)) {
            throw new RuntimeException('Gemini embedding response missing values.');
        }

        return array_map(static fn (mixed $v): float => (float) $v, array_values($values));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function post(string $url, string $apiKey, int $timeout, array $payload): Response
    {
        try {
            $response = Http::timeout($timeout)->withHeaders(['x-goog-api-key' => $apiKey])->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new TransientProviderException('Gemini could not be reached.', previous: $e);
        }

        if ($response->successful()) {
            return $response;
        }

        $message = 'Gemini provider error: HTTP '.$response->status();

        throw $response->status() === 429 || $response->serverError()
            ? new TransientProviderException($message)
            : new RuntimeException($message);
    }

    private function resolveApiKey(): string
    {
        $key = $this->settings->get('gemini_api_key');
        if (! is_string($key) || $key === '') {
            throw new RuntimeException('Gemini API key is not configured.');
        }

        return $key;
    }
}
