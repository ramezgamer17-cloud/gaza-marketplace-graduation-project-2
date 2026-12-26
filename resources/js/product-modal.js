/**
 * نافذة معاينة المنتج (Quick View)
 */
export function initProductModal() {
    const dialog = document.getElementById('product-modal');
    if (!dialog) return;

    const img = dialog.querySelector('[data-modal-image]');
    const placeholder = dialog.querySelector('[data-modal-placeholder]');
    const name = dialog.querySelector('[data-modal-name]');
    const store = dialog.querySelector('[data-modal-store]');
    const storeLink = dialog.querySelector('[data-modal-store-link]');
    const description = dialog.querySelector('[data-modal-description]');
    const price = dialog.querySelector('[data-modal-price]');
    const compare = dialog.querySelector('[data-modal-compare]');
    const discount = dialog.querySelector('[data-modal-discount]');
    const form = dialog.querySelector('[data-modal-form]');
    const guestBox = dialog.querySelector('[data-modal-guest]');
    const closeBtn = dialog.querySelector('[data-modal-close]');

    const open = (data) => {
        dialog.querySelector('[data-modal-error]').classList.add('hidden');
        img.alt = data.name || '';
        if (data.image) {
            img.src = data.image;
            img.classList.remove('hidden');
            placeholder.classList.add('hidden');
        } else {
            img.removeAttribute('src');
            img.classList.add('hidden');
            placeholder.textContent = (data.name || '؟').trim().charAt(0);
            placeholder.classList.remove('hidden');
        }

        name.textContent = data.name || '';
        store.textContent = data.store || '';
        description.textContent = data.description || 'لا يوجد وصف لهذا المنتج.';

        if (data.storeUrl) {
            storeLink.href = data.storeUrl;
            storeLink.classList.remove('hidden');
        } else {
            storeLink.classList.add('hidden');
        }

        price.textContent = data.price ? `${data.price} شيكل` : '';

        if (data.compare && data.compare !== data.price) {
            compare.textContent = `${data.compare} شيكل`;
            compare.classList.remove('hidden');
            const pct = data.discount;
            discount.textContent = `-${pct}%`;
            discount.classList.remove('hidden');
        } else {
            compare.classList.add('hidden');
            discount.classList.add('hidden');
        }

        dialog.querySelector('[data-sold-notice]')?.remove()
        if (data.sold==='1') {
            const note=document.createElement('p')
            note.textContent='نفدت الكمية'
            note.dataset.soldNotice='1'
            note.className='text-center text-sm text-red-500'
            form.before(note)
        }
        if (data.catalogOnly === '1') {
            form.classList.add('hidden');
            guestBox.classList.add('hidden');
        } else if (data.authed === '1') {
            form.action = data.addUrl;
            form.classList.remove('hidden');
            guestBox.classList.add('hidden');
        } else {
            form.classList.add('hidden');
            guestBox.classList.remove('hidden');
        }

        dialog.showModal();
        dialog.scrollTop = 0;
    };

    document.querySelectorAll('[data-product]').forEach((card) => {
        const image = card.querySelector('img');
        if (image) {
            const wrapper = card.closest('.product-image-wrap');
            const finish = () => {
                wrapper.classList.remove('is-loading');
                if (image.naturalWidth) return;
                card.dataset.image = '';
                const initial = document.createElement('span');
                initial.className = 'product-image-placeholder';
                initial.textContent = card.dataset.name.charAt(0);
                image.replaceWith(initial);
            };
            if (image.complete) finish();
            else {
                wrapper.classList.add('is-loading');
                image.addEventListener('load', finish, { once: true });
                image.addEventListener('error', finish, { once: true });
            }
        }
        card.addEventListener('click', () => open(card.dataset));
    });

    const grip = dialog.querySelector('[data-sheet-grip]');
    let startY = 0;
    grip.addEventListener('pointerdown', event => {
        if (!event.isPrimary || event.button !== 0) return;
        startY = event.clientY;
        grip.setPointerCapture(event.pointerId);
        dialog.classList.add('dragging');
    });
    grip.addEventListener('pointermove', event => {
        if (!grip.hasPointerCapture(event.pointerId)) return;
        dialog.style.translate = '0 ' + Math.max(0, event.clientY - startY) + 'px';
    });
    grip.addEventListener('pointerup', event => {
        if (grip.hasPointerCapture(event.pointerId) && event.clientY - startY > 80) dialog.close();
    });
    grip.addEventListener('lostpointercapture', () => {
        dialog.classList.remove('dragging');
        dialog.style.removeProperty('translate');
    });

    closeBtn?.addEventListener('click', () => dialog.close());

    dialog.addEventListener('click', (event) => {
        if (event.target === dialog) dialog.close();
    });
}
