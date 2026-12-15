<style>
    .relay-state, .relay-state * { box-sizing: border-box; }
    .relay-state {
        min-height: 100vh;
        min-height: 100svh;
        display: grid;
        place-items: center;
        padding: 24px 16px;
        background: radial-gradient(ellipse at 18% 10%, #e4efe7, transparent 62%), #f5f7f3;
        color: #182f29;
        font-family: Inter, 'Segoe UI', ui-sans-serif, system-ui, sans-serif;
    }
    .relay-state-card {
        width: min(100%, 29rem);
        padding: clamp(20px, 6vw, 36px);
        border: 1px solid #dbe5de;
        border-radius: 16px;
        background: #fff;
        box-shadow: 0 16px 40px #103a2e0d;
        overflow-wrap: anywhere;
    }
    .relay-state .relay-state-brand { margin: 0 0 20px; color: #176444; font-size: .9rem; font-weight: 750; }
    .relay-state h1 { margin: 0; font-size: clamp(1.5rem, 4vw, 2.1rem); line-height: 1.15; letter-spacing: -.035em; }
    .relay-state .relay-state-copy { margin: 10px 0 0; color: #536961; line-height: 1.55; }
    .relay-state .relay-state-action {
        display: inline-flex;
        align-items: center;
        min-height: 44px;
        padding: 9px 14px;
        margin-top: 20px;
        border: 1px solid transparent;
        border-radius: 8px;
        background: #156744;
        color: #fff;
        font: inherit;
        font-weight: 650;
        text-decoration: none;
        cursor: pointer;
    }
    .relay-state-action:hover { background: #0e5538; }
    .relay-state-action:focus-visible { outline: 3px solid #1b9970; outline-offset: 3px; }
    .relay-state-progress { height: 4px; margin-top: 20px; overflow: hidden; border-radius: 1rem; background: #e7eee8; }
    .relay-state-progress::before {
        content: '';
        display: block;
        width: 42%;
        height: 100%;
        border-radius: inherit;
        background: #19734f;
        animation: relay-state-sweep 1.05s ease-in-out infinite alternate;
    }
    @keyframes relay-state-sweep { from { transform: translateX(0); } to { transform: translateX(138%); } }
    @media (prefers-reduced-motion: reduce) { .relay-state-progress::before { animation: none; } }
</style>
