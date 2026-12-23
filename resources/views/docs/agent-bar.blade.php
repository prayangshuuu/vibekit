<style>
    body { display: flex; flex-direction: column; }
    #docs { display: block; flex: 1; min-height: 0; overflow: auto; }
    .agent-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; padding: 10px 16px; background: #171717; color: #fafafa; font: 14px/1.4 system-ui, sans-serif; }
    .agent-bar p { flex: 1 1 260px; margin: 0; }
    @@media (max-width: 640px) { .agent-bar p { flex-basis: 100%; } }
    .agent-bar button, .agent-bar a, .agent-view button { box-sizing: border-box; min-height: 36px; padding: 7px 14px; border: 1px solid #737373; border-radius: 6px; background: transparent; color: inherit; font: inherit; text-decoration: none; cursor: pointer; }
    .agent-bar .agent-main { border-color: #fafafa; background: #fafafa; color: #171717; font-weight: 600; }
    .agent-bar :focus-visible, .agent-view :focus-visible { outline: 2px solid #60a5fa; outline-offset: 2px; }
    .agent-view { width: min(960px, calc(100vw - 32px)); height: min(85vh, 900px); padding: 0; border: 0; border-radius: 10px; color: #171717; font: 14px/1.5 system-ui, sans-serif; }
    .agent-view::backdrop { background: rgb(0 0 0 / 50%); }
    .agent-view header { position: sticky; top: 0; display: flex; align-items: center; justify-content: space-between; padding: 10px 16px; border-bottom: 1px solid #e5e5e5; background: #fff; }
    .agent-view h2 { margin: 0; font-size: 16px; }
    .agent-view pre { margin: 0; padding: 16px; white-space: pre-wrap; overflow-wrap: anywhere; font: 13px/1.55 ui-monospace, Menlo, Consolas, monospace; }
</style>
<div class="agent-bar">
    <p><strong>Using a coding agent?</strong> AGENT.md has the whole API and a ready-to-use client in one file.</p>
    <button type="button" class="agent-main" id="agent-copy" aria-live="polite">Copy AGENT.md</button>
    <button type="button" id="agent-open">View</button>
    <a href="{{ route('api.docs.agent') }}" download="AGENT.md">Download</a>
</div>
<dialog class="agent-view" id="agent-view" aria-labelledby="agent-title">
    <header>
        <h2 id="agent-title">AGENT.md</h2>
        <button type="button" id="agent-close">Close</button>
    </header>
    <pre id="agent-text" tabindex="0">Loading…</pre>
</dialog>
<script>
    (() => {
        const byId = (id) => document.getElementById(id);
        const url = {{ Illuminate\Support\Js::from(route('api.docs.agent', absolute: false)) }};
        const copy = byId('agent-copy');
        const view = byId('agent-view');
        let guide = null;

        // Loaded up front, because browsers only allow copying right after a click.
        const load = async () => {
            const response = await fetch(url);
            if (!response.ok) throw new Error(String(response.status));
            guide = await response.text();
            byId('agent-text').textContent = guide;
        };
        const ready = load().catch(() => { byId('agent-text').textContent = 'AGENT.md could not be loaded. Reload the page to try again.'; });

        copy.addEventListener('click', async () => {
            await ready;
            try {
                if (guide === null) throw new Error('not loaded');
                await navigator.clipboard.writeText(guide);
                copy.textContent = 'Copied';
            } catch {
                copy.textContent = 'Could not copy';
                view.showModal();
            }
            setTimeout(() => { copy.textContent = 'Copy AGENT.md'; }, 2000);
        });
        byId('agent-open').addEventListener('click', () => view.showModal());
        byId('agent-close').addEventListener('click', () => view.close());
    })();
</script>
