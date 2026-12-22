# ADR 001 · Laravel monolith and separate dashboards

**Status** · Accepted for v1 planning.

## Context and decision

Use one Laravel 12 monolith with PHP 8.4, PostgreSQL 17 with pgvector, Inertia React/TypeScript/Tailwind/shadcn, and Filament 5/Livewire on `/admin`. Use the Laravel 12-compatible React starter baseline, verify Filament compatibility, then commit PHP/JS lockfiles and pin runtime images and CI runtimes. At implementation kickoff, verify security support across framework, UI runtimes and dependencies. Laravel 12 receives security fixes through February 24, 2027. A release beyond that date needs an approved framework upgrade before shipping. [Laravel 12 release policy](https://laravel.com/docs/12.x/releases) · [Starter kits](https://laravel.com/php/docs/12.x/starter-kits) · [Filament requirements](https://filamentphp.com/docs/5.x/introduction/installation)

Use shared Laravel services and model policies for commands invoked by Filament actions, Inertia controllers, versioned JSON controllers and workers. The panel and app share session authentication and the user model. Panel access additionally checks current role, status, verified email, legal acceptance and completed MFA. User routes require effective `user` role. Theme tokens and branding come from shared settings, with independent UI assets. Cookie origin, CSRF and auth flow stay same-origin. Start with database queues/sessions and a shared Redis cache for atomic limiters and locks. Separate worker and scheduler processes from web. Use an S3-compatible private disk in production and a private Laravel disk in local development.

## Alternatives and consequences

A React-only admin would increase CRUD and policy wiring. A separate admin service would add cross-service identity and deployment complexity. Filament reduces CRUD work at the cost of a second rendering stack and panel-specific authorization tests. Keep writes in shared actions so policy, audit and transaction behavior stays consistent. PostgreSQL/Redis-backed CI covers concurrency and storage semantics directly.
