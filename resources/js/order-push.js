const fromBase64Url = (value) => {
    const base64 = value.replace(/-/g, '+').replace(/_/g, '/');
    return Uint8Array.from(atob(base64.padEnd(Math.ceil(base64.length / 4) * 4, '=')), c => c.charCodeAt(0));
};

async function endpointHash(endpoint) {
    const bytes = await crypto.subtle.digest('SHA-256', new TextEncoder().encode(endpoint));
    return Array.from(new Uint8Array(bytes), b => b.toString(16).padStart(2, '0')).join('');
}

async function setupPush() {
    const card = document.querySelector('#order-push');
    if (!card || card.dataset.initialized) return;
    card.dataset.initialized = 'true';

    const toggle = card.querySelector('[data-toggle]');
    const test = card.querySelector('[data-test]');
    const status = card.querySelector('[data-status]');
    const explain = text => { status.textContent = text; };
    const denied = 'الإشعارات محظورة. اسمح بها من إعدادات الموقع في المتصفح ثم أعد تحميل الصفحة.';
    const unsupported = 'هذا المتصفح لا يدعم إشعارات الويب. جرّب متصفحًا محدثًا.';
    const ios = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

    if (!window.isSecureContext) return explain('افتح الموقع عبر HTTPS لتفعيل الإشعارات على هذا الجهاز.');
    if (ios && !navigator.standalone && !matchMedia('(display-mode: standalone)').matches) {
        return explain('على الآيفون والآيباد، اختر «مشاركة» ثم «إضافة إلى الشاشة الرئيسية» وافتح سوق غزة من الأيقونة لتفعيل الإشعارات.');
    }
    if (!('serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window)) return explain(unsupported);

    const key = fromBase64Url(card.dataset.key);
    const matchesKey = sub => {
        const current = sub?.options?.applicationServerKey;
        return !current || (current.byteLength === key.length && new Uint8Array(current).every((byte, i) => key[i] === byte));
    };
    let active = false;
    let manager;

    async function request(method, body, url = card.dataset.url) {
        const response = await fetch(url, {
            method,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: body ? JSON.stringify(body) : undefined,
        });
        if (!response.ok) throw new Error(String(response.status));
        return response.json();
    }

    function update() {
        toggle.disabled = test.disabled = false;
        toggle.textContent = active ? 'إيقاف الإشعارات' : 'تفعيل الإشعارات';
        test.hidden = !active;
        explain(active ? 'الإشعارات مفعّلة حتى عند إغلاق الموقع. تتوقف عند تسجيل الخروج.' : 'استقبل تنبيهات الطلبات والمفضلة حتى لو أغلقت الموقع.');
    }

    try {
        await navigator.serviceWorker.register('/order-push-sw.js', { scope: '/' });
        manager = (await navigator.serviceWorker.ready).pushManager;
        const existing = await manager.getSubscription();
        active = Boolean(existing && Notification.permission === 'granted' && matchesKey(existing)
            && card.dataset.device === await endpointHash(existing.endpoint));
        if (card.dataset.device && !active) await request('DELETE');
        if (Notification.permission === 'denied') return explain(denied);
        update();
    } catch {
        return explain('تعذّر التحقق من إشعارات هذا الجهاز. أعد تحميل الصفحة وحاول مجددًا.');
    }

    toggle.addEventListener('click', async () => {
        toggle.disabled = test.disabled = true;
        try {
            if (active) {
                await request('DELETE');
                active = false;
                const sub = await manager.getSubscription();
                await sub?.unsubscribe();
            } else {
                // iOS requires the permission prompt to follow the tap directly.
                const permission = await Notification.requestPermission();
                if (permission !== 'granted') {
                    explain(permission === 'denied' ? denied : 'لم تمنح الإذن بعد. يمكنك تفعيل الإشعارات لاحقًا.');
                    return;
                }
                let sub = await manager.getSubscription();
                if (sub && !matchesKey(sub)) {
                    await sub.unsubscribe();
                    sub = null;
                }
                sub ??= await manager.subscribe({ userVisibleOnly: true, applicationServerKey: key });
                await request('POST', sub.toJSON());
                active = true;
            }
            update();
        } catch (error) {
            update();
            explain(error.message === '409' ? 'هذا المتصفح مرتبط بحساب آخر. أوقف إشعاراته أولًا.' :
                error.message === '422' ? 'خدمة إشعارات هذا المتصفح غير مدعومة حاليًا.' :
                'تعذّر تغيير الإشعارات. تحقق من الاتصال وأعد تحميل الصفحة.');
        } finally {
            toggle.disabled = test.disabled = false;
        }
    });

    test.addEventListener('click', async () => {
        test.disabled = toggle.disabled = true;
        try {
            await request('POST', null, card.dataset.testUrl);
            explain('وُضع إشعار التجربة في قائمة الإرسال. راجع إشعارات جهازك خلال لحظات.');
        } catch (error) {
            explain(error.message === '429' ? 'انتظر دقيقة قبل إعادة التجربة.' : 'تعذّر إرسال التجربة. أعد تحميل الصفحة وتحقق من التفعيل.');
        } finally {
            test.disabled = toggle.disabled = false;
        }
    });
}

setupPush();
document.addEventListener('livewire:navigated', setupPush);
