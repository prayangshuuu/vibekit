# ADR 004 · Integration and file boundaries

**Status** · Accepted for v1 planning.

## REST and token decisions

Scramble generates OpenAPI 3.1 from API routes, resources and form requests. Explicitly enrich inferred schemas for security, errors, conditional fields and cursor links. Publish a Swagger UI and JSON spec in local/staging. In production restrict interactive docs to admin sessions or explicitly publish a sanitized static public contract. Use Sanctum scoped bearer tokens and same-origin sessions. Adapters call the same policy-aware service actions. [Scramble setup](https://scramble.dedoc.co/installation) · [Sanctum](https://laravel.com/docs/12.x/sanctum)

## Files

Keep quarantined uploads on a private disk. Verify detected MIME, size and allowlist. Decode/re-encode images with pixel limits and strip metadata. Accept PNG/JPEG/WebP for avatars and branding, PNG/JPEG/WebP/PDF/TXT for ticket files, UTF-8 TXT/Markdown for AI, and normalize the favicon to PNG. Reject executable and active markup files and keep pending or failed malware scans inaccessible in production. Use generated storage keys and short-lived authorized application download links that recheck viewer, visibility and deletion on every access. Public branding uses a narrowly scoped safe serving route. Serve downloads with appropriate content disposition and nosniff. Expire pending uploads and remove orphaned objects with retryable cleanup. Exports share the private delivery path and add sudo and artifact expiry checks.

## Webhooks

An outbox written in the same transaction as the domain change stores only a minimal event snapshot. A leased worker expands subscriptions into unique endpoint/event deliveries. Each attempt records timestamps, status, duration and a redacted failure class. Use stable delivery/event IDs and a new timestamp/signature per attempt. Retry network failures, timeouts, 429 and 5xx with jitter, respecting bounded Retry-After. Use at most five automatic attempts over 24 hours. Manual retry creates a new attempt for a failed delivery under sudo and respects endpoint ownership, destination revalidation and feature/account state. Force JSON and cap response size. Do not store remote body or credentials.

Allow HTTPS on port 443 and deny userinfo/fragments. Resolve addresses at send time, reject non-public or special-use addresses including IPv6-mapped forms, bind connection to a validated destination, keep TLS hostname verification and disable redirects. Enforce an independent egress policy that blocks private networks and metadata endpoints. Revalidate every attempt. Rotate secrets under sudo, sign new attempts with the active encrypted secret, and make the old key unavailable to app delivery once rotated. The receiver can allow overlap out of band. [OWASP SSRF prevention](https://cheatsheetseries.owasp.org/cheatsheets/Server_Side_Request_Forgery_Prevention_Cheat_Sheet.html)

## Referrals

Use a random public referral code and signed first-touch attribution cookie. Signup claims a single referral transactionally within a 30-day window. Verification of the referred account triggers eligibility checks. Detect self-attribution, repeated or conflicting invite claims, disposable-email signals if configured and unusual signup velocity. Queue suspicious conversions for an audited admin decision. Reward once via an immutable ledger entry. Store invite email encrypted with a dedicated keyed dedupe fingerprint. Rate-limit invites, use an opaque signed invite link, track accepted link visits and signup/verification, and avoid tracking pixels. Minimize retention for raw click data and avoid exposing invitee details in leaderboards.

## Consequences

The storage pipeline is shared across feature owners and policy tests. Outbound HTTP requires DB outbox, durable retries, URL validation and production network controls. The starter exposes a small explicit webhook event catalog, with new event families added through versioned payload contracts.
