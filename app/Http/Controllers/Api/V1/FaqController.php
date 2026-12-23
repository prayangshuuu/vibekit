<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Services\FaqService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FaqController extends Controller
{
    public function categories(FaqService $faq): JsonResponse
    {
        $categories = $faq->publicCategories();

        return response()->json([
            'data' => $categories->map(fn (FaqCategory $c): array => [
                'id' => (string) $c->id,
                'slug' => $c->slug,
                'name' => $c->name,
                'sort_order' => $c->sort_order,
            ])->all(),
        ]);
    }

    public function index(Request $request, FaqService $faq): JsonResponse
    {
        $q = $request->query('q');
        $category = $request->query('category');
        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);

        $paginator = $faq->searchPublished(
            query: is_string($q) ? $q : null,
            categorySlug: is_string($category) ? $category : null,
            perPage: $perPage,
        );

        /** @var list<FaqItem> $items */
        $items = $paginator->items();

        return response()->json([
            'data' => array_map(static fn (FaqItem $item): array => [
                'id' => (string) $item->id,
                'category_slug' => $item->category?->slug,
                'category_name' => $item->category?->name,
                'question' => $item->question,
                'answer_html' => $item->answer_html,
                'sort_order' => $item->sort_order,
            ], $items),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
