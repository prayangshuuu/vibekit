<?php

namespace App\Support\Api;

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\RequireAbilityOrSession;
use App\Http\Middleware\RequireFirstPartySession;
use App\Http\Middleware\RequireSudo;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;

/**
 * Writes AGENT.md: the whole REST API as one file for coding agents.
 * Endpoints and types come from the OpenAPI description and access rules from the routes, so they stay in step with the code.
 */
final class AgentGuide
{
    private const PAGED = 'per_page?: 1-100 (default 20), page?: integer';

    /** What each route does, and the query parameters it reads. */
    public const ROUTES = [
        'api.v1.branding' => ['Get the app name, tagline, colors, logos and announcement.'],
        'api.v1.legal.index' => ['Get the published legal documents.'],
        'api.v1.faq.categories' => ['List FAQ categories.'],
        'api.v1.faq.index' => ['List or search published FAQ entries.', 'q?: string, category?: category slug, '.self::PAGED],
        'api.v1.me' => ['Get the profile of the signed-in user. Use it to check that a token works.'],
        'api.v1.me.update' => ['Change your name or avatar. Upload the avatar first and pass its id; `null` removes it.'],
        'api.v1.me.legal-acceptances' => ['Accept the current legal documents.'],
        'api.v1.me.exports.index' => ['List your personal data exports.'],
        'api.v1.me.exports.store' => ['Request an export of your personal data. It is prepared in the background.'],
        'api.v1.me.exports.download' => ['Download a finished export. Answers 409 `export_pending` until it is ready.'],
        'api.v1.me.deletion' => ['DESTRUCTIVE. Request deletion of your own account. `confirmation` must be `DELETE`.'],
        'api.v1.me.sign-ins' => ['List your recent sign-ins.', 'per_page?: 1-100 (default 50), cursor?: string. Follow `links.next`; there is no page number.'],
        'api.v1.me.sessions.index' => ['List your active browser sessions.'],
        'api.v1.me.sessions.destroy' => ['Sign out one of your other sessions.'],
        'api.v1.me.passkeys.index' => ['List your passkeys.'],
        'api.v1.me.passkeys.update' => ['Rename a passkey.'],
        'api.v1.me.passkeys.destroy' => ['DESTRUCTIVE. Remove a passkey.'],
        'api.v1.me.email-change' => ['Start an email change. A 6-digit code is sent to the new address.'],
        'api.v1.me.email-change.confirm' => ['Finish an email change with the code.'],
        'api.v1.me.password' => ['Change your password.'],
        'api.v1.me.tokens.index' => ['List your API tokens, without their secret value.'],
        'api.v1.me.tokens.store' => ['Create an API token. The token itself is only returned once.'],
        'api.v1.me.tokens.destroy' => ['DESTRUCTIVE. Revoke an API token.'],
        'api.v1.me.notification-preferences.index' => ['List your notification preferences.'],
        'api.v1.me.notification-preferences.update' => ['Change a notification preference. Leave out `type` to change the general one.'],
        'api.v1.notifications.index' => ['List your notifications. `meta` also has `unread_count`.', self::PAGED],
        'api.v1.notifications.read' => ['Mark one notification as read.'],
        'api.v1.notifications.read-all' => ['Mark all notifications as read.'],
        'api.v1.uploads.store' => ['Upload a file as `multipart/form-data`. `purpose` is `avatar` (PNG, JPEG or WebP, 5 MB) or `ticket` (also PDF or plain text, 10 MB).'],
        'api.v1.uploads.show' => ['Get the status of an upload. Poll until it is no longer `pending`.'],
        'api.v1.tickets.index' => ['List your support tickets, newest first.', self::PAGED],
        'api.v1.tickets.store' => ['Open a support ticket.'],
        'api.v1.tickets.show' => ['Get a ticket with its messages.'],
        'api.v1.tickets.messages.index' => ['List the messages of a ticket, oldest first.'],
        'api.v1.tickets.messages.store' => ['Reply to a ticket. Answers 409 `ticket_closed` when it is closed.'],
        'api.v1.tickets.close' => ['Close a ticket.'],
        'api.v1.webhooks.index' => ['List your webhook endpoints.'],
        'api.v1.webhooks.store' => ['Add a webhook endpoint. `signing_secret` is only returned once.'],
        'api.v1.webhooks.update' => ['Change a webhook endpoint.'],
        'api.v1.webhooks.destroy' => ['DESTRUCTIVE. Delete a webhook endpoint.'],
        'api.v1.webhooks.rotate-secret' => ['Replace the signing secret. The new one is only returned once.'],
        'api.v1.webhooks.deliveries.index' => ['List deliveries of an endpoint, newest first.', 'status?: string, '.self::PAGED],
        'api.v1.webhooks.deliveries.show' => ['Get a delivery with its latest attempts.'],
        'api.v1.webhooks.deliveries.retry' => ['Send a failed delivery again.'],
        'api.v1.referrals.me' => ['Get your referral link and results.'],
        'api.v1.referrals.invites.index' => ['List the invites you sent.'],
        'api.v1.referrals.invites.store' => ['Invite someone by email.'],
        'api.v1.ai.runs.index' => ['List your AI runs, newest first.', 'conversation_id?: string, status?: string, '.self::PAGED],
        'api.v1.ai.runs.show' => ['Get an AI run. Poll it until `status` is final; `result` is null until then.'],
        'api.v1.ai.runs.store' => ['Start an AI run in the background. Send an `Idempotency-Key` header (a UUID) so that a retry does not start a second run.'],
        'api.v1.admin.users.index' => ['List or search users.', 'q?: string (name or email), role?: user | admin, status?: string, '.self::PAGED],
        'api.v1.admin.users.actions' => ['Suspend, unsuspend, force a password reset, sign out or change the role of a user.'],
        'api.v1.admin.audit-events.index' => ['List audit log entries, newest first.', 'action?: string, per_page?: 1-100 (default 25), page?: integer'],
        'api.v1.admin.tickets.index' => ['List or search all tickets.', 'q?: string (subject), status?: string, priority?: low | normal | high | urgent, assigned_admin_id?: id, '.self::PAGED],
        'api.v1.admin.tickets.update' => ['Change the status, priority or assignee of a ticket.'],
        'api.v1.admin.referrals.leaderboard' => ['Rank users by referrals.', 'from?: date, to?: date'],
        'api.v1.admin.referrals.review' => ['Approve, reject or reward a referral.'],
    ];

    /** Responses that the OpenAPI description leaves vague or gets wrong. */
    public const RESPONSES = [
        'api.v1.faq.categories' => '200 { data: { id: string; slug: string; name: string; sort_order: number }[] }',
        'api.v1.faq.index' => '200 { data: { id: string; category_slug: string | null; category_name: string | null; question: string; answer_html: string; sort_order: number }[]; meta: { current_page: number; per_page: number; total: number } }',
        'api.v1.me' => '200 { data: ProfileResource }, or only { data: { id: string; legal_current: false } } until the legal documents are accepted',
        'api.v1.me.exports.download' => '200 a JSON file',
        'api.v1.me.sign-ins' => '200 { data: { id: string; occurred_at: string; device: string | null; browser: string | null; ip: string | null; method: string; status: string }[]; links: { next: string | null; prev: null }; meta: { per_page: number } }',
        'api.v1.me.sessions.index' => '200 { data: { id: string; device: string; browser: string; ip: string | null; last_active_at: string; current: boolean }[] }',
        'api.v1.me.tokens.index' => '200 { data: { id: string; name: string; abilities: string[]; expires_at: string | null; last_used_at: string | null; created_at: string | null }[] }',
        'api.v1.me.tokens.store' => '201 { data: { id: string; name: string; abilities: string[]; expires_at: string | null; created_at: string | null; token: string } }',
        'api.v1.notifications.index' => '200 { data: { id: string; type: string; title: string; body: string; action_url: string | null; is_required: boolean; read_at: string | null; created_at: string | null }[]; meta: { unread_count: number; current_page: number; per_page: number; total: number } }',
        'api.v1.referrals.invites.index' => '200 { data: { id: string; email_masked: string; status: string; created_at: string | null; expires_at: string }[]; meta: { current_page: number; per_page: number; total: number } }',
        'api.v1.admin.audit-events.index' => '200 { data: { id: string; action: string; outcome: string; actor_id: string | null; subject_type: string | null; subject_id: string | null; reason: string | null; metadata: Record<string, unknown> | null; occurred_at: string }[]; meta: { current_page: number; per_page: number; total: number } }',
        'api.v1.admin.tickets.index' => '200 { data: { id: string; user_id: string; assigned_admin_id: string | null; subject: string; status: string; priority: string; last_reply_at: string | null }[]; meta: { current_page: number; per_page: number; total: number } }',
        'api.v1.admin.referrals.leaderboard' => '200 { data: { referrer_id: string; clicks: number; signups: number; qualified: number; rewarded: number }[] }',
    ];

    /** @var array<string, true> */
    private array $usedTypes = [];

    /**
     * @param  array<string, mixed>  $spec  The OpenAPI description
     */
    public function __construct(private readonly array $spec) {}

    public function toMarkdown(): string
    {
        $endpoints = $this->endpoints();

        return view('docs.agent-guide', [
            'app' => (string) config('app.name'),
            'baseUrl' => url('/api/v1'),
            'siteUrl' => url('/'),
            'endpoints' => $endpoints,
            'count' => array_sum(array_map(count(...), $endpoints)),
            'types' => $this->types(),
        ])->render();
    }

    /**
     * @return array<string, list<array{method: string, path: string, summary: string, access: string, query: ?string, body: ?string, multipart: bool, success: list<string>}>>
     */
    private function endpoints(): array
    {
        $groups = [];

        foreach ($this->list($this->spec, 'paths') as $path => $operations) {
            foreach (array_intersect_key((array) $operations, array_flip(['get', 'post', 'put', 'patch', 'delete'])) as $method => $operation) {
                $operation = (array) $operation;
                $route = $this->route(strtoupper($method), 'api'.$path);
                $name = (string) $route?->getName();
                $about = self::ROUTES[$name] ?? [(string) ($operation['summary'] ?? '')];
                $content = $this->list($this->list($operation, 'requestBody'), 'content');
                $group = (string) ($this->list($operation, 'tags')[0] ?? 'Other');

                $groups[$group][] = [
                    'method' => strtoupper($method),
                    'path' => (string) preg_replace('#^/v1#', '', (string) $path),
                    'summary' => $about[0],
                    'access' => $this->access($route, ($operation['security'] ?? null) === []),
                    'query' => $about[1] ?? null,
                    'body' => $content === [] ? null : $this->type($this->list((array) reset($content), 'schema')),
                    'multipart' => array_key_exists('multipart/form-data', $content),
                    'success' => isset(self::RESPONSES[$name]) ? [self::RESPONSES[$name]] : $this->success($this->list($operation, 'responses')),
                ];
            }
        }

        ksort($groups);

        return $groups;
    }

    private function route(string $method, string $uri): ?Route
    {
        foreach (Routes::getRoutes()->getRoutesByMethod()[$method] ?? [] as $route) {
            if ($route->uri() === $uri) {
                return $route;
            }
        }

        return null;
    }

    private function access(?Route $route, bool $isPublic): string
    {
        $middleware = array_filter($route?->gatherMiddleware() ?? [], is_string(...));

        foreach ($middleware as $name) {
            if (str_starts_with($name, RequireAbilityOrSession::class.':')) {
                return 'Token with `'.substr($name, strlen(RequireAbilityOrSession::class) + 1).'`';
            }
        }

        if ($isPublic) {
            return 'Public, no token';
        }

        return implode(', ', array_filter([
            in_array(RequireFirstPartySession::class, $middleware, true) ? 'BROWSER ONLY, tokens are refused' : 'Signed in',
            in_array(EnsureRole::class.':admin', $middleware, true) ? 'admins' : null,
            in_array(RequireSudo::class, $middleware, true) ? 'identity confirmed in the last 10 minutes' : null,
        ]));
    }

    /**
     * @param  array<array-key, mixed>  $responses
     * @return list<string>
     */
    private function success(array $responses): array
    {
        $lines = [];

        foreach ($responses as $status => $response) {
            if ((int) $status >= 200 && (int) $status < 300) {
                $content = $this->list((array) $response, 'content');
                $schema = $this->list((array) reset($content), 'schema');
                $lines[] = $status.' '.($schema === [] ? '(no body)' : $this->type($schema));
            }
        }

        return $lines;
    }

    /** @return array<string, string> */
    private function types(): array
    {
        $schemas = $this->list($this->list($this->spec, 'components'), 'schemas');
        $types = [];

        // Writing one type can bring in more, so repeat until there is nothing new.
        while (($missing = array_diff_key($this->usedTypes, $types)) !== []) {
            foreach (array_keys($missing) as $name) {
                $types[$name] = $this->type((array) ($schemas[$name] ?? []), 0, true);
                if ($name === 'ProfileResource') {
                    $types[$name] = str_replace(['legal_current: string;', 'avatar_url: string;'], ['legal_current: boolean;', 'avatar_url: string | null;'], $types[$name]);
                }
            }
        }

        ksort($types);

        return $types;
    }

    /**
     * A JSON schema in TypeScript notation, which is shorter than JSON and familiar to agents.
     *
     * @param  array<array-key, mixed>  $schema
     */
    private function type(array $schema, int $depth = 0, bool $isMultiline = false): string
    {
        if (isset($schema['$ref'])) {
            $name = basename((string) $schema['$ref']);
            $this->usedTypes[$name] = true;

            return $name;
        }

        foreach (['anyOf', 'oneOf', 'allOf'] as $key) {
            if (isset($schema[$key])) {
                return implode($key === 'allOf' ? ' & ' : ' | ', array_unique(array_map(fn (mixed $option): string => $this->type((array) $option, $depth), (array) $schema[$key])));
            }
        }

        if (array_key_exists('const', $schema)) {
            return (string) json_encode($schema['const']);
        }

        if (isset($schema['enum'])) {
            return implode(' | ', array_map(static fn (mixed $value): string => (string) json_encode($value), (array) $schema['enum']));
        }

        $types = (array) ($schema['type'] ?? 'unknown');

        return implode(' | ', array_map(fn (mixed $type): string => match ($type) {
            'integer' => 'number',
            'array' => $this->arrayType($schema, $depth),
            'object' => $this->objectType($schema, $depth, $isMultiline),
            default => (string) $type,
        }, $types));
    }

    /** @param  array<array-key, mixed>  $schema */
    private function arrayType(array $schema, int $depth): string
    {
        $item = $this->type($this->list($schema, 'items'), $depth);

        return str_contains($item, ' | ') ? "({$item})[]" : "{$item}[]";
    }

    /** @param  array<array-key, mixed>  $schema */
    private function objectType(array $schema, int $depth, bool $isMultiline): string
    {
        $properties = $this->list($schema, 'properties');
        if ($properties === []) {
            return 'Record<string, unknown>';
        }

        $required = $this->list($schema, 'required');
        $fields = [];

        foreach ($properties as $name => $property) {
            $property = (array) $property;
            $limits = $isMultiline ? $this->limits($property) : '';
            $fields[] = $name.(in_array($name, $required, true) ? '' : '?').': '.$this->type($property, $depth + 1).';'.($limits === '' ? '' : " // {$limits}");
        }

        return $isMultiline ? "{\n  ".implode("\n  ", $fields)."\n}" : '{ '.rtrim(implode(' ', $fields), ';').' }';
    }

    /** @param  array<array-key, mixed>  $schema */
    private function limits(array $schema): string
    {
        $labels = ['format' => 'format', 'minLength' => 'min length', 'maxLength' => 'max length', 'minimum' => 'min', 'maximum' => 'max', 'minItems' => 'min items', 'maxItems' => 'max items'];
        $limits = [];

        foreach ($labels as $key => $label) {
            if (isset($schema[$key]) && is_scalar($schema[$key])) {
                $limits[] = "{$label} {$schema[$key]}";
            }
        }

        return implode(', ', $limits);
    }

    /**
     * @param  array<array-key, mixed>  $from
     * @return array<array-key, mixed>
     */
    private function list(array $from, string $key): array
    {
        return is_array($from[$key] ?? null) ? $from[$key] : [];
    }
}
