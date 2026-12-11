(() => {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement)) {
            return;
        }
        if (form.hasAttribute('data-async-form')) {
            return;
        }

        const confirmation = form.dataset.confirmSubmit;
        if (confirmation && !window.confirm(confirmation)) {
            event.preventDefault();
            return;
        }

        const submitter = event.submitter instanceof HTMLButtonElement
            ? event.submitter
            : form.querySelector('button[type="submit"], button:not([type])');
        if (!(submitter instanceof HTMLButtonElement) || submitter.disabled) {
            return;
        }

        submitter.dataset.actionLabel = submitter.textContent.trim();
        submitter.disabled = true;
        submitter.setAttribute('aria-busy', 'true');
        submitter.replaceChildren();

        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm me-2';
        spinner.setAttribute('aria-hidden', 'true');
        const message = form.method.toLowerCase() === 'get' ? 'Chargement…' : 'En cours…';
        submitter.append(spinner, document.createTextNode(message));
    });

    window.addEventListener('pageshow', () => {
        document.querySelectorAll('button[aria-busy="true"]').forEach((button) => {
            if (!(button instanceof HTMLButtonElement)) {
                return;
            }
            button.disabled = false;
            button.removeAttribute('aria-busy');
            button.textContent = button.dataset.actionLabel || 'Valider';
            delete button.dataset.actionLabel;
        });
    });
})();
