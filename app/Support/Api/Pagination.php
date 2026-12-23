<?php

namespace App\Support\Api;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

final class Pagination
{
    public static function perPage(Request $request, ?int $default = null): int
    {
        $fallback = $default ?? (int) config('vibekit.api.list_per_page', 20);
        $max = max(1, (int) config('vibekit.api.max_per_page', 100));

        return min(max((int) $request->query('per_page', $fallback), 1), $max);
    }

    /**
     * @param  LengthAwarePaginator<int, covariant mixed>  $paginator
     * @return array{current_page: int, per_page: int, total: int}
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
        ];
    }
}
