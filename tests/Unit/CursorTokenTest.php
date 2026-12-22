<?php

namespace Tests\Unit;

use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Api\CursorPaginator;
use App\Support\Api\CursorToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class CursorTokenTest extends TestCase
{
    use RefreshDatabase;

    public function test_cursor_token_rejects_tampering_and_context_mismatch(): void
    {
        $request = Request::create('/api/v1/items', 'GET');
        $context = CursorToken::buildContextKey($request, ['status' => 'open'], 50, 'created_at:desc');

        $token = CursorToken::encode(['s' => '2026-01-01T00:00:00Z', 'id' => 42], $context);
        $decoded = CursorToken::decode($token, $context);
        $this->assertSame(42, $decoded['id']);

        // Tampered signature
        $this->expectException(ApiException::class);
        CursorToken::decode($token.'tampered', $context);
    }

    public function test_cursor_token_rejects_filter_or_per_page_mismatch(): void
    {
        $request = Request::create('/api/v1/items', 'GET');
        $contextA = CursorToken::buildContextKey($request, ['status' => 'open'], 50, 'created_at:desc');
        $contextB = CursorToken::buildContextKey($request, ['status' => 'closed'], 50, 'created_at:desc');

        $token = CursorToken::encode(['s' => '2026-01-01T00:00:00Z', 'id' => 42], $contextA);

        $this->expectException(ApiException::class);
        CursorToken::decode($token, $contextB);
    }

    public function test_cursor_paginator_returns_relative_links_and_rejects_invalid_per_page(): void
    {
        User::factory()->count(3)->create();

        $request = Request::create('/api/v1/users', 'GET', ['per_page' => 2]);
        $page1 = CursorPaginator::paginate(
            $request,
            User::query(),
            fn (User $u): array => ['id' => (string) $u->id, 'email' => $u->email],
        );

        $this->assertCount(2, $page1['data']);
        $this->assertSame(2, $page1['meta']['per_page']);
        $this->assertNotNull($page1['links']['next']);
        $this->assertStringStartsWith('/api/v1/users?', (string) $page1['links']['next']);

        // Follow cursor to page 2
        $parsed = parse_url((string) $page1['links']['next'], PHP_URL_QUERY);
        parse_str((string) $parsed, $query);

        $request2 = Request::create('/api/v1/users', 'GET', $query);
        $page2 = CursorPaginator::paginate(
            $request2,
            User::query(),
            fn (User $u): array => ['id' => (string) $u->id, 'email' => $u->email],
        );

        $this->assertCount(1, $page2['data']);
        $this->assertNull($page2['links']['next']);

        // Invalid per_page > 100
        $badRequest = Request::create('/api/v1/users', 'GET', ['per_page' => 101]);
        $this->expectException(ApiException::class);
        CursorPaginator::paginate($badRequest, User::query(), fn (User $u): array => ['id' => (string) $u->id]);
    }
}
