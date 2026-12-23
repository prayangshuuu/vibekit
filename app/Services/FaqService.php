<?php

namespace App\Services;

use App\Models\FaqCategory;
use App\Models\FaqItem;
use App\Models\User;
use App\Support\Api\ApiException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class FaqService
{
    public function __construct(private readonly AuditService $audit) {}

    public function sanitizeMarkdown(string $markdown): string
    {
        return trim((string) Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]));
    }

    public function upsertCategory(string $slug, string $name, int $sortOrder = 0, bool $isPublished = false, ?User $actor = null): FaqCategory
    {
        $category = FaqCategory::query()->updateOrCreate(
            ['slug' => Str::slug($slug)],
            [
                'name' => trim($name),
                'sort_order' => $sortOrder,
                'is_published' => $isPublished,
            ],
        );

        $this->audit->record(
            action: 'faq.category.saved',
            outcome: 'success',
            actor: $actor,
            subjectType: 'faq_category',
            subjectId: (string) $category->id,
        );

        return $category;
    }

    /** The slug is part of public links, so it is set once and survives a rename. */
    public function createCategory(string $name, int $sortOrder, bool $isPublished, User $actor): FaqCategory
    {
        $base = Str::limit(Str::slug($name), 90, '') ?: 'category';
        $slug = $base;

        for ($n = 2; FaqCategory::query()->where('slug', $slug)->exists(); $n++) {
            $slug = $base.'-'.$n;
        }

        return $this->upsertCategory($slug, $name, $sortOrder, $isPublished, $actor);
    }

    /** Deleting a category would also delete its questions, so it has to be empty first. */
    public function deleteCategory(FaqCategory $category, User $actor): void
    {
        DB::transaction(function () use ($category, $actor): void {
            FaqCategory::query()->whereKey($category->id)->lockForUpdate()->firstOrFail();

            if ($category->items()->exists()) {
                throw new ApiException(409, 'faq_category_not_empty', 'Move or delete the questions in this category first.');
            }

            $category->delete();
            $this->audit->record(
                action: 'faq.category.deleted',
                outcome: 'success',
                actor: $actor,
                subjectType: 'faq_category',
                subjectId: (string) $category->id,
                metadata: ['name' => $category->name],
            );
        });
    }

    public function deleteItem(FaqItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $item->delete();
            $this->audit->record(
                action: 'faq.item.deleted',
                outcome: 'success',
                actor: $actor,
                subjectType: 'faq_item',
                subjectId: (string) $item->id,
                metadata: ['question' => $item->question],
            );
        });
    }

    public function createItem(
        FaqCategory $category,
        string $question,
        string $answerMarkdown,
        int $sortOrder = 0,
        bool $isPublished = false,
        ?User $actor = null,
    ): FaqItem {
        $item = FaqItem::query()->create([
            'category_id' => $category->id,
            'question' => trim($question),
            'answer_markdown' => $answerMarkdown,
            'answer_html' => $this->sanitizeMarkdown($answerMarkdown),
            'sort_order' => $sortOrder,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
        ]);

        $this->audit->record(
            action: 'faq.item.created',
            outcome: 'success',
            actor: $actor,
            subjectType: 'faq_item',
            subjectId: (string) $item->id,
        );

        return $item;
    }

    public function updateItem(
        FaqItem $item,
        string $question,
        string $answerMarkdown,
        int $sortOrder,
        bool $isPublished,
        ?User $actor = null,
        ?FaqCategory $category = null,
    ): FaqItem {
        $item->forceFill([
            'category_id' => $category instanceof FaqCategory ? $category->id : $item->category_id,
            'question' => trim($question),
            'answer_markdown' => $answerMarkdown,
            'answer_html' => $this->sanitizeMarkdown($answerMarkdown),
            'sort_order' => $sortOrder,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? ($item->published_at ?? now()) : null,
        ])->save();

        $this->audit->record(
            action: 'faq.item.updated',
            outcome: 'success',
            actor: $actor,
            subjectType: 'faq_item',
            subjectId: (string) $item->id,
        );

        return $item->refresh();
    }

    /**
     * @return Collection<int, FaqCategory>
     */
    public function publicCategories(): Collection
    {
        return FaqCategory::query()
            ->where('is_published', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return LengthAwarePaginator<int, FaqItem>
     */
    public function searchPublished(?string $query = null, ?string $categorySlug = null, int $perPage = 20): LengthAwarePaginator
    {
        $builder = FaqItem::query()
            ->with('category')
            ->where('is_published', true)
            ->whereHas('category', static function ($q) use ($categorySlug): void {
                $q->where('is_published', true);
                if ($categorySlug !== null && trim($categorySlug) !== '') {
                    $q->where('slug', trim($categorySlug));
                }
            });

        $cleanQuery = $query !== null ? trim($query) : '';
        if ($cleanQuery !== '') {
            if (DB::getDriverName() === 'pgsql') {
                $builder->where(function ($q) use ($cleanQuery): void {
                    $q->whereRaw("search_vector @@ websearch_to_tsquery('english', ?)", [$cleanQuery])
                        ->orWhere('question', 'ilike', '%'.$cleanQuery.'%')
                        ->orWhere('answer_markdown', 'ilike', '%'.$cleanQuery.'%');
                })->orderByRaw("ts_rank(search_vector, websearch_to_tsquery('english', ?)) DESC", [$cleanQuery]);
            } else {
                $builder->where(function ($q) use ($cleanQuery): void {
                    $q->where('question', 'like', '%'.$cleanQuery.'%')
                        ->orWhere('answer_markdown', 'like', '%'.$cleanQuery.'%');
                });
            }
        }

        return $builder
            ->orderBy('sort_order')
            ->orderBy('id')
            ->paginate(min(max($perPage, 1), 100));
    }
}
