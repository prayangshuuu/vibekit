<?php

namespace App\Services;

use App\Models\AiPrompt;
use App\Models\AiPromptVersion;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AiPromptService
{
    public function __construct(private readonly AuditService $audit) {}

    public function upsertPrompt(string $key, string $name, bool $enabled = true): AiPrompt
    {
        return AiPrompt::query()->updateOrCreate(
            ['key' => trim($key)],
            ['name' => trim($name), 'enabled' => $enabled],
        );
    }

    /**
     * @param  array<string, mixed>  $responseSchema
     */
    public function createDraft(
        AiPrompt $prompt,
        string $systemPrompt,
        array $responseSchema,
        ?string $model = null,
    ): AiPromptVersion {
        $resolvedModel = $model ?? (string) config('services.gemini.default_model', 'gemini-2.5-flash');
        /** @var list<string> $allowedModels */
        $allowedModels = config('services.gemini.allowed_models', ['gemini-2.5-flash', 'gemini-2.5-flash-lite']);

        if (! in_array($resolvedModel, $allowedModels, true)) {
            throw ValidationException::withMessages(['model' => ["Model '{$resolvedModel}' is not in the approved allowlist."]]);
        }

        $this->validateSchemaDefinition($responseSchema);

        $nextVersion = ((int) AiPromptVersion::query()->where('prompt_id', $prompt->id)->max('version')) + 1;

        return AiPromptVersion::query()->create([
            'prompt_id' => $prompt->id,
            'version' => $nextVersion,
            'system_prompt' => trim($systemPrompt),
            'response_schema' => $responseSchema,
            'model' => $resolvedModel,
            'status' => 'draft',
        ]);
    }

    /**
     * @param  array<string, mixed>  $responseSchema
     */
    public function updateDraft(AiPromptVersion $version, string $systemPrompt, array $responseSchema): AiPromptVersion
    {
        if ($version->status === 'published') {
            throw new ApiException(409, 'immutable_prompt_version', 'Published prompt versions cannot be modified.');
        }

        $this->validateSchemaDefinition($responseSchema);

        $version->forceFill([
            'system_prompt' => trim($systemPrompt),
            'response_schema' => $responseSchema,
        ])->save();

        return $version->refresh();
    }

    public function publish(AiPromptVersion $version, User $actor): AiPromptVersion
    {
        if ($version->status === 'published') {
            return $version;
        }

        $this->validateSchemaDefinition($version->response_schema);

        DB::transaction(function () use ($version, $actor): void {
            $version->forceFill([
                'status' => 'published',
                'published_at' => now(),
                'published_by' => $actor->id,
            ])->save();

            $this->audit->record(
                action: 'ai.prompt.published',
                outcome: 'success',
                actor: $actor,
                subjectType: 'ai_prompt_version',
                subjectId: (string) $version->id,
                metadata: [
                    'prompt_id' => $version->prompt_id,
                    'version' => $version->version,
                    'model' => $version->model,
                ],
            );
        });

        return $version->refresh();
    }

    public function latestPublished(string $promptKey): ?AiPromptVersion
    {
        $prompt = AiPrompt::query()->where('key', $promptKey)->where('enabled', true)->first();
        if ($prompt === null) {
            return null;
        }

        $version = AiPromptVersion::query()
            ->where('prompt_id', $prompt->id)
            ->where('status', 'published')
            ->orderByDesc('version')
            ->first();

        if ($version !== null) {
            $version->setRelation('prompt', $prompt);
        }

        return $version;
    }

    /**
     * @param  array<string, mixed>  $schema
     */
    private function validateSchemaDefinition(array $schema): void
    {
        if (($schema['type'] ?? null) !== 'object' || ! isset($schema['properties']) || ! is_array($schema['properties'])) {
            throw ValidationException::withMessages([
                'response_schema' => ['Response schema must be a JSON object schema with properties.'],
            ]);
        }
    }
}
