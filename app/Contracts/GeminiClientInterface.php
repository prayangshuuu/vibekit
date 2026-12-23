<?php

namespace App\Contracts;

interface GeminiClientInterface
{
    /**
     * @param  array<string, mixed>  $responseSchema
     * @return array{raw_text: string, input_tokens: int, output_tokens: int}
     */
    public function generateStructured(
        string $model,
        string $systemPrompt,
        string $userInput,
        array $responseSchema,
        int $maxOutputTokens = 1024,
    ): array;

    /**
     * @return list<float>
     */
    public function embedText(
        string $model,
        string $text,
        string $taskType = 'RETRIEVAL_DOCUMENT',
        int $dimensions = 768,
    ): array;
}
