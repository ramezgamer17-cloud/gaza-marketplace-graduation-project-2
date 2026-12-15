/**
 * محرك المؤثرات الصوتية العصري لسوق غزة (Web Audio API)
 * يعمل بسلاسة في جميع المتصفحات مع فك قفل الصوت تلقائياً عند أول تفاعل.
 */

let audioCtx = null;

function getAudioContext() {
    if (!audioCtx && (window.AudioContext || window.webkitAudioContext)) {
        const AudioContextClass = window.AudioContext || window.webkitAudioContext;
        audioCtx = new AudioContextClass();
    }
    if (audioCtx && audioCtx.state === 'suspended') {
        audioCtx.resume().catch(() => {});
    }
    return audioCtx;
}

// فك قفل الصوت فور أي لمسة أو نقرة أولى في المتصفح
function unlockAudioContext() {
    const ctx = getAudioContext();
    if (ctx && ctx.state === 'suspended') {
        ctx.resume().catch(() => {});
    }
}
['click', 'pointerdown', 'touchstart', 'keydown'].forEach((evt) => {
    window.addEventListener(evt, unlockAudioContext, { passive: true, once: false });
});

export function isSoundEnabled() {
    const val = localStorage.getItem('souq_gaza_sound_enabled');
    return val === null ? true : val === 'true';
}

export function setSoundEnabled(enabled) {
    localStorage.setItem('souq_gaza_sound_enabled', enabled ? 'true' : 'false');
    updateSoundToggleUI(enabled);
}

export function toggleSound() {
    const next = !isSoundEnabled();
    setSoundEnabled(next);
    if (next) {
        playMenuOpenSound();
    }
    return next;
}

/** نغمة فتح القائمة الجانبية (صوت سحب ناعم وأنيق) */
export function playMenuOpenSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        const filter = ctx.createBiquadFilter();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(320, now);
        osc.frequency.exponentialRampToValueAtTime(780, now + 0.14);

        filter.type = 'lowpass';
        filter.frequency.setValueAtTime(1400, now);

        gain.gain.setValueAtTime(0.001, now);
        gain.gain.linearRampToValueAtTime(0.12, now + 0.03);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.16);

        osc.connect(filter);
        filter.connect(gain);
        gain.connect(ctx.destination);

        osc.start(now);
        osc.stop(now + 0.17);
    } catch {}
}

/** نغمة إغلاق القائمة الجانبية */
export function playMenuCloseSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(680, now);
        osc.frequency.exponentialRampToValueAtTime(300, now + 0.12);

        gain.gain.setValueAtTime(0.001, now);
        gain.gain.linearRampToValueAtTime(0.08, now + 0.02);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.13);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start(now);
        osc.stop(now + 0.14);
    } catch {}
}

/** نغمة إضافة منتج إلى السلة (نغمة بوب مبهجة وعصرية) */
export function playCartSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const notes = [
            { f: 587.33, t: 0, d: 0.14, v: 0.12 },    // D5
            { f: 783.99, t: 0.07, d: 0.18, v: 0.16 },  // G5
            { f: 1046.50, t: 0.14, d: 0.28, v: 0.18 }, // C6
        ];

        notes.forEach((n) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(n.f, now + n.t);

            gain.gain.setValueAtTime(0.001, now + n.t);
            gain.gain.linearRampToValueAtTime(n.v, now + n.t + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + n.t + n.d);

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start(now + n.t);
            osc.stop(now + n.t + n.d + 0.01);
        });
    } catch {}
}

/** نغمة الإعجاب أو تقييم المتجر (أربيجيو براق) */
export function playRatingSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const arpeggio = [523.25, 659.25, 783.99, 1046.50]; // C5, E5, G5, C6

        arpeggio.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'triangle';
            osc.frequency.setValueAtTime(freq, now + idx * 0.05);

            gain.gain.setValueAtTime(0.001, now + idx * 0.05);
            gain.gain.linearRampToValueAtTime(0.12, now + idx * 0.05 + 0.015);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.05 + 0.22);

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start(now + idx * 0.05);
            osc.stop(now + idx * 0.05 + 0.23);
        });
    } catch {}
}

/** نغمة تنبيه لطيفة للتحديثات والإشعارات */
export function playNotificationSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const tones = [659.25, 880];

        tones.forEach((freq, idx) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, now + idx * 0.09);

            gain.gain.setValueAtTime(0.001, now + idx * 0.09);
            gain.gain.linearRampToValueAtTime(0.14, now + idx * 0.09 + 0.02);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + idx * 0.09 + 0.32);

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start(now + idx * 0.09);
            osc.stop(now + idx * 0.09 + 0.33);
        });
    } catch {}
}

/** نغمة نقرة ناعمة (Micro-tap) */
export function playClickSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();

        osc.type = 'sine';
        osc.frequency.setValueAtTime(800, now);
        osc.frequency.exponentialRampToValueAtTime(400, now + 0.04);

        gain.gain.setValueAtTime(0.05, now);
        gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.04);

        osc.connect(gain);
        gain.connect(ctx.destination);

        osc.start(now);
        osc.stop(now + 0.05);
    } catch {}
}

export function playSuccessSound() {
    if (!isSoundEnabled()) return;
    const ctx = getAudioContext();
    if (!ctx) return;

    try {
        const now = ctx.currentTime;
        const chord = [523.25, 659.25, 783.99, 1046.50];

        chord.forEach((freq) => {
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();

            osc.type = 'sine';
            osc.frequency.setValueAtTime(freq, now);

            gain.gain.setValueAtTime(0.001, now);
            gain.gain.linearRampToValueAtTime(0.09, now + 0.03);
            gain.gain.exponentialRampToValueAtTime(0.0001, now + 0.42);

            osc.connect(gain);
            gain.connect(ctx.destination);

            osc.start(now);
            osc.stop(now + 0.43);
        });
    } catch {}
}

export function updateSoundToggleUI(enabled) {
    document.querySelectorAll('[data-sound-toggle]').forEach((btn) => {
        btn.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        btn.setAttribute('title', enabled ? 'كتم المؤثرات الصوتية' : 'تفعيل المؤثرات الصوتية');

        const soundOnIcon = btn.querySelector('.sound-on-icon');
        const soundOffIcon = btn.querySelector('.sound-off-icon');

        if (soundOnIcon && soundOffIcon) {
            soundOnIcon.classList.toggle('hidden', !enabled);
            soundOffIcon.classList.toggle('hidden', enabled);
        }
    });
}

export function initSoundToggle() {
    updateSoundToggleUI(isSoundEnabled());

    document.querySelectorAll('[data-sound-toggle]').forEach((btn) => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            toggleSound();
        });
    });

    // تفويض أحداث النقر لتشغيل الصوت الفوري عند النقر
    document.addEventListener('click', (e) => {
        const addBtn = e.target.closest('[data-cart-add-btn], form[action*="/cart/add"] button[type="submit"], .add-button');
        if (addBtn) {
            playCartSound();
            return;
        }

        const favBtn = e.target.closest('[data-rate-star], form[action*="/rate"] button[type="submit"], .heart-button, [data-favorite-btn]');
        if (favBtn) {
            playRatingSound();
            return;
        }

        const modalOpenBtn = e.target.closest('[data-product]');
        if (modalOpenBtn) {
            playClickSound();
            return;
        }
    });
}

if (typeof window !== 'undefined') {
    window.SouqAudio = {
        playMenuOpenSound,
        playMenuCloseSound,
        playCartSound,
        playRatingSound,
        playSuccessSound,
        playNotificationSound,
        playClickSound,
        toggleSound,
        isSoundEnabled,
        setSoundEnabled,
    };
}
