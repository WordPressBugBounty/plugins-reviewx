/*
 * Storefront helpers shared by every ReviewX surface (product widget, shortcodes,
 * My Account form). Pure functions on window so Twig-inlined Alpine expressions
 * can call them; no side effects except registerAlpineComponents().
 */
(function () {
    function formatNumber(n) {
        n = Number(n) || 0;
        if (n < 1e3) return String(n);
        if (n < 1e6) return +(n / 1e3).toFixed(1) + 'K';
        if (n < 1e9) return +(n / 1e6).toFixed(1) + 'M';
        return +(n / 1e9).toFixed(1) + 'B';
    }

    function truncateString(str, num) {
        str = str == null ? '' : String(str);
        if (!num || str.length <= num) return str;
        return str.slice(0, num).trimEnd() + '…';
    }

    /** "Jane Doe" → "J**e D*e" when the merchant censors reviewer names. */
    function censorReviewerName({ isCensor = false, str = '', firstChars = 1, lastChars = 1 }) {
        str = str == null ? '' : String(str);
        if (!isCensor) return str;
        return str.split(' ').map((part) => {
            if (part.length <= firstChars + lastChars) return part;
            return part.slice(0, firstChars) + '*'.repeat(part.length - firstChars - lastChars) + part.slice(-lastChars);
        }).join(' ');
    }

    /** Fraction of a star (0–1) filled for a given 1-based star index. */
    function starFill(star, rating) {
        const r = Number(rating) || 0;
        return Math.min(Math.max(r - (star - 1), 0), 1);
    }

    function roundToNearestHalf(value) {
        return Math.round((Number(value) || 0) * 2) / 2;
    }

    function fileKind(url) {
        let ext = '';
        try {
            const p = new URL(url, window.location.href).pathname;
            ext = p.substring(p.lastIndexOf('.') + 1).toLowerCase();
        } catch (e) {
            ext = String(url).split('?')[0].split('.').pop().toLowerCase();
        }
        const video = ['mp4', 'mov', 'avi', 'mkv', 'webm', 'm4v', 'ogv'];
        const image = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp', 'svg', 'avif', 'heic'];
        if (video.includes(ext)) return 'video';
        if (image.includes(ext)) return 'image';
        return 'image';
    }

    function getFileType(url) {
        const kind = fileKind(url);
        return { isVideo: kind === 'video', isImage: kind === 'image', isAudio: false };
    }

    /**
     * Minimal focus trap for dialogs: keeps Tab inside `container`, restores the
     * previously focused element on release. Returns a release() function.
     */
    function trapFocus(container) {
        const previous = document.activeElement;
        const selector = 'a[href], button:not([disabled]), input:not([disabled]):not([type=hidden]), textarea:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])';
        const focusables = () => [...container.querySelectorAll(selector)].filter((el) => el.offsetParent !== null || el === document.activeElement);
        const onKey = (e) => {
            if (e.key !== 'Tab') return;
            const list = focusables();
            if (!list.length) { e.preventDefault(); return; }
            const first = list[0];
            const last = list[list.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        };
        container.addEventListener('keydown', onKey);
        queueMicrotask(() => {
            const target = container.querySelector('[data-rvx-autofocus]') || focusables()[0] || container;
            if (target && target.focus) target.focus({ preventScroll: true });
        });
        return () => {
            container.removeEventListener('keydown', onKey);
            if (previous && previous.focus) previous.focus({ preventScroll: true });
        };
    }

    let scrollLocks = 0;
    function lockScroll(lock) {
        scrollLocks = Math.max(0, scrollLocks + (lock ? 1 : -1));
        document.documentElement.style.overflow = scrollLocks ? 'hidden' : '';
    }

    Object.assign(window, {
        formatNumber, truncateString, censorReviewerName, starFill, roundToNearestHalf, getFileType, fileKind,
        rvxTrapFocus: trapFocus, rvxLockScroll: lockScroll,
    });

    /**
     * Alpine component registry. Components register here and are attached to
     * whichever Alpine instance boots — ours or a theme's — exactly once.
     */
    const pending = [];
    let attached = false;
    function attach(Alpine) {
        if (attached || !Alpine || typeof Alpine.data !== 'function') return;
        attached = true;
        pending.forEach(([name, factory]) => Alpine.data(name, factory));
    }
    window.rvxRegisterAlpineComponent = function (name, factory) {
        window[name] = factory;
        pending.push([name, factory]);
        if (attached && window.Alpine) window.Alpine.data(name, factory);
    };
    document.addEventListener('alpine:init', () => attach(window.Alpine));
    if (window.Alpine) attach(window.Alpine);
})();
