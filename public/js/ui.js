// Presentation enhancements only: no requests, storage or changes to form values.
(() => {
    'use strict';
    const english = document.documentElement.lang === 'en';
    document.querySelectorAll('.navigation-menu').forEach(menu => {
        const desktop = window.matchMedia('(min-width: 64rem)');
        const update = () => { menu.open = desktop.matches; };
        update();
        desktop.addEventListener('change', update);
    });
    const path = window.location.pathname.replace(/\/$/, '');
    const links = Array.from(document.querySelectorAll('.app-nav a'));
    const candidates = links.filter(link => {
        const target = new URL(link.href).pathname.replace(/\/$/, '');
        return target === path || (target && path.startsWith(target + '/'));
    }).sort((a, b) => b.pathname.length - a.pathname.length);
    if (candidates[0]) candidates[0].setAttribute('aria-current', 'page');
    document.querySelectorAll('form').forEach((form, index) => {
        if (form.method.toLowerCase() === 'get') form.classList.add('filter-form');
        // Associate and group the old PHP filters' external labels with their controls.
        form.querySelectorAll('label').forEach((label, item) => {
            if (label.querySelector('input,select,textarea')) return;
            const next = label.nextElementSibling;
            if (!next?.matches('input:not([type=hidden]),select,textarea')) return;
            if (!next.id) next.id = `ui-field-${index}-${item}`;
            label.htmlFor = next.id;
            if (label.parentElement === form) {
                const field = document.createElement('div');
                field.className = 'field';
                label.before(field);
                field.append(label, next);
            }
        });
    });
    document.querySelectorAll('.table-region').forEach(region => {
        const caption = region.querySelector('caption');
        if (caption) region.setAttribute('aria-label', caption.textContent.trim());
        const hint = document.createElement('p');
        hint.className = 'table-hint';
        hint.textContent = english ? '↔ Scroll horizontally to see all columns.' : '↔ Faites défiler horizontalement pour voir toutes les colonnes.';
        region.before(hint);
        const update = () => { hint.hidden = region.scrollWidth <= region.clientWidth; };
        update();
        window.addEventListener('resize', update);
    });
    const tones = {
        'résolu': 'success', 'resolved': 'success', 'terminee': 'success', 'completed': 'success',
        'confirmee': 'success', 'confirmed': 'success', 'disponible': 'success', 'available': 'success',
        'ouvert': 'warning', 'open': 'warning', 'en cours': 'warning', 'in progress': 'warning',
        'brouillon': 'warning', 'draft': 'warning', 'haute': 'warning', 'high': 'warning',
        'critique': 'danger', 'critical': 'danger', 'annulee': 'danger', 'cancelled': 'danger',
        'indisponible': 'danger', 'unavailable': 'danger',
    };
    document.querySelectorAll('td').forEach(cell => {
        if (cell.children.length) return;
        const text = cell.textContent.trim();
        if (!tones[text.toLowerCase()]) return;
        const badge = document.createElement('span');
        badge.className = 'badge'; badge.dataset.tone = tones[text.toLowerCase()]; badge.textContent = text;
        cell.replaceChildren(badge);
    });
    document.querySelectorAll('a').forEach(link => {
        if (link.closest('.app-nav, .brand')) return;
        if (/\/(nouveau|nouvelle)(?:\?|$)/.test(link.getAttribute('href') || '') && !link.closest('table')) link.classList.add('button');
    });
    document.querySelectorAll('main > p').forEach(p => {
        if (/^(Aucun|Aucune|No )/.test(p.textContent.trim())) p.setAttribute('role', 'status');
    });
})();
