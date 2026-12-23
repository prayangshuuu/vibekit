{{-- The user app and this panel store the theme under different keys. Keep one choice for both. --}}
<script>
    try {
        const appearance = localStorage.getItem('appearance');
        if (appearance) localStorage.setItem('filament:theme:mode', appearance);
        window.addEventListener('theme-changed', (event) => localStorage.setItem('appearance', event.detail));
    } catch {}
</script>
