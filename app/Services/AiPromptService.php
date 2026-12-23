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

    /** The key is what API clients send, so it is set once. */
    public function createPrompt(string $key, string $name, bool $enabled, User $actor): AiPrompt
    {
        if (AiPrompt::query()->where('key', trim($key))->exists()) {
            throw new ApiException(409, 'ai_prompt_exists', 'A prompt with this key already exists.');
        }

        return $this->savePrompt($key, $name, $enabled, $actor);
    }

    public function savePrompt(string $key, string $name, bool $enabled, User $actor): AiPrompt
    {
        return DB::transaction(function () use ($key, $name, $enabled, $actor): AiPrompt {
            $prompt = $this->upsertPrompt($key, $name, $enabled);
            $this->audit->record(
                action: 'ai.prompt.saved',
                outcome: 'success',
                actor: $actor,
                subjectType: 'ai_prompt',
                subjectId: (string) $prompt->id,
                metadata: ['key' => $prompt->key, 'enabled' => $prompt->enabled],
            );

            return $prompt;
        });
    }

    public function currentDraft(AiPrompt $prompt): ?AiPromptVersion
    {
        return $prompt->versions()->where('status', 'draft')->latest('version')->first();
    }

    /**
     * Each prompt has at most one draft being worked on.
     *
     * @param  array<string, mixed>  $responseSchema
     */
    public function saveDraft(AiPrompt $prompt, string $systemPrompt, array $responseSchema, string $model): AiPromptVersion
    {
        $draft = $this->currentDraft($prompt);

        return $draft instanceof AiPromptVersion
            ? $this->updateDraft($draft, $systemPrompt, $responseSchema, $model)
            : $this->createDraft($prompt, $systemPrompt, $responseSchema, $model);
    }

    /**
     * Prompts that users can run right now.
     *
     * @return list<array{key: string, name: string}>
     */
    public function available(): array
    {
        return array_values(AiPrompt::query()
            ->where('enabled', true)
            ->whereHas('versions', fn ($q) => $q->where('status', 'published'))
            ->orderBy('name')
            ->get()
            ->map(fn (AiPrompt $prompt): array => ['key' => $prompt->key, 'name' => $prompt->name])
            ->all());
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
        $this->validateModel($resolvedModel);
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
    public function updateDraft(AiPromptVersion $version, string $systemPrompt, array $responseSchema, ?string $model = null): AiPromptVersion
    {
        if ($version->status === 'published') {
            throw new ApiException(409, 'immutable_prompt_version', 'Published prompt versions cannot be modified.');
        }

        $this->validateModel($model ?? $version->model);
        $this->validateSchemaDefinition($responseSchema);

        $version->forceFill([
            'model' => $model ?? $version->model,
            'system_prompt' => trim($systemPrompt),
            'response_schema' => $responseSchema,
        ])->save();

        return $version->refresh();
    }

    public function publish(AiPromptVersion $version, User $actor, ?string $reason = null): AiPromptVersion
    {
        if ($version->status === 'published') {
            return $version;
        }

        $this->validateSchemaDefinition($version->response_schema);

        DB::transaction(function () use ($version, $actor, $reason): void {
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
                reason: $reason,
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

    private function validateModel(string $model): void
    {
        /** @var list<string> $allowedModels */
        $allowedModels = config('services.gemini.allowed_models', ['gemini-2.5-flash', 'gemini-2.5-flash-lite']);

        if (! in_array($model, $allowedModels, true)) {
            throw ValidationException::withMessages(['model' => ["Model '{$model}' is not in the approved allowlist."]]);
        }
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
