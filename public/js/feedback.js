(() => {
    'use strict';
    const pending = new Map();
    const statuses = new WeakMap();
    const english = document.documentElement.lang === 'en';
    const labels = english ? {
        loading: 'Loading… Please wait.',
        slow: 'The response is taking longer than expected. Check whether your action succeeded before submitting again.',
        invalid: 'Error: complete the required fields and check their format.',
    } : {
        loading: 'Chargement en cours… Veuillez patienter.',
        slow: 'La réponse tarde. Vérifiez si votre action a réussi avant de la renvoyer.',
        invalid: 'Erreur : complétez les champs obligatoires et vérifiez leur format.',
    };
    function statusFor(form) {
        let status = statuses.get(form);
        if (!status) {
            status = document.createElement('p');
            status.dataset.formFeedback = '';
            status.setAttribute('role', 'status');
            status.setAttribute('aria-live', 'polite');
            status.setAttribute('aria-atomic', 'true');
            form.after(status);
            statuses.set(form, status);
        }
        return status;
    }
    function release(form, state) {
        clearTimeout(state.timer);
        clearTimeout(state.disableTimer);
        form.removeAttribute('aria-busy');
        state.buttons.forEach(([button, disabled]) => { button.disabled = disabled; });
        pending.delete(form);
    }
    document.addEventListener('submit', event => {
        if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;
        const form = event.target;
        if (pending.has(form)) {
            event.preventDefault();
            return;
        }
        const status = statusFor(form);
        status.setAttribute('role', 'status');
        status.setAttribute('aria-live', 'polite');
        status.replaceChildren();
        const progress = document.createElement('progress');
        progress.setAttribute('aria-label', english ? 'Loading' : 'Chargement');
        status.append(progress, document.createTextNode(' ' + labels.loading));
        form.setAttribute('aria-busy', 'true');
        const state = { buttons: Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]')).map(button => [button, button.disabled]) };
        // Keep native form submission, validation, redirects and no-JS behavior.
        state.disableTimer = setTimeout(() => {
            if (event.defaultPrevented) {
                release(form, state);
                status.textContent = '';
                return;
            }
            state.buttons.forEach(([button]) => { button.disabled = true; });
        }, 0);
        state.timer = setTimeout(() => {
            release(form, state);
            status.setAttribute('role', 'alert');
            status.setAttribute('aria-live', 'assertive');
            status.textContent = labels.slow;
        }, 15000);
        pending.set(form, state);
    });
    document.addEventListener('invalid', event => {
        if (event.target.form) {
            const status = statusFor(event.target.form);
            status.setAttribute('role', 'alert');
            status.setAttribute('aria-live', 'assertive');
            status.textContent = labels.invalid;
        }
    }, true);
    window.addEventListener('pageshow', () => {
        pending.forEach((state, form) => {
            release(form, state);
            statusFor(form).textContent = '';
        });
    });
    document.addEventListener('click', event => {
        const button = event.target.closest('[data-feedback-dismiss]');
        if (button) button.closest('[data-feedback-message]').remove();
    });
})();
