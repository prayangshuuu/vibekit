import { Component, type ReactNode } from 'react';

/** Last resort for render errors, which would otherwise leave a blank page. */
export class ErrorBoundary extends Component<{ children: ReactNode }, { failed: boolean }> {
    state = { failed: false };

    static getDerivedStateFromError() {
        return { failed: true };
    }

    render() {
        if (!this.state.failed) {
            return this.props.children;
        }

        return (
            <main role="alert" className="mx-auto flex min-h-screen max-w-md flex-col items-start justify-center gap-4 p-6">
                <h1 className="text-2xl font-semibold tracking-tight">This page stopped working</h1>
                <p className="text-muted-foreground text-sm">Reload to try again. If it keeps happening, contact support.</p>
                <button
                    type="button"
                    className="bg-primary text-primary-foreground rounded-md px-4 py-2 text-sm font-medium"
                    onClick={() => window.location.reload()}
                >
                    Reload page
                </button>
            </main>
        );
    }
}
