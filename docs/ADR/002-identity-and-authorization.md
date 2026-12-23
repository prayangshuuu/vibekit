# ADR 002 · Identity, authorization and privacy lifecycle

**Status** · Accepted for v1 planning.

## Identity and factors

Build on Fortify, Socialite, Sanctum and a maintained WebAuthn library such as web-auth/webauthn-lib. Browser auth and credential enrollment use same-origin session routes. Password, OTP, verified OAuth and WebAuthn converge on a short-lived pending login and complete required second factor before issuing a regenerated session. Use Laravel password hashing with Argon2id and existing package primitives for TOTP. Accept a TOTP time step once per credential across verification contexts. Recovery codes are generated with secure randomness, hashed separately and redeemed under a transaction. Browser sessions carry auth time, method, sudo time, and an auth revision. CSRF protects cookie mutations; session cookies are Secure in production, HttpOnly and SameSite=Lax. Use verified trusted proxy configuration, allowlisted hosts and HTTPS.

Issue six-digit email OTPs with a five-minute lifetime, five attempts and a 60-second resend delay. Store a keyed verifier using a dedicated bootstrap secret plus challenge purpose and ID. Bind verification to the pending session and intended email or user. Resend invalidates prior challenges within the flow. Use account, IP and challenge rate limits with a bounded 15-minute sign-in lockout after repeated failures and events recorded in sign-in history. Ordinary password reset, OTP and resend issuance return generic acknowledgements. Turnstile, when enabled, validates hostname/action on server for login, registration, OTP issuance and reset issuance. [Laravel authentication](https://laravel.com/docs/12.x/authentication) · [Turnstile server validation](https://developers.cloudflare.com/turnstile/get-started/server-side-validation/)

WebAuthn uses session-bound, purpose-bound, single-use challenges with a five-minute TTL, exact allowed origins, configured RP ID, user verification required, discoverable credentials and public-key-only credential storage. Handle backup eligibility and signature counter changes through library guidance. Use a random stable user handle. Sudo means a fresh password or verified passkey plus enrolled TOTP, valid for 10 minutes and lost on context changes. Recovery codes can recover a sign-in. Credential changes after recovery require a current primary factor and a valid TOTP or enrollment through the separately audited account recovery process. Prevent removing the last usable primary credential. [W3C WebAuthn](https://www.w3.org/TR/webauthn/)

Socialite adapters use state, PKCE where supported, fixed callbacks and immutable provider subject IDs. New account creation requires verified provider email, open registrations and legal acceptance. Mark email verified only on provider evidence. Existing accounts link via an explicit sudo flow. Never link by email alone. Store provider identity metadata with no persistent OAuth access/refresh tokens. A forced password reset revokes sessions/tokens and blocks all entry methods until a verified password reset finishes.

## Access and lifecycle

Only users with active status, current auth revision and current legal acceptance may use protected features. Each mutation applies policy plus token ability where available. Admin actions require a confirmed session; sensitive mutations require an audit reason, and sudo when made through the API. The admin panel does not ask for sudo; it relies on the MFA sign-in. Serialize admin-role/status changes with a DB lock and enforce at least one verified, active, MFA-enrolled admin once bootstrapped. Provision initial admin out of band through a restricted one-time operator command and enrollment flow.

Impersonation preserves the admin as the real principal and binds a 15-minute read-only effective user to a regenerated session. Allow only explicitly listed dashboard views and the exit action. Block API usage, credentials, exports, session/security views, outbound effects, and protected file access. Revalidate both principals on each request and deny nested/admin-target impersonation. Audit start/end and relevant denied actions.

Export from a versioned ownership allowlist with recent sudo, encrypted storage and a 24-hour artifact. Deletion schedules purge after 30 days, revokes access and cancels side effects immediately. During grace, restoration requires operator identity verification and audit. Purge removes user-owned files, secrets, personal rows and downloads and nulls/pseudonymizes retained admin audit and aggregate referral data. Use idempotent jobs with claim/retry tracking and exercise restore/retention behavior.

## Alternatives and consequences

An external identity provider would reduce factor implementation work but make the starter depend on an external service. A shared admin/user session reduces duplicate sign-in flows and makes policies, role invalidation and impersonation boundaries critical.
