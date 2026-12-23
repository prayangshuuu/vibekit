import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import PublicShellLayout from '@/layouts/public-shell-layout';
import { Head, router } from '@inertiajs/react';
import { ChevronDown } from 'lucide-react';
import { FormEvent, useState } from 'react';

interface FaqCategory {
    id: string;
    slug: string;
    name: string;
}

interface FaqEntry {
    id: string;
    category_name: string | null;
    question: string;
    answer_html: string;
}

interface FaqIndexProps {
    query: string;
    activeCategory: string;
    categories: FaqCategory[];
    items: FaqEntry[];
}

export default function FaqIndex({ query, activeCategory, categories, items }: FaqIndexProps) {
    const [search, setSearch] = useState(query);
    const [openIds, setOpenIds] = useState<Record<string, boolean>>({});

    function toggleItem(id: string) {
        setOpenIds((prev) => ({ ...prev, [id]: !prev[id] }));
    }

    function submitSearch(e: FormEvent) {
        e.preventDefault();
        router.get('/faq', { q: search || undefined, category: activeCategory || undefined }, { preserveState: true });
    }

    function selectCategory(slug: string) {
        router.get('/faq', { q: search || undefined, category: slug || undefined }, { preserveState: true });
    }

    return (
        <PublicShellLayout>
            <Head title="Frequently Asked Questions" />
            <div className="mx-auto max-w-4xl">
                <h1 className="text-3xl font-semibold tracking-tight">Frequently Asked Questions</h1>
                <p className="text-muted-foreground mt-2 text-sm">Search answers across published help topics.</p>

                <form onSubmit={submitSearch} className="mt-6 flex gap-2">
                    <Input
                        type="search"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        placeholder="Search FAQ..."
                        aria-label="Search FAQ"
                    />
                    <Button type="submit">Search</Button>
                </form>

                {categories.length > 0 && (
                    <div className="mt-4 flex flex-wrap gap-2">
                        <Button
                            type="button"
                            size="sm"
                            variant={activeCategory === '' ? 'default' : 'outline'}
                            aria-pressed={activeCategory === ''}
                            onClick={() => selectCategory('')}
                        >
                            All
                        </Button>
                        {categories.map((cat) => (
                            <Button
                                key={cat.id}
                                type="button"
                                size="sm"
                                variant={activeCategory === cat.slug ? 'default' : 'outline'}
                                aria-pressed={activeCategory === cat.slug}
                                onClick={() => selectCategory(cat.slug)}
                            >
                                {cat.name}
                            </Button>
                        ))}
                    </div>
                )}

                <div className="mt-8 divide-y rounded-lg border">
                    {items.length === 0 ? (
                        <p className="text-muted-foreground p-6 text-center text-sm">No matching FAQ entries found.</p>
                    ) : (
                        items.map((item) => {
                            const isOpen = Boolean(openIds[item.id]);
                            const panelId = `faq-panel-${item.id}`;
                            const buttonId = `faq-btn-${item.id}`;

                            return (
                                <div key={item.id} className="p-4">
                                    <button
                                        id={buttonId}
                                        type="button"
                                        aria-expanded={isOpen}
                                        aria-controls={panelId}
                                        onClick={() => toggleItem(item.id)}
                                        className="focus-visible:ring-ring flex w-full items-center justify-between text-left font-medium focus:outline-none focus-visible:ring-2"
                                    >
                                        <span>{item.question}</span>
                                        <ChevronDown aria-hidden className={`h-4 w-4 shrink-0 transition-transform ${isOpen ? 'rotate-180' : ''}`} />
                                    </button>
                                    {isOpen && (
                                        <div
                                            id={panelId}
                                            role="region"
                                            aria-labelledby={buttonId}
                                            className="rich-text mt-3 text-sm"
                                            dangerouslySetInnerHTML={{ __html: item.answer_html }}
                                        />
                                    )}
                                </div>
                            );
                        })
                    )}
                </div>
            </div>
        </PublicShellLayout>
    );
}
