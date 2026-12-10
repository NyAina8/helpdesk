(() => {
    'use strict';

    document.querySelectorAll('form[data-search-form]').forEach(form => {
        const input = form.querySelector('[data-search-input]');
        if (!input || form.method.toLowerCase() !== 'get' || typeof form.requestSubmit !== 'function') return;

        let timer = null;
        let composing = false;
        const cancel = () => {
            clearTimeout(timer);
            timer = null;
        };
        const schedule = event => {
            cancel();
            if (composing || event.isComposing) return;
            timer = setTimeout(() => {
                timer = null;
                form.requestSubmit();
            }, 300);
        };

        input.addEventListener('input', schedule);
        input.addEventListener('compositionstart', () => {
            composing = true;
            cancel();
        });
        input.addEventListener('compositionend', event => {
            composing = false;
            schedule(event);
        });
        form.addEventListener('submit', cancel);
        form.addEventListener('reset', cancel);
        window.addEventListener('pagehide', cancel);
        window.addEventListener('pageshow', event => {
            cancel();
            const navigation = window.performance.getEntriesByType('navigation')[0];
            if (event.persisted || navigation?.type === 'back_forward' || navigation?.type === 'reload') {
                composing = false;
                // Le navigateur peut restaurer une saisie après pageshow. Réafficher les valeurs du GET courant.
                setTimeout(() => form.reset(), 0);
            }
        });
    });
})();
