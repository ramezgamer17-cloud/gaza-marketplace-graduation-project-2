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
