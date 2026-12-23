<?php

namespace App\Support\Api;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class CursorPaginator
{
    /**
     * Paginate an Eloquent query using signed relative cursors.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  array<string, mixed>  $filters
     * @param  callable(TModel): array<string, mixed>  $mapper
     * @return array{
     *     data: array<int, array<string, mixed>>,
     *     links: array{next: ?string, prev: ?string},
     *     meta: array{per_page: int}
     * }
     */
    public static function paginate(
        Request $request,
        Builder $query,
        callable $mapper,
        array $filters = [],
        string $sortColumn = 'created_at',
        string $direction = 'desc',
    ): array {
        $defaultPerPage = (int) config('vibekit.api.default_per_page', 50);
        $maxPerPage = (int) config('vibekit.api.max_per_page', 100);

        $rawPerPage = $request->query('per_page');
        if ($rawPerPage !== null) {
            if (! is_numeric($rawPerPage) || (int) $rawPerPage < 1 || (int) $rawPerPage > $maxPerPage) {
                throw new ApiException(422, 'validation_failed', 'Check the highlighted fields.', [
                    'per_page' => ["The per_page field must be between 1 and {$maxPerPage}."],
                ]);
            }
            $perPage = (int) $rawPerPage;
        } else {
            $perPage = $defaultPerPage;
        }

        $direction = strtolower($direction) === 'asc' ? 'asc' : 'desc';
        $sortKey = "{$sortColumn}:{$direction}";
        $contextKey = CursorToken::buildContextKey($request, $filters, $perPage, $sortKey);

        $cursorParam = $request->query('cursor');
        $cursorValues = null;
        if ($cursorParam !== null) {
            if (! is_string($cursorParam) || $cursorParam === '') {
                throw ApiException::invalidCursor();
            }
            $cursorValues = CursorToken::decode($cursorParam, $contextKey);
        }

        $workingQuery = clone $query;

        if ($cursorValues !== null) {
            if (! isset($cursorValues['id']) || ! array_key_exists('s', $cursorValues)) {
                throw ApiException::invalidCursor();
            }

            $cursorSortVal = $cursorValues['s'];
            if (is_string($cursorSortVal) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}/', $cursorSortVal) === 1) {
                $cursorSortVal = Carbon::parse($cursorSortVal)->format($workingQuery->getGrammar()->getDateFormat());
            }
            $cursorId = (int) $cursorValues['id'];
            $operator = $direction === 'desc' ? '<' : '>';

            $workingQuery->where(function (Builder $sub) use ($sortColumn, $operator, $cursorSortVal, $cursorId): void {
                $sub->where($sortColumn, $operator, $cursorSortVal)
                    ->orWhere(function (Builder $tie) use ($sortColumn, $operator, $cursorSortVal, $cursorId): void {
                        $tie->where($sortColumn, '=', $cursorSortVal)
                            ->where('id', $operator, $cursorId);
                    });
            });
        }

        $items = $workingQuery
            ->orderBy($sortColumn, $direction)
            ->orderBy('id', $direction)
            ->limit($perPage + 1)
            ->get();

        $hasMore = $items->count() > $perPage;
        if ($hasMore) {
            $items = $items->slice(0, $perPage)->values();
        }

        $nextLink = null;
        if ($hasMore && $items->isNotEmpty()) {
            /** @var TModel $last */
            $last = $items->last();
            $sortValue = $last->getAttribute($sortColumn);
            $nextCursor = CursorToken::encode([
                's' => is_object($sortValue) && method_exists($sortValue, 'toIso8601String')
                    ? $sortValue->toIso8601String()
                    : (string) $sortValue,
                'id' => (int) $last->getKey(),
            ], $contextKey);

            $nextLink = self::relativeUrl($request, array_merge($filters, [
                'per_page' => $perPage,
                'cursor' => $nextCursor,
            ]));
        }

        return [
            'data' => $items->map($mapper)->values()->all(),
            'links' => [
                'next' => $nextLink,
                'prev' => null,
            ],
            'meta' => [
                'per_page' => $perPage,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $queryParams
     */
    private static function relativeUrl(Request $request, array $queryParams): string
    {
        $path = '/'.ltrim($request->path(), '/');
        $query = http_build_query($queryParams);

        return $query === '' ? $path : "{$path}?{$query}";
    }
}
