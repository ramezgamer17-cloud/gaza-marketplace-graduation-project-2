const root = document.documentElement;
const switches = document.querySelectorAll('[data-theme-switch]');
function renderTheme() {
    const dark = root.classList.contains('dark');
    switches.forEach(button => {
        button.setAttribute('aria-pressed', String(dark));
        button.textContent = button.classList.contains('theme-switch')
            ? (dark ? '☀' : '☾') : (dark ? '☀ الوضع النهاري' : '☾ الوضع الليلي');
    });
}
renderTheme();
switches.forEach(button => button.addEventListener('click', () => {
    const dark = root.classList.toggle('dark');
    renderTheme();
    try { localStorage.setItem('souq-theme', dark ? 'dark' : 'light'); } catch {}
}));

const badges = document.querySelectorAll('.shop-hours, button.add-button[data-open]');
if (badges.length) {
    const clock = new Intl.DateTimeFormat('en-GB', {timeZone: 'Asia/Gaza', hour: '2-digit', minute: '2-digit', hourCycle: 'h23'});
    const start = Number(document.querySelector('[data-server-time]').dataset.serverTime) * 1000;
    const offset = start - Date.now();
    function refreshHours() {
        const now = clock.format(new Date(Date.now() + offset));
        for (const badge of badges) {
            const { open, close } = badge.dataset;
            const active = open < close ? now >= open && now < close : open !== close && (now >= open || now < close);
            if (badge.matches('button')) {
                const add = badge;
                add.disabled = !active;
                add.title = active ? '' : 'المحل مغلق ولا يستقبل طلبات حاليًا';
            } else {
                badge.dataset.closed = active ? '0' : '1';
                badge.querySelector('strong').textContent = active ? 'مفتوح' : 'مغلق';
            }
        }
    }
    refreshHours();
    setInterval(refreshHours, 15000);
    document.addEventListener('visibilitychange', refreshHours);
}
