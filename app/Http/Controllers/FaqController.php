<?php

namespace App\Http\Controllers;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Services\FaqService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FaqController extends Controller
{
    public function index(Request $request, FaqService $faq): Response
    {
        $q = $request->query('q');
        $category = $request->query('category');

        $paginator = $faq->searchPublished(
            query: is_string($q) ? $q : null,
            categorySlug: is_string($category) ? $category : null,
            perPage: 20,
        );

        /** @var list<FaqItem> $items */
        $items = $paginator->items();

        return Inertia::render('faq/index', [
            'query' => is_string($q) ? $q : '',
            'activeCategory' => is_string($category) ? $category : '',
            'categories' => $faq->publicCategories()->map(fn (FaqCategory $c): array => [
                'id' => (string) $c->id,
                'slug' => $c->slug,
                'name' => $c->name,
            ])->all(),
            'items' => array_map(static fn (FaqItem $item): array => [
                'id' => (string) $item->id,
                'category_name' => $item->category?->name,
                'question' => $item->question,
                'answer_html' => $item->answer_html,
            ], $items),
        ]);
    }
}
