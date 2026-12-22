import { Head } from '@inertiajs/react';

export default function Welcome() {
    return (
        <>
            <Head title="vibekit" />
            <div className="flex min-h-screen flex-col items-center justify-center bg-[#FDFDFC] p-6 text-[#1b1b18] lg:p-8 dark:bg-[#0a0a0a] dark:text-[#EDEDEC]">
                <main className="w-full max-w-2xl rounded-lg border border-[#e3e3e0] bg-white p-8 shadow-sm dark:border-[#3E3E3A] dark:bg-[#161615]">
                    <p className="text-xs font-medium tracking-wider text-[#706f6c] uppercase dark:text-[#A1A09A]">
                        Laravel 12 · PostgreSQL 17 · pgvector · Redis
                    </p>
                    <h1 className="mt-2 text-2xl font-semibold tracking-tight">vibekit</h1>
                    <p className="mt-3 text-sm leading-relaxed text-[#706f6c] dark:text-[#A1A09A]">
                        Development baseline is active. Identity flows, admin panel, and v1 API endpoints are staged across upcoming milestones and
                        remain disabled until verified.
                    </p>
                </main>
            </div>
        </>
    );
}
