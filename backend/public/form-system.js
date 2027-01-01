(() => {
    const overlays = [
        ['.product-modal', '.product-form'],
        ['#checkoutModal', '.checkout-panel'],
        ['#passwordResetModal', '.password-reset-card'],
        ['#exportPreviewModal', '.export-preview-card'],
        ['#productInfoBackdrop', '.product-info-card'],
        ['#faqModal', '.faq-modal-card'],
        ['.receipt-review-modal', '.receipt-review-card'],
        ['.payment-modal', '[role="dialog"]'],
        ['.yg-confirm-backdrop', '.yg-confirm-card'],
        ['#landingCartDrawer, #cartDrawer, #accountCartDrawer', null],
        ['.about-copy.mobile-open', '.about-details-card'],
    ];
    const overlaySelector = overlays.map(([selector]) => selector).join(',');
    const closeSelector = [
        'button[aria-label^="Close" i]', '#closeCheckout', '#aboutDetailsClose',
        '[data-close-receipt]', '[data-close-payment]',
    ].join(',');
    const focusable = 'button, a[href], input, select, textarea, summary, [tabindex]';
    const open = new Map();
    let lastTrigger;

    function closeIcon(control) {
        if (control.classList.contains('yg-close-control')) return;
        control.classList.add('yg-close-control');
        if (!control.hasAttribute('aria-label')) {
            control.setAttribute('aria-label', control.id === 'closeCheckout' ? 'Close checkout' : 'Close dialog');
        }
        if (control.tagName === 'LABEL') {
            control.setAttribute('role', 'button');
            control.tabIndex = 0;
        }
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('aria-hidden', 'true');
        const path = document.createElementNS(svg.namespaceURI, 'path');
        path.setAttribute('d', 'M6 6l12 12M18 6 6 18');
        svg.append(path);
        control.replaceChildren(svg);
    }

    let passwordFieldId = 0;
    function setPasswordVisibility(input, control, visible) {
        input.type = visible ? 'text' : 'password';
        control.textContent = visible ? 'Hide' : 'Show';
        const field = input.name === 'password_confirmation' ? 'password confirmation' : 'password';
        control.setAttribute('aria-label', `${control.textContent} ${field}`);
    }

    function decoratePassword(input) {
        if (input.matches('[data-yg-password]')) return;
        input.setAttribute('data-yg-password', '');
        let wrapper = input.parentElement;
        if (!wrapper.matches('.password-field, .admin-password-field, .yg-password-field')) {
            wrapper = document.createElement('span');
            input.before(wrapper);
            wrapper.append(input);
        }
        wrapper.classList.add('yg-password-field');
        let control = wrapper.querySelector('[data-password-toggle], #adminPasswordToggle');
        if (!control) {
            control = document.createElement('button');
            wrapper.append(control);
        }
        if (!input.id) {
            let id;
            do { id = `yg-password-${++passwordFieldId}`; } while (document.getElementById(id));
            input.id = id;
        }
        control.type = 'button';
        control.classList.add('yg-password-toggle');
        control.removeAttribute('aria-pressed');
        control.setAttribute('aria-controls', input.id);
        setPasswordVisibility(input, control, false);
        control.addEventListener('click', () => setPasswordVisibility(input, control, input.type === 'password'));
    }

    function hidePasswords(surface) {
        surface.querySelectorAll('input[data-yg-password][type=text]').forEach(input => {
            const control = input.parentElement.querySelector('.yg-password-toggle');
            if (control) setPasswordVisibility(input, control, false);
        });
    }

    function decorate(root) {
        if (root.matches?.('dialog')) root.classList.add('yg-ui-surface');
        root.querySelectorAll?.('dialog').forEach(node => node.classList.add('yg-ui-surface'));
        if (root.matches?.(closeSelector)) closeIcon(root);
        root.querySelectorAll?.(closeSelector).forEach(closeIcon);
        if (root.matches?.('input[type=password]')) decoratePassword(root);
        root.querySelectorAll?.('input[type=password]:not([data-yg-password])').forEach(decoratePassword);
    }

    function available(node) {
        return node instanceof HTMLElement && node.isConnected && !node.hidden &&
            !node.matches(':disabled') && !node.closest('[hidden], [inert], [aria-hidden="true"]') &&
            node.getClientRects().length > 0 && getComputedStyle(node).visibility === 'visible';
    }

    function tabStops(surface) {
        return [...surface.querySelectorAll(focusable)].filter(node => node.tabIndex >= 0 && available(node));
    }

    function focusWithin(surface) {
        const target = [...surface.querySelectorAll('[autofocus]')].find(available) || tabStops(surface)[0];
        if (target) target.focus({preventScroll: true});
        else {
            surface.tabIndex = -1;
            surface.focus({preventScroll: true});
        }
    }

    function topLegacy() {
        const candidates = [...open.entries()].reverse();
        return candidates.find(([overlay]) => overlay.matches('.yg-confirm-backdrop'))?.[1] ||
            candidates.at(0)?.[1];
    }

    function syncOverlays() {
        const visible = new Set();
        for (const [selector, surfaceSelector] of overlays) {
            document.querySelectorAll(selector).forEach(overlay => {
                const surface = surfaceSelector ? overlay.querySelector(surfaceSelector) ||
                    overlay.firstElementChild : overlay;
                if (!surface) return;
                if (!surface.classList.contains('yg-ui-surface')) surface.classList.add('yg-ui-surface');
                if (!overlay.matches('.open, .about-copy.mobile-open')) return;
                if (overlay.matches('.about-copy') && !available(overlay.querySelector('#aboutDetailsClose'))) return;
                visible.add(overlay);
                if (open.has(overlay)) return;
                const previousRole = surface.getAttribute('role');
                const previousModal = surface.getAttribute('aria-modal');
                if (!previousRole) surface.setAttribute('role', 'dialog');
                surface.setAttribute('aria-modal', 'true');
                if (!surface.hasAttribute('aria-label') && !surface.hasAttribute('aria-labelledby')) {
                    const heading = surface.querySelector('h1,h2,h3');
                    if (heading?.textContent.trim()) surface.setAttribute('aria-label', heading.textContent.trim());
                }
                const origin = available(lastTrigger) && !surface.contains(lastTrigger) ? lastTrigger : document.activeElement;
                open.set(overlay, {surface, origin, previousRole, previousModal});
                if (!surface.contains(document.activeElement) && !document.querySelector('dialog:modal')) focusWithin(surface);
            });
        }
        for (const [overlay, state] of open) {
            if (visible.has(overlay)) continue;
            open.delete(overlay);
            hidePasswords(state.surface);
            if (state.previousRole === null) state.surface.removeAttribute('role');
            if (state.previousModal === null) state.surface.removeAttribute('aria-modal');
            else state.surface.setAttribute('aria-modal', state.previousModal);
            if (available(state.origin) && (!topLegacy() || topLegacy().surface.contains(state.origin))) {
                state.origin.focus({preventScroll: true});
            }
        }
        document.documentElement.classList.toggle('yg-dialog-open', open.size > 0 || Boolean(document.querySelector('dialog:modal')));
    }

    document.addEventListener('click', event => {
        lastTrigger = event.target.closest(focusable + ', label');
    }, true);

    const markedInvalid = new WeakSet();
    document.addEventListener('invalid', event => {
        const field = event.target;
        if (!field.form || field.hasAttribute('aria-invalid')) return;
        field.setAttribute('aria-invalid', 'true');
        markedInvalid.add(field);
    }, true);
    function clearValidationMarker(event) {
        const field = event.target;
        if (markedInvalid.has(field) && field.validity?.valid) {
            field.removeAttribute('aria-invalid');
            markedInvalid.delete(field);
        }
    }
    document.addEventListener('input', clearValidationMarker);
    document.addEventListener('change', clearValidationMarker);
    document.addEventListener('reset', event => hidePasswords(event.target), true);

    document.addEventListener('keydown', event => {
        const target = event.target;
        if (!(target instanceof HTMLElement)) return;
        if (['Enter', ' '].includes(event.key) && target.matches('label[role=button]')) {
            event.preventDefault();
            target.click();
            return;
        }
        // Native dialogs own Escape, focus containment and focus restoration.
        if (document.querySelector('dialog:modal')) return;
        const current = topLegacy();
        if (!current) return;
        const {surface} = current;
        if (event.key === 'Escape') {
            const close = [...surface.querySelectorAll(closeSelector + ', [data-confirm-cancel]')].find(available);
            if (close) {
                event.preventDefault();
                event.stopImmediatePropagation();
                close.click();
            }
        } else if (event.key === 'Tab') {
            const stops = tabStops(surface);
            const first = stops[0];
            const last = stops.at(-1);
            if (!first || !stops.includes(document.activeElement)) {
                event.preventDefault();
                (event.shiftKey ? last : first)?.focus();
                if (!first) focusWithin(surface);
            } else if ((event.shiftKey && document.activeElement === first) ||
                (!event.shiftKey && document.activeElement === last)) {
                event.preventDefault();
                (event.shiftKey ? last : first).focus();
            }
        }
    }, true);

    const aboutTrigger = document.querySelector('#aboutDetailsTrigger');
    if (aboutTrigger?.tagName === 'LABEL') {
        aboutTrigger.setAttribute('role', 'button');
        aboutTrigger.tabIndex = 0;
    }
    decorate(document);
    syncOverlays();
    new MutationObserver(records => {
        let resync = false;
        for (const record of records) {
            if (record.type === 'attributes') {
                if (record.target.matches(overlaySelector + ', dialog, .about-copy')) resync = true;
                continue;
            }
            for (const node of record.addedNodes) {
                if (!(node instanceof HTMLElement)) continue;
                decorate(node);
                if (node.matches(overlaySelector + ', dialog') || node.querySelector(overlaySelector + ', dialog')) resync = true;
            }
            if (record.removedNodes.length && [...open.keys()].some(node => !node.isConnected)) resync = true;
        }
        if (resync) syncOverlays();
    }).observe(document.body, {subtree: true, childList: true, attributes: true, attributeFilter: ['class', 'open']});
})();
