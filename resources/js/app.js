import './bootstrap';
import { initProductModal } from './product-modal';
import { initRoleToast } from './role-toast';
import { initAvatarLightbox } from './avatar-lightbox';
import { initSideMenu } from './side-menu';
import { initSoundToggle } from './audio-effects';
import { initSearchAutocomplete } from './search-autocomplete';

document.addEventListener('DOMContentLoaded', () => {
    initProductModal();
    initRoleToast();
    initAvatarLightbox();
    initSideMenu();
    initSoundToggle();
    initSearchAutocomplete();
});
import './market-theme';

import './store-editor'
import './chat-badge'
import './offline'

const billsLink = document.querySelector('[data-bills-url]');
if (billsLink) {
    const refreshBills = async () => {
        if (document.hidden) return;
        try {
            const response = await fetch(billsLink.dataset.billsUrl, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!response.ok) return;
            const { count } = await response.json();
            const badge = billsLink.querySelector('[data-bills-badge]');
            badge.textContent = count > 99 ? '99+' : count;
            badge.setAttribute('aria-label', count + ' فاتورة بانتظار الدفع');
            badge.hidden = count === 0;
        } catch {
            // Keep the last known count while offline.
        }
    };
    document.addEventListener('visibilitychange', refreshBills);
    window.addEventListener('pageshow', refreshBills);
    window.setInterval(refreshBills, 15000);
}
