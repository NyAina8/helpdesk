(() => {
    'use strict';
    const pending = new Map();
    const statuses = new WeakMap();
    const english = document.documentElement.lang === 'en';
    const labels = english ? {
        loading: 'Loading… Please wait.',
        slow: 'The response is taking longer than expected. Check whether your action succeeded before submitting again.',
        offline: 'You are offline. Your entries remain on this page. Reconnect, then retry.',
        online: 'Connection available. You can retry; nothing will be sent automatically.',
        failed: 'No response received: the operation may have been saved. Your entries remain on this page. Retry the same submission to avoid duplicates.',
        rejected: 'The server rejected the submission. Check your entries, session and permissions before retrying.',
        retry: 'Retry submission',
        invalid: 'Error: complete the required fields and check their format.',
    } : {
        loading: 'Chargement en cours… Veuillez patienter.',
        slow: 'La réponse tarde. Vérifiez si votre action a réussi avant de la renvoyer.',
        offline: 'Vous êtes hors ligne. Vos saisies restent sur cette page. Reconnectez-vous, puis réessayez.',
        online: 'Connexion disponible. Vous pouvez réessayer ; aucun envoi automatique.',
        failed: 'Aucune réponse reçue : l’opération a peut-être été enregistrée. Vos saisies restent sur cette page. Réessayez le même envoi pour éviter les doublons.',
        rejected: 'Le serveur a refusé l’envoi. Vérifiez les saisies, votre session et vos droits avant de réessayer.',
        retry: 'Réessayer l’envoi',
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
    const networkStates = new WeakMap();
    const isOffline = () => typeof navigator !== 'undefined' && navigator.onLine === false;
    if (document.body) {
        const connection = document.createElement('p');
        connection.dataset.connectionStatus = '';
        connection.setAttribute('role', 'status');
        connection.setAttribute('aria-live', 'polite');
        document.body.prepend(connection);
        const updateConnection = () => { connection.textContent = isOffline() ? labels.offline : labels.online; };
        window.addEventListener('offline', updateConnection);
        window.addEventListener('online', updateConnection);
        if (isOffline()) updateConnection();
    }
    function retryStatus(form, message, retry) {
        const status = statusFor(form);
        status.setAttribute('role', 'alert');
        status.setAttribute('aria-live', 'assertive');
        const button = document.createElement('button');
        button.type = 'button';
        button.dataset.networkRetry = '';
        button.textContent = labels.retry;
        button.addEventListener('click', retry);
        status.replaceChildren(document.createTextNode(message + ' '), button);
    }
    async function send(form, state) {
        if (state.sending) return;
        if (isOffline()) {
            retryStatus(form, labels.offline, () => send(form, state));
            return;
        }
        state.sending = true;
        state.controls.forEach(([control]) => { control.disabled = true; });
        form.setAttribute('aria-busy', 'true');
        statusFor(form).textContent = labels.loading;
        const controller = new AbortController();
        const timeout = setTimeout(() => controller.abort(), 15000);
        try {
            const response = await fetch(state.url, {
                method: 'POST', body: state.body, credentials: 'same-origin', mode: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
                redirect: 'error', cache: 'no-store', signal: controller.signal,
            });
            if (response.status >= 400 && response.status < 500) {
                // A validation/session/permission error is not a network failure. Keep the current DOM.
                const html = new DOMParser().parseFromString(await response.text(), 'text/html');
                const detail = html.querySelector('[role="alert"]');
                state.controls.forEach(([control, disabled]) => { control.disabled = disabled; });
                networkStates.delete(form);
                retryStatus(form, detail?.textContent || labels.rejected, () => form.requestSubmit());
                return;
            }
            if (!response.ok) throw new Error('Unconfirmed submission');
            const result = await response.json();
            if (typeof result.redirect !== 'string') throw new Error('Missing confirmation');
            const target = new URL(result.redirect, window.location.href);
            if (target.origin !== window.location.origin) throw new Error('Invalid destination');
            networkStates.delete(form);
            state.controls.forEach(([control, disabled]) => { control.disabled = disabled; });
            window.location.assign(target.href);
        } catch {
            // Keep the exact body and idempotency key in RAM until an explicit retry confirms the result.
            // No localStorage, sessionStorage, IndexedDB, service worker or password/token persistence.
            retryStatus(form, labels.failed, () => send(form, state));
        } finally {
            clearTimeout(timeout);
            state.sending = false;
            form.removeAttribute('aria-busy');
        }
    }
    document.addEventListener('submit', event => {
        if (event.defaultPrevented || !(event.target instanceof HTMLFormElement)) return;
        const form = event.target;
        if (isOffline() && !networkStates.has(form)) {
            event.preventDefault();
            retryStatus(form, labels.offline, () => form.requestSubmit());
            return;
        }
        if (form.hasAttribute('data-network-form') && typeof fetch === 'function') {
            event.preventDefault();
            let state = networkStates.get(form);
            if (!state) {
                const url = new URL(form.action, window.location.href);
                if (form.method.toLowerCase() !== 'post' || url.origin !== window.location.origin) return;
                const body = new FormData(form);
                if (event.submitter?.name) body.append(event.submitter.name, event.submitter.value);
                state = { url: url.href, body, sending: false,
                    controls: Array.from(form.elements).map(control => [control, control.disabled]) };
                networkStates.set(form, state);
            }
            send(form, state);
            return;
        }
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
