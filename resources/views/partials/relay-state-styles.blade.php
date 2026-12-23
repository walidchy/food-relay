<style>
    .relay-state, .relay-state * { box-sizing: border-box; }
    .relay-state {
        position: relative;
        min-height: 100vh;
        min-height: 100svh;
        display: grid;
        place-items: center;
        padding: 24px 16px 96px;
        background: linear-gradient(#ffcb38, #ffe08a 55%, #ffedb8);
        color: #2c1338;
        font-family: 'Instrument Sans Variable', 'Segoe UI', ui-sans-serif, system-ui, sans-serif;
        overflow: hidden;
    }
    .relay-state::before { content: ''; position: absolute; inset: auto 0 0; height: 72px; background: linear-gradient(#7d4c93 0 5px, #2c1338 5px); }
    .relay-state::after { content: ''; position: absolute; inset: auto 0 31px; height: 4px; background: repeating-linear-gradient(90deg, #ffcf3a 0 34px, transparent 34px 68px); }
    .relay-state-card { width: min(100%, 31rem); padding: clamp(22px, 6vw, 40px); border-radius: 28px; background: #fff; box-shadow: 0 22px 50px #7a4b0033; overflow-wrap: anywhere; }
    .relay-state .relay-state-brand { display: flex; align-items: center; gap: 10px; margin: 0 0 24px; color: #2c1338; font-family: 'Bricolage Grotesque Variable', 'Segoe UI', system-ui, sans-serif; font-size: 1.25rem; font-weight: 800; letter-spacing: -.03em; }
    .relay-state h1 { margin: 0; color: #2c1338; font-family: 'Bricolage Grotesque Variable', 'Segoe UI', system-ui, sans-serif; font-size: clamp(1.9rem, 6vw, 2.9rem); font-weight: 800; line-height: 1; letter-spacing: -.035em; }
    .relay-state .relay-state-copy { margin: 14px 0 0; color: #6b5876; font-size: 1.05rem; line-height: 1.5; }
    .relay-state .relay-state-action { display: inline-flex; align-items: center; min-height: 48px; padding: 9px 20px; margin-top: 22px; border: 0; border-radius: 13px; background: #cf3a1e; color: #fff; font: inherit; font-weight: 650; text-decoration: none; cursor: pointer; }
    .relay-state-action:hover { background: #ab2c14; }
    .relay-state-action:focus-visible { outline: 3px solid #1c639a; outline-offset: 3px; }
    .relay-state-crate { display: block; width: min(100%, 250px); margin: -6px 0 20px; }
    .relay-state-progress { position: relative; height: 52px; margin-top: 22px; overflow: hidden; background: linear-gradient(#2c1338, #2c1338) 0 100% / 100% 7px no-repeat; border-radius: 0 0 5px 5px; }
    .relay-state-progress::before { content: ''; position: absolute; inset: auto auto 3px 0; width: 74px; height: 46px; background: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='14 28 202 126'%3E%3Cpath d='M22 44a10 10 0 0 1 10-10h106v98H22Z' fill='%23fff' stroke='%23e7dced' stroke-width='3'/%3E%3Cpath d='M138 54h38a14 14 0 0 1 12 7l18 31a12 12 0 0 1 2 6v34h-70Z' fill='%23e5482d'/%3E%3Cpath d='M150 65h24a7 7 0 0 1 6 3.5l12 21.500h-42Z' fill='%23d9f0f7'/%3E%3Cpath d='M22 96h116v12h70v24H22Z' fill='%23c93a21'/%3E%3Cpath d='M83 50c-14-13-31 3-3.500 23 27.500-20 17.500-36 3.500-23Z' fill='%232c8a52'/%3E%3Cg fill='%232c1338'%3E%3Ccircle cx='62' cy='134' r='18'/%3E%3Ccircle cx='170' cy='134' r='18'/%3E%3C/g%3E%3Cg fill='%23f1e6f6'%3E%3Ccircle cx='62' cy='134' r='7'/%3E%3Ccircle cx='170' cy='134' r='7'/%3E%3C/g%3E%3C/svg%3E") 0 100% / contain no-repeat; animation: relay-state-drive 2.1s cubic-bezier(.5, .1, .5, .9) infinite; }
    @keyframes relay-state-drive { from { left: -80px; } to { left: 100%; } }
    @media (prefers-reduced-motion: reduce) { .relay-state-progress::before { left: 40%; animation: none; } }
</style>
