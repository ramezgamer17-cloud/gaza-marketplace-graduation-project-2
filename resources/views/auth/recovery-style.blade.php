<style>
.recovery-card{--rc-bg:#fff;--rc-fg:#18332e;--rc-muted:#526b65;--rc-line:#cddbd6;--rc-accent:#087c63;max-width:460px;margin:clamp(24px,6vh,72px) auto;padding:clamp(22px,5vw,36px);border:1px solid var(--rc-line);border-radius:26px;background:var(--rc-bg);color:var(--rc-fg);box-shadow:0 12px 40px #123b2910}
.dark .recovery-card{--rc-bg:#18312d;--rc-fg:#f0f7f4;--rc-muted:#bdd2cb;--rc-line:#39534d;--rc-accent:#087c63}
.recovery-icon{width:54px;height:54px;display:grid;place-items:center;background:#0b8c7320;color:var(--rc-accent);border-radius:18px;margin-bottom:18px}
.recovery-card h1{font-size:1.65rem;font-weight:800;line-height:1.4;margin:0 0 8px}
.recovery-card .rc-description{color:var(--rc-muted);line-height:1.8;margin:0 0 22px}
.rc-steps{display:flex;gap:8px;margin-bottom:22px}
.rc-steps span{height:4px;flex:1;border-radius:8px;background:var(--rc-line)}
.rc-steps .active{background:var(--rc-accent)}
.rc-field{display:block;font-weight:700;margin:14px 0}
.rc-field input{display:block;width:100%;margin-top:8px;padding:13px;border:1px solid var(--rc-line);border-radius:13px;background:var(--rc-bg);color:var(--rc-fg);font:inherit;box-sizing:border-box}
.rc-field input:focus{outline:3px solid #0b8c7338;border-color:var(--rc-accent)}
.rc-field .rc-code{font-size:1.65rem;letter-spacing:.45em;text-align:center;font-variant-numeric:tabular-nums}
.rc-submit{width:100%;border:0;border-radius:14px;background:var(--rc-accent);color:white;padding:14px;font:inherit;font-weight:800;cursor:pointer;transition:filter .18s}
.rc-submit:hover{filter:brightness(1.1)}
.rc-links{display:flex;justify-content:center;align-items:center;gap:16px;flex-wrap:wrap;margin-top:18px}
.rc-links a,.rc-links button{color:var(--rc-accent);text-decoration:underline;font:inherit;font-weight:700;background:none;border:0;cursor:pointer}
.dark .rc-links a,.dark .rc-links button,.dark .recovery-icon{color:#6edbbd}
.rc-message{padding:12px;border-radius:12px;margin-bottom:14px;background:#0b8c7318;color:var(--rc-fg)}
.rc-error{background:#dc262619;color:var(--rc-fg)}
@media(prefers-reduced-motion:reduce){.rc-submit{transition:none}}
</style>
