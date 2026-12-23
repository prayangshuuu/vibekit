# {!! $app !!} REST API: guide for coding agents

You are writing code that calls the {!! $app !!} REST API. This file lists all {!! $count !!} endpoints that are switched on at {!! $siteUrl !!}. It is generated from the running app. Do not invent endpoints, fields or error codes that are not in it.

- Base URL: `{!! $baseUrl !!}`
- Latest version of this file: {!! route('api.docs.agent') !!}
- OpenAPI 3.1 description: {!! route('api.docs.json') !!}
- Documentation for people: {!! route('api.docs.ui') !!}

## Setup

A person has to create the token, because creating one asks them to confirm their identity:

1. Sign in at {!! $siteUrl !!} and open {!! url('/developer/tokens') !!}.
2. Create a token with only the abilities the code needs. It expires after 365 days at most.
3. Save it on the server as `API_TOKEN`. It is shown once.

```dotenv
API_BASE_URL={!! $baseUrl !!}
API_TOKEN=
```

Check it (needs `profile:read`):

```bash
curl -sS "$API_BASE_URL/me" -H "Accept: application/json" -H "Authorization: Bearer $API_TOKEN"
```

## Rules

1. Read the token from the environment. Never put it in source code, logs, a URL or browser code. Call the API from a server.
2. Send `Accept: application/json` on every request, and `Content-Type: application/json` with a JSON body.
3. Never send a session cookie and a token together. That answers 400 `ambiguous_authentication`.
4. Check the **Access** line first. **BROWSER ONLY** endpoints refuse every token with 403 `forbidden`, so do not build a server integration on them. Tell the user to do that step on the website.
5. IDs in responses are strings. Keep them as strings; a body field typed `number` accepts them too. Dates are ISO 8601 in UTC.
6. Branch on `error.code`, never on `error.message`.
7. Retry only 429, 502, 503 and 504, and wait for `Retry-After` when it is there. Do not retry a POST after a timeout without checking whether it worked.
8. Ask the user before calling an endpoint marked DESTRUCTIVE.

## Token abilities

| Ability | Allows |
| --- | --- |
| `profile:read` | Read your profile |
| `tickets:read` | Read your tickets and messages |
| `tickets:write` | Open, answer and close tickets. Does not include reading |
| `webhooks:read` | Read webhook endpoints and deliveries |
| `ai:read` | Read AI runs |
| `ai:run` | Start AI runs. Does not include reading |

The account also needs a verified email address and must have accepted the current legal documents.

## Ready-to-use client

### TypeScript (Node.js 18 or later, no packages)

```ts
export class ApiError extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    message: string,
    readonly details: Record<string, string[]>,
    readonly requestId?: string,
  ) {
    super(message);
  }
}

const RETRYABLE = new Set([429, 502, 503, 504]);

export async function api<T>(method: string, path: string, body?: unknown, headers: Record<string, string> = {}): Promise<T> {
  const { API_BASE_URL, API_TOKEN } = process.env;
  if (!API_BASE_URL || !API_TOKEN) throw new Error('Set API_BASE_URL and API_TOKEN');

  for (let attempt = 0; ; attempt++) {
    const response = await fetch(API_BASE_URL + path, {
      method,
      headers: {
        Accept: 'application/json',
        Authorization: `Bearer ${API_TOKEN}`,
        ...(body === undefined ? {} : { 'Content-Type': 'application/json' }),
        ...headers,
      },
      body: body === undefined ? undefined : JSON.stringify(body),
      signal: AbortSignal.timeout(30_000),
    });

    if (response.ok) return (response.status === 204 ? undefined : await response.json()) as T;

    if (RETRYABLE.has(response.status) && attempt < 3) {
      const seconds = Number(response.headers.get('Retry-After')) || 2 ** attempt;
      await new Promise((resolve) => setTimeout(resolve, seconds * 1000));
      continue;
    }

    const { error } = (await response.json().catch(() => ({}))) as { error?: { code: string; message: string; details: Record<string, string[]>; request_id: string } };
    throw new ApiError(response.status, error?.code ?? 'unknown', error?.message ?? response.statusText, error?.details ?? {}, error?.request_id);
  }
}

// const { data } = await api<{ data: { id: string; name: string } }>('GET', '/me');
```

### Python (`pip install requests`)

```python
import os
import time

import requests


class ApiError(Exception):
    def __init__(self, status, error):
        super().__init__(error.get("message", "Request failed"))
        self.status = status
        self.code = error.get("code", "unknown")
        self.details = error.get("details", {})
        self.request_id = error.get("request_id")


def api(method, path, json=None, params=None, headers=None):
    for attempt in range(4):
        response = requests.request(
            method,
            os.environ["API_BASE_URL"] + path,
            json=json,
            params=params,
            headers={"Accept": "application/json", "Authorization": f"Bearer {os.environ['API_TOKEN']}", **(headers or {})},
            timeout=30,
        )
        if response.ok:
            return None if response.status_code == 204 else response.json()
        if response.status_code in (429, 502, 503, 504) and attempt < 3:
            time.sleep(int(response.headers.get("Retry-After") or 2**attempt))
            continue
        try:
            error = response.json().get("error", {})
        except ValueError:
            error = {}
        raise ApiError(response.status_code, error)


# me = api("GET", "/me")["data"]
```

## Responses

One item: `{ "data": { ... } }`. A list: `{ "data": [ ... ] }`. A paged list also has `"meta": { "current_page": 1, "per_page": 20, "total": 57 }`. Ask for the next one with `?page=2` until `current_page * per_page >= total`.

Every error has this shape. Where the OpenAPI description shows `message` and `errors` at the top level, this is what is really sent:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "Check the highlighted fields.",
    "details": { "subject": ["The subject field is required."] },
    "request_id": "01KEX9MSAZC9K7YJEZ4TRQZYC4"
  }
}
```

| Status | Codes | What to do |
| --- | --- | --- |
| 400 | `ambiguous_authentication` | Remove the cookie or the token |
| 401 | `unauthenticated` | The token is missing, wrong, expired or revoked. Ask for a new one |
| 403 | `insufficient_scope` | The token lacks the ability on the Access line |
| 403 | `forbidden` | Not allowed, or a BROWSER ONLY endpoint |
| 403 | `verification_required`, `legal_acceptance_required`, `account_unavailable` | The person has to fix their account on the website |
| 403 | `sudo_required` | The person has to confirm their identity on the website |
| 403 | `feature_disabled` | That part of the app is switched off |
| 404 | `not_found` | It does not exist or belongs to someone else |
| 409 | `state_conflict`, `ticket_closed` and others | Read the item again, then decide |
| 413, 415 | `payload_too_large`, `unsupported_media_type` | Fix the file or the `Content-Type` |
| 422 | `validation_failed`, `invalid_json` and others | Fix the fields in `details`. Do not retry unchanged |
| 429 | `rate_limited`, `quota_exceeded` | Wait for `Retry-After` |
| 503 | `maintenance`, `service_unavailable` | Try again later |

The limit is 60 requests a minute per user. Include `request_id` when you report a problem.

## Endpoints

Paths are relative to `{!! $baseUrl !!}`. Bodies and responses are in TypeScript notation, and `?` marks an optional field. Named types are at the end.
@foreach ($endpoints as $group => $items)

### {!! $group !!}
@foreach ($items as $item)

#### {!! $item['method'] !!} {!! $item['path'] !!}

{!! $item['summary'] !!}

- Access: {!! $item['access'] !!}
@if ($item['query'])
- Query: `{!! $item['query'] !!}`
@endif
@if ($item['body'])
- Body{!! $item['multipart'] ? ' (multipart/form-data)' : '' !!}: `{!! $item['body'] !!}`
@endif
@foreach ($item['success'] as $line)
- Returns: `{!! $line !!}`
@endforeach
@endforeach
@endforeach

## Types

```ts
@foreach ($types as $name => $type)
type {!! $name !!} = {!! $type !!};

@endforeach
```

## Receiving webhooks

{!! $app !!} sends a `POST` with a JSON body to your endpoint, with these headers:

- `Webhook-Id`: the same for every attempt of one delivery. Use it to ignore repeats.
- `Webhook-Timestamp`: Unix time in seconds.
- `Webhook-Signature`: `v1=` and the hex HMAC-SHA256 of `{Webhook-Id}.{Webhook-Timestamp}.{raw body}`, with your signing secret as the key.

Check the signature against the raw body, before parsing it. Answer with a 2xx status within 10 seconds and do slow work afterwards. Redirects are not followed.

```ts
import { createHmac, timingSafeEqual } from 'node:crypto';

export function isValidWebhook(rawBody: string, headers: Record<string, string | undefined>, secret: string): boolean {
  const id = headers['webhook-id'] ?? '';
  const timestamp = headers['webhook-timestamp'] ?? '';
  if (Math.abs(Date.now() / 1000 - Number(timestamp)) > 300) return false;

  const expected = Buffer.from('v1=' + createHmac('sha256', secret).update(`${id}.${timestamp}.${rawBody}`).digest('hex'));
  const received = Buffer.from(headers['webhook-signature'] ?? '');
  return expected.length === received.length && timingSafeEqual(expected, received);
}
```

## Before you finish

- The token is only in the environment, and `.env` is ignored by git.
- Every endpoint you call is listed above, and its Access line allows your token.
- Errors are handled by `error.code`, and 429 waits for `Retry-After`.
- Lists are read to the last page.
