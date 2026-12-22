# PostgreSQL schema specification

Status: planned. PostgreSQL 17, pgvector provisioned before AI migrations. CI uses the same database and extension versions as local and staging. Use a separate migration role and least-privilege application/worker credentials. All timestamps are `timestamptz` in UTC. Unless declared otherwise, each table uses a bigint identity `id`, references bigint IDs, has `created_at` and `updated_at` and requires all listed fields. Immutable event rows use creation time only. Session IDs are framework strings, externally exposed as separate opaque IDs. Public entity IDs serialize as decimal strings. `?` marks nullable columns. Named state values use text and CHECK constraints. Use standard Laravel package migrations where applicable and add listed columns/constraints by migration. Set explicit lengths at application and DB boundaries for identifiers and bounded text. Add B-tree indexes on FK columns unless a listed composite begins with that key. Ordered pageable indexes include the documented sort plus ID tie-breaker. Verify plans with PostgreSQL fixtures.

## Core identity and privacy

| Table | Columns and constraints | Relationships and indexes |
| --- | --- | --- |
| `users` | name, email, email_normalized UNIQUE, email_verified_at?, password? (Laravel digest), role (user/admin, default user), status (active/suspended/banned/deletion_pending), suspended_until?, reset_required_at?, auth_revision bigint default 0, webauthn_user_handle UNIQUE bytea, avatar_upload_id?, deleted_at?, remember_token? | Restrict primary-email uniqueness until purge. Search via normalized email/name using pg_trgm only if provisioned, otherwise indexed prefix search. Index role/status/id and created_at/id. |
| `sessions` | Laravel session ID/payload, user_id?, opaque_id UNIQUE, last_activity, ip_address inet?, user_agent?, auth_method?, auth_revision?, authenticated_at?, sudo_at? | Index user_id/last_activity and expiration. Cascade user sessions at deletion. Keep credential and factor material out of session payloads. |
| `password_reset_tokens` | Laravel email key, hashed token, created_at | One per normalized email; cleanup by expiry. Clear on identity change or successful use. |
| `auth_challenges` | purpose, challenge UUID UNIQUE, user_id?, session_fingerprint, new_email_ciphertext?, verifier?, public_challenge?, attempts smallint, expires_at, consumed_at? | Purpose-specific checks distinguish OTP and WebAuthn. Index user/purpose/expiry and expiry for cleanup. Consume or increment attempts with row lock. Cascade on user purge. |
| `user_totp_credentials` | user_id UNIQUE, secret_ciphertext, confirmed_at?, last_accepted_step? | Cascade on purge. Monotonic step checked/updated under lock. Pending enrollment expires. |
| `recovery_codes` | user_id, code_hash, used_at? | Index user_id/used_at. Regeneration clears old codes transactionally. Cascade on purge. |
| `passkeys` | user_id, credential_id bytea UNIQUE, public_key bytea, sign_count bigint, transports jsonb, backup_eligible, backup_state, name, last_used_at? | Cascade on user purge. Metadata handled with WebAuthn library. |
| `oauth_identities` | user_id, provider_key, provider_subject, linked_at | UNIQUE provider_key/provider_subject and user_id/provider_key. Cascade on purge. No access/refresh tokens. |
| `sign_in_events` | user_id?, occurred_at, ip_address inet?, device?, browser?, method, status, reason_code?, request_id | Index user_id/occurred_at/id and event age. User view only shows attributable events. Purge user history on erasure and prune others after 90 days. |
| `impersonation_sessions` | actor_id?, target_id?, session_fingerprint, started_at, expires_at, ended_at?, reason, ended_reason? | One open record per actor session via partial unique index. NULL actor/target on purge. Audit exit/expiry and expire unusable records. |
| `personal_data_exports` | user_id, status (pending/ready/failed/expired), upload_id?, failure_code?, expires_at, completed_at? | Index user_id/created_at/id and expiry. Expire artifacts and retain metadata only while necessary. |
| `account_deletions` | user_id? UNIQUE while open, requested_at, purge_after, status, claimed_until?, completed_at?, restored_at? | Partial due-job index by status/purge_after; clear subject reference once purged. |
| `personal_access_tokens` | Sanctum owner, name, token UNIQUE (Sanctum digest), abilities, last_used_at?, expires_at | Use Sanctum relation with user owner only. Index expiry; revoke by deletion and cascade on user purge via owner cleanup. |
| `idempotency_records` | user_id, route_key, key UUID, request_fingerprint, state, response_status?, safe_response_ref?, expires_at | UNIQUE user_id/route_key/key, index expires_at. Scope by HTTP method within route_key. Atomically claim before side effect and do not store plaintext token responses. |

## Administration and content

| Table | Columns and constraints | Relationships and indexes |
| --- | --- | --- |
| `app_settings` | key UNIQUE, value_jsonb?, value_ciphertext?, key_version?, updated_by?, revision bigint | CHECK exactly one value representation. Setting type is from an application allowlist. Mask secret presence. Null updater on purge. |
| `settings_revisions` | singleton id, revision bigint | Increment in the setting mutation transaction. Use this revision to version cached snapshots. |
| `audit_events` | actor_id?, immutable scoped actor_ref?, subject_type?, subject_id?, action, outcome, reason?, occurred_at, request_id, metadata jsonb | Insert-only application API. Index actor_id/occurred_at/id, subject_type/subject_id/occurred_at/id, action/occurred_at/id. Restricted pruning/pseudonymization role. Metadata validated by event-specific allowlists. |
| `legal_documents` | type UNIQUE (terms/privacy), active_version_id? | Pointer must target own version, via composite FK. |
| `legal_document_versions` | legal_document_id, version int, title, body_markdown, published_at? | UNIQUE legal_document_id/version and legal_document_id/id. Published content immutable. |
| `legal_acceptances` | user_id, legal_version_id, accepted_at | UNIQUE user_id/legal_version_id; cascade with user, restrict removal of referenced versions. |
| `plans` | code UNIQUE, name, entitlements jsonb, enabled | Seed default plan idempotently. Validate known entitlement types; never confer a role. |
| `user_plans` | user_id UNIQUE, plan_id, assigned_at | One current plan per user; default fallback on no row. Cascade user, restrict plan removal while in use. |
| `faq_categories` | slug UNIQUE, title, sort_order int, published_at? | Index sort_order/id for published browse. |
| `faq_items` | category_id, slug UNIQUE, title, body_markdown, sort_order int, published_at?, search_vector tsvector | GIN on search_vector from normalized title/plain text; B-tree category_id/sort_order/id. Both entry and category must be published. Restrict category deletion until items are moved or removed. |
| `notifications` | Laravel UUID id, user_id, type, data jsonb, read_at? | Index user_id/created_at/id and partial unread. Cascade on purge. Payload contains safe labels and allowlisted relative paths. |
| `notification_preferences` | user_id, category, in_app boolean, email boolean | UNIQUE user_id/category. Cascade on purge. Defaults are both enabled per optional category. |

## Support and file storage

| Table | Columns and constraints | Relationships and indexes |
| --- | --- | --- |
| `uploads` | owner_id?, purpose, disk, object_key UNIQUE, file_name?, detected_mime, byte_size, sha256, status (pending/ready/rejected/deleting), expires_at?, scan_completed_at? | Index owner_id/purpose and status/expires_at. No public path. Store user-facing filename without path or controls. Expire unclaimed files and record object-deletion state before eventual DB removal. |
| `support_tickets` | user_id, assignee_id?, subject, status (open/waiting_support/waiting_user/resolved/closed), priority (low/normal/high/urgent), closed_at? | Index user_id/created_at/id and admin status/priority/assignee/updated_at. Cascade on owner purge, null assignee on admin purge. |
| `support_messages` | ticket_id, author_id?, kind (reply/internal_note), body | Index ticket_id/created_at/id and ticket_id/kind/created_at/id. Cascade from ticket. Null author on purge if retained for the ticket owner. |
| `support_message_uploads` | message_id, upload_id UNIQUE | Cascade link from message. Attach only owned, ready, purpose-matching files under lock. Effective visibility inherits message kind and ticket policy. |

## Outbound integrations and referral tracking

| Table | Columns and constraints | Relationships and indexes |
| --- | --- | --- |
| `webhook_endpoints` | user_id, url, secret_ciphertext, secret_version, enabled, deleted_at? | Index user_id/created_at/id. Disable immediately on revoke; clear secret on deletion. Mark old deliveries unavailable for retries. |
| `webhook_subscriptions` | webhook_endpoint_id, event_type | UNIQUE endpoint/event_type; cascade from endpoint. |
| `outbox_events` | event_uuid UNIQUE, owner_id?, type, version, payload jsonb, occurred_at, processed_at?, available_at, claimed_until? | Partial available_at/id index for unprocessed jobs. Transactional insert, leasing and unique child delivery prevent duplicate fan-out. Remove payloads on purge. |
| `webhook_deliveries` | endpoint_id, outbox_event_id, delivery_uuid UNIQUE, status (pending/succeeded/failed/cancelled), attempt_count, next_at?, last_attempt_at?, claimed_until? | UNIQUE endpoint_id/outbox_event_id; index endpoint_id/created_at/id and partial due index for pending. Preserve attempt history for 90 days. |
| `webhook_delivery_attempts` | delivery_id, attempt_number, attempted_at, initiated_by?, duration_ms?, http_status?, status, error_code?, signing_key_version | UNIQUE delivery_id/attempt_number. Store result metadata only. Worker lease and attempt number bound concurrency. |
| `referral_codes` | user_id UNIQUE, code UNIQUE | One stable code per user. Disable attribution for inactive accounts. |
| `referral_clicks` | referral_code_id, click_uuid UNIQUE, invite_id?, visited_at, abuse_signal_hash? | Index referral_code_id/visited_at/id. No stored raw IP in click data; use a rotating keyed signal fingerprint when necessary. TTL 90 days. |
| `referral_invites` | referrer_id, email_ciphertext, email_fingerprint, invite_token_hash UNIQUE, status (queued/sent/clicked/accepted/expired/failed), expires_at, sent_at?, clicked_at?, accepted_at? | Partial unique active referrer/fingerprint; expire previous rows before creating replacement. Index referrer_id/created_at/id and status/expiry. Delete identifying fields after expiration/retention. |
| `referral_conversions` | referrer_id?, referred_user_id?, click_id?, invite_id?, status (pending/qualified/rewarded/rejected), review_flag?, qualified_at?, rewarded_at? | UNIQUE referred_user_id for live references and CHECK referrer differs when both IDs present. FK click/invite SET NULL on expiry. Preserve aggregate state after anonymization. |
| `referral_rewards` | conversion_id UNIQUE, referrer_id?, reward_type, amount int positive, awarded_at | Immutable ledger by conversion. Null historical identity on purge. Index referrer_id/awarded_at/id. |

## Gemini and pgvector

| Table | Columns and constraints | Relationships and indexes |
| --- | --- | --- |
| `ai_system_prompts` | slug UNIQUE, name, enabled, active_version_id? | Composite FK ensures the pointer is to an own published version. |
| `ai_system_prompt_versions` | prompt_id, version int, system_text, output_schema jsonb, schema_digest, published_at?, created_by? | UNIQUE prompt_id/version and prompt_id/id. Immutable published revision. Null editor on purge. |
| `ai_embedding_profiles` | profile_key UNIQUE, provider, model, dimensions int CHECK 768, settings jsonb, active boolean | One active profile via partial unique. Profile changes require re-embedding and activation of matching revisions. |
| `ai_corpora` | slug UNIQUE, visibility (global/private), owner_id?, revision_epoch bigint | Require an owner for private corpora, require no owner for global corpora. Index owner_id/visibility. Cascade private corpora on purge. |
| `ai_documents` | corpus_id, title, active_revision_id?, archived_at? | Index corpus_id/id. Active revision must belong to this document. |
| `ai_document_revisions` | document_id, revision int, upload_id, embedding_profile_id, content_hash, status (pending/embedding/ready/failed/retired), failure_code? | UNIQUE document_id/revision and document_id/id. Index status/created_at/id for recovery. No query exposure until ready and active. |
| `ai_document_chunks` | revision_id, ordinal int, body text, token_count int, content_hash, embedding vector(768) | UNIQUE revision_id/ordinal. HNSW cosine opclass on embedding. Reject non-finite/zero vectors before writes. Use eligible active revisions, matching profile and user scope in every query. |
| `ai_conversations` | user_id, prompt_id, expires_at | Index user_id/created_at/id and expiry. Cascade on purge. |
| `ai_conversation_turns` | conversation_id, sequence int, role (user/assistant), body_ciphertext, token_count | UNIQUE conversation_id/sequence. Retain bounded tail and prune with conversation expiry. |
| `ai_runs` | user_id, conversation_id?, prompt_version_id, model, status (queued/running/succeeded/failed/cancelled), result jsonb?, error_code?, input_tokens int, output_tokens int, billable_tokens int, latency_ms int?, cache_hit, finished_at?, expires_at | Index user_id/created_at/id, conversation_id/created_at/id and expires_at. CHECK result present only on success. Store prompt/schema revision and chosen model, including cache hits. |
| `ai_daily_usage` | utc_day date, subject_key, user_id?, tokens_reserved bigint, tokens_consumed bigint | UNIQUE utc_day/subject_key, where subject key is global or a user-scoped key. Nonnegative totals; global row locked first. |
| `ai_usage_reservations` | work_key UNIQUE, run_id?, document_revision_id?, utc_day, user_id?, reserved_tokens, consumed_tokens?, state, expires_at | CHECK exactly one work resource. Ledger enables exactly-once reconciliation, including conservative charging of ambiguous provider timeouts. |

Cosine similarity is one minus cosine distance. Use an index-compatible distance sort and threshold at retrieval, then deterministic tie-breaking. Enable bounded iterative index scanning where necessary and use an exact filtered fallback for underfilled eligible results. Profile dimension change uses an additive new column/index or table and dual reindex before switching the pointer. Respect the published HNSW dimensional limit. Test invisible/unpublished documents against near-duplicate public ones. [pgvector docs](https://github.com/pgvector/pgvector)

## Encryption, deletion and operations

- Use authenticated encryption via Laravel for runtime keys, TOTP seeds, webhook secrets, invite emails, pending email changes and bounded AI history. Store cipher metadata with key version where explicit rotation requires it. Encrypt disks, object storage, snapshots and transport. APP_KEY, previous keys and purpose-specific verifier/fingerprint secrets stay in bootstrap secret storage. Rotations re-encrypt or reissue with verified rollback and never place key material in DB.
- Password hashes use Laravel Argon2id. Sanctum and framework reset token digests follow library semantics. Recovery codes use Laravel password hashing, email OTP uses a keyed verifier and high-entropy invite tokens are stored as digests. WebAuthn keys are public. Omit secrets, verifiers and raw provider payloads from all serialization and audit. AI result JSON and indexed corpus data are readable by the DB engine and protected through policy, scope, storage encryption and retention.
- Hold a row/advisory lock for legal publish, enrollment, last-admin mutations, single referral claims/rewards, document activation and sequence generation where relevant. Add constraints before relying on them and assert cross-row visibility rules in transaction tests. Batch and dedupe queue jobs. Use PostgreSQL-backed Laravel jobs and failed_jobs, shared Redis limiters/locks, and scheduled cleanup.
- Default to deliberate cascade for owned ephemeral rows and set-null or explicit pseudonymization for retained governance records. Keep aggregate retained audit/referral data free of email, IP and untouched free-text identifiers. Remove object blobs, cached artifacts and orphaned uploads after transactional tombstones. Coordinate purge with dispatch and handle backup restores with an erasure replay ledger in access-restricted operational storage.
- Encrypt exports separately on private storage and expire by default after 24 hours. Include only allowed data owned by the requesting user. Exclude third-party and admin-only fields, diagnostics, internal notes, secrets and sensitive anti-abuse signals. Keep the export JSON versioned and test deletion/retry against pending uploads, webhooks, mail and AI jobs.

See [API](API_SPEC.md), [security decisions](ADR/002-identity-and-authorization.md) and [AI decisions](ADR/005-gemini-and-retrieval.md).
