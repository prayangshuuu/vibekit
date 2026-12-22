# REST API v1

Status: planned. Base path `/api/v1`. Requests and responses use UTF-8 JSON unless a route specifies multipart or a file response. JSON keys use snake_case. IDs are opaque positive decimal strings (including on foreign fields) unless specified. Dates are UTC RFC 3339 strings. Clients send `Accept: application/json`. Optional nullable fields are explicitly described in the generated schema. PATCH changes only supplied fields. Unknown input fields fail validation. Return `X-Request-Id` on every response and `Cache-Control: no-store` for private responses and credentials.

## Authentication and authorization

Browser authentication and credential ceremonies use same-origin web routes with Fortify or custom session controllers. Browser clients bootstrap CSRF via `GET /sanctum/csrf-cookie` and send the XSRF header with cookie-authenticated mutations. Scoped bearer tokens authenticate via `Authorization: Bearer …`. A request carrying both an active session cookie and bearer header is rejected with `400 ambiguous_authentication`. Bearer routes still enforce role, verified active identity, current legal acceptance, feature rules and ownership. The supported abilities are `profile:read`, `tickets:read`, `tickets:write`, `webhooks:read`, `ai:read`, and `ai:run`. Require at least one explicit ability and reject wildcards. Write and run abilities do not imply read abilities. Requests to admin routes and sudo actions require sessions. There is no token endpoint that exchanges credentials for a general-purpose session. [Sanctum](https://laravel.com/docs/12.x/sanctum) · [Laravel CSRF](https://laravel.com/docs/12.x/csrf)

`P` means public, `S` current first-party user session, `S+` sudo session, `A` admin session, `A+` admin sudo. Public routes may still apply rate limits and flags. A listed ability permits either a first-party session or a bearer token with that ability. A session carries an effective identity for policy checks and treats token ability as satisfied only after role, status and ownership checks. Routes marked † allow users with outdated legal acceptance. Impersonation never accesses v1. Parent-child IDs are scoped under ownership to prevent unrelated nested lookup. Inaccessible owned resources return 404.

## Responses, input limits and pagination

Single item responses have a `data` object. Creates return 201 and Location when a read endpoint exists, queued actions return 202, and successful bodyless actions return 204. List responses use `data`, `links.next`, `links.prev`, and `meta.per_page`; links are relative and nullable. Query parameters are `cursor` and `per_page`, default 50, range 1–100. No total counts. Lists default to descending creation timestamp and ID; audit/sign-ins use occurrence timestamp and ID; FAQ uses ascending sort order and ID; leaderboard uses descending reward count and ascending user ID. Cursor binds route, authenticated subject, filters, page size and sort; changing those starts a new list. Invalid cursors return 422. Concurrent writes can move records between page requests.

All errors use this envelope, including JSON returned for auth, authorization, validation, routing and service failures.

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Check the highlighted fields.",
    "details": {"name": ["Name is required."]},
    "request_id": "01KEX9MSAZC9K7YJEZ4TRQZYC4"
  }
}
```

| HTTP | Stable codes |
| --- | --- |
| 400 | `invalid_json`, `ambiguous_authentication` |
| 401 | `unauthenticated` |
| 403 | `forbidden`, `account_unavailable`, `verification_required`, `reset_required`, `legal_acceptance_required`, `sudo_required`, `feature_disabled` |
| 404 / 405 | `not_found` / `method_not_allowed` |
| 409 | `state_conflict`, `idempotency_conflict` |
| 413 / 415 | `payload_too_large` / `unsupported_media_type` |
| 419 | `csrf_mismatch` |
| 422 | `validation_failed`, `invalid_cursor`, `challenge_invalid` |
| 429 | `rate_limited`, `quota_exceeded` |
| 500 / 502 / 503 / 504 | `internal_error` / `provider_error`, `invalid_provider_output` / `maintenance`, `service_unavailable` / `provider_timeout` |

`details` is an object with field-keyed arrays of messages for validation and empty otherwise. Include numeric seconds in Retry-After for maintenance, throttling and UTC-day reset quotas. Defaults are 60 requests/minute per user/token or anonymous IP, plus tighter auth and side-effect limits. Apply 2/minute for webhook retry, 5 invites/hour, 1 export/day and AI limits in ADR 005. Auth flows have per-purpose controls in ADR 002. Account suspension/ban failures avoid exposing state on unauthenticated entry points.

Operations marked ‡ require `Idempotency-Key` (UUID). Bind to identity, method and route. For 24 hours, identical canonical input returns the previous response or `409 state_conflict` while processing, and different input returns `409 idempotency_conflict`. Persist only safe response references; credential creation never replays plaintext. Treat ambiguous provider outcomes as consumed dispatches for the same key.

## User and public routes

All paths below are relative to `/api/v1`. The parameter names and filters below define the input contract. Empty-body commands accept no fields. Unless stated, definitions cover all successful response fields excluding the response envelope.

| Method and path | Access | Input and response |
| --- | --- | --- |
| GET /branding | P | Branding name, tagline, theme colors, logo URLs, favicon URL and current nullable announcement. |
| GET /legal | P | Current published `terms` and `privacy` objects with version, title, sanitized content and published_at. |
| POST /me/legal-acceptances | S † | `terms_version, privacy_version`; 204 or 409 if stale. |
| GET /me | `profile:read` for bearer, S † for session | Self profile fields `id,name,email,email_verified_at,avatar_url,role,legal_current`. With outdated terms return only id and legal_current. |
| PATCH /me | S | `name,avatar_upload_id`; nullable avatar clears it. Returns self profile. |
| POST /me/email-change | S+ | `email`; 202 login-independent challenge receipt `challenge_id,expires_at`, with no identity lookup result. |
| POST /me/email-change/confirm | S+ | `challenge_id,code`; 204 or generic challenge error. |
| POST /me/password | S+ | `password,password_confirmation,revoke_other_sessions`; 204. |
| GET /me/sign-ins | S | Rows with `id,occurred_at,device,browser,ip,method,status`. |
| GET /me/sessions | S | Rows with opaque `id,device,browser,ip,last_active_at,current`. |
| DELETE /me/sessions/{session} | S+ | 204, current session is terminated through logout. |
| GET /me/passkeys | S | `id,name,created_at,last_used_at`. |
| PATCH /me/passkeys/{passkey} | S+ | `name`; passkey resource. |
| DELETE /me/passkeys/{passkey} | S+ | 204 after credential availability check. |
| GET /me/notification-preferences | S | `categories` keyed by category to `in_app,email` booleans. |
| PATCH /me/notification-preferences | S | `categories` patch on known optional keys `support,referral,product`; returns preferences. |
| GET /me/exports | S+ † | Rows with `id,status,created_at,expires_at`. |
| POST /me/exports ‡ | S+ † | 202 export resource. |
| GET /me/exports/{export}/download | S+ † | Private JSON attachment; 404 if expired, 409 if pending. |
| POST /me/deletion | S+ † | `confirmation` must equal `DELETE`; 204 with sessions terminated. |
| GET /me/tokens | S+ | Rows with `id,name,abilities,expires_at,last_used_at,created_at`. |
| POST /me/tokens | S+ | `name,abilities,expires_at`; 201 token resource with one-time `token`. |
| DELETE /me/tokens/{token} | S+ | 204. |
| GET /webhooks | `webhooks:read` | List endpoint resources `id,url,subscribed_events,enabled,created_at`. |
| POST /webhooks | S+ | `url,subscribed_events,enabled`; 201 endpoint with one-time `signing_secret`. |
| PATCH /webhooks/{endpoint} | S+ | Same mutable fields; returns endpoint. |
| DELETE /webhooks/{endpoint} | S+ | 204; cancels pending delivery. |
| POST /webhooks/{endpoint}/rotate-secret | S+ | 200 with new one-time `signing_secret`. |
| GET /webhooks/{endpoint}/deliveries | `webhooks:read` | Filter `status`; rows with `id,event,status,attempt_count,last_attempt_at,created_at`. |
| GET /webhooks/{endpoint}/deliveries/{delivery} | `webhooks:read` | Delivery plus bounded attempts with `number,status,http_status,duration_ms,attempted_at`. |
| POST /webhooks/{endpoint}/deliveries/{delivery}/retry ‡ | S+ | 202 delivery resource if failed and eligible. |
| POST /uploads | S | Multipart `purpose` (avatar or ticket), `file`; 201 `id,status,expires_at`, pending until approved. |
| GET /uploads/{upload} | S | Own upload `id,status,expires_at`, for scan polling. |
| GET /tickets | `tickets:read` | Filter `status`; rows with `id,subject,status,priority,created_at,updated_at`. |
| POST /tickets ‡ | `tickets:write` | `subject,body,upload_ids?`; 201 ticket. Token authors can omit attachments. |
| GET /tickets/{ticket} | `tickets:read` | Ticket resource; messages paginated separately. |
| GET /tickets/{ticket}/messages | `tickets:read` | `id,body,author_type,created_at,attachments[]` (id, filename, MIME, bytes). Internal notes omitted. |
| POST /tickets/{ticket}/messages ‡ | `tickets:write` | `body,upload_ids?`; 201 message resource. |
| POST /tickets/{ticket}/close | `tickets:write` | 204. |
| GET /faq/categories | P | Published `id,slug,title,sort_order`. |
| GET /faq | P | `q?,category?`; published `id,category_id,slug,title,content_html,sort_order`. |
| GET /notifications | S | Filter `unread`; rows with `id,type,title,message,action_path,read_at,created_at`. |
| PATCH /notifications/{notification} | S | `read:true`; 204. |
| POST /notifications/read-all | S | 204 for all items existing when requested. |
| GET /referrals/me | S | `code,url,clicks,signups,qualified,rewarded`. |
| GET /referrals/invites | S | `id,status,created_at,expires_at` with masked email. |
| POST /referrals/invites ‡ | S | `email`; generic 202 invite receipt or generic acknowledgement if ineligible. |
| POST /ai/runs ‡ | `ai:run` | `prompt_key,input,conversation_id?`; 202 `ai_run` stub with Location. |
| GET /ai/runs/{run} | `ai:read` | Owned run `id,conversation_id,status,result,error_code,prompt_version,model,input_tokens,output_tokens,cache_hit,latency_ms,created_at`; result nullable until success. |
| GET /ai/runs | `ai:read` | List owned recent runs; optional `conversation_id,status`. |

An API AI submission admits and reserves budgets or rejects before returning 202. A queue job handles work within a deadline. Polling returns HTTP 200 for a stored run even after provider/validation failure, with the terminal state and safe error code. Queue execution checks current owner, entitlement, flags, and deadline. Repeated submissions are idempotent. A cache hit returns a persisted succeeded run through the same 202 contract.

## Browser workflows and admin routes

The web layer owns `/login`, `/register`, `/logout`, email verification, password reset, OTP start/verify, TOTP enroll/confirm/disable/challenge/recovery, WebAuthn enroll/sign-in options and finish, sudo confirmation, OAuth redirect/callback/link/unlink, `/r/{code}`, signed invite clicks, and authorized file link issuance and download. Use same-origin CSRF for POST actions and library ceremony payloads for WebAuthn. Use redirects/Inertia validation at this boundary. Browser discovery and actor-dependent management use the shared services. OAuth callback and verification links validate state or signed material before side effects. Downloads support cookie-authenticated links with user, resource and expiry binding.

Filament owns operational CRUD for settings, flags, legal versions, FAQ, queue, AI prompts/documents and provider config. v1 includes these admin integration routes, all requiring admin sessions. Internal notes are admin-only Filament resources.

| Method and path | Access | Input and response |
| --- | --- | --- |
| GET /admin/users | A | `q,role,status,verified` filters; rows with `id,name,email,role,status,email_verified_at`. |
| POST /admin/users/{user}/actions | A+ | `action,reason,role?,suspended_until?`; switch by action `set_role,suspend,ban,reactivate,verify_email,force_password_reset,revoke_sessions`; 204. |
| GET /admin/audit-events | A | `actor_id,subject_id,action,from,to`; rows with `id,actor_id,subject_type,subject_id,action,outcome,reason,occurred_at,request_id`. |
| GET /admin/referrals/leaderboard | A | Optional date range; rows with `referrer_id,clicks,signups,qualified,rewarded`. |
| POST /admin/referrals/{conversion}/review | A+ | `decision,reason` with `approve,reject,reward`; 204 on valid transition. |

Use character limits of 120 for display names, 200 for subjects, 10,000 for support messages, 1,000 for audit reasons, and 2,048 for webhook URLs. Admin filters allowlisted only. See [PRD](PRD.md) for other limits. Separate status codes and scopes in OpenAPI, and contract-test pagination, auth rejection and error examples.

## Webhook consumer contract

Catalog: `ticket.created`, `ticket.replied`, `ticket.closed`, `referral.qualified`, `referral.rewarded`. Emit to the owner only and exclude internal notes and private bodies. JSON has `id,type,version,occurred_at,data`, where data contains `ticket_id,status` or `conversion_id,status`. Include `Webhook-Id` (stable delivery ID), `Webhook-Timestamp` (Unix seconds) and `Webhook-Signature` (`v1=` plus lowercase hex HMAC-SHA256). The signed bytes are ASCII delivery ID, dot, timestamp, dot, then raw body. Use the disclosed secret string as UTF-8 key. Consumers check timestamp within five minutes, compare signatures in constant time, and dedupe on delivery ID. A 2xx acknowledges receipt. See [delivery policy](ADR/004-integrations-and-storage.md).

## OpenAPI publication

Generate OpenAPI 3.1 JSON at `/docs/api/v1.json` and Swagger UI at `/docs/api` under the ADR 004 publication policy. Export the spec in CI, lint it, assert every v1 route has the expected operation/security and verify representative request/response schemas against feature tests. Additive changes may ship in v1. Breaking changes need a new API version and an approved migration/deprecation window.
