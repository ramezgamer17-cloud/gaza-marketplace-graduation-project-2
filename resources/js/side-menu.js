/**
 * القائمة الجانبية التفاعلية (Drawer) مع حركة سلسة ومؤثر صوتي ناعم
 */
import { playMenuOpenSound, playMenuCloseSound } from './audio-effects';

export function initSideMenu() {
    const menu = document.getElementById('side-menu');
    const toggles = document.querySelectorAll('[data-menu-toggle]');
    if (!menu) return;

    let isOpen = false;

    const open = (e) => {
        if (e) e.preventDefault();
        if (isOpen) return;
        isOpen = true;
        menu.classList.add('menu-open');
        document.body.style.overflow = 'hidden';
        playMenuOpenSound();
    };

    const close = (e) => {
        if (e) e.preventDefault();
        if (!isOpen) return;
        isOpen = false;
        menu.classList.remove('menu-open');
        document.body.style.overflow = '';
        playMenuCloseSound();
    };

    toggles.forEach((btn) => btn.addEventListener('click', open));

    menu.querySelectorAll('[data-menu-close]').forEach((el) => {
        el.addEventListener('click', close);
    });

    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && isOpen) {
            close();
        }
    });
}
