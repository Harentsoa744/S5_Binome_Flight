(() => {
    const form = document.querySelector('[data-offline-form]');
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    const status = document.querySelector('[data-network-status]');
    const error = document.querySelector('[data-network-error]');
    const retry = document.querySelector('[data-retry-submit]');
    const submitter = form.querySelector('button[type="submit"]');
    if (!(status instanceof HTMLElement)
        || !(error instanceof HTMLElement)
        || !(retry instanceof HTMLButtonElement)
        || !(submitter instanceof HTMLButtonElement)
    ) {
        return;
    }

    let sending = false;
    const updateStatus = () => {
        status.textContent = navigator.onLine
            ? 'Connexion réseau disponible.'
            : 'Vous êtes hors ligne.';
    };

    const showError = (message) => {
        error.textContent = message;
        error.hidden = false;
        retry.hidden = false;
    };

    const sendOrder = async () => {
        if (sending) {
            return;
        }
        if (!navigator.onLine) {
            showError('Aucune connexion réseau. Votre panier est conservé ; réessayez lorsque la connexion sera rétablie.');
            return;
        }

        sending = true;
        submitter.disabled = true;
        retry.disabled = true;
        error.hidden = true;
        const label = submitter.textContent;
        submitter.textContent = 'Envoi en cours…';

        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
            });

            if (!response.ok) {
                showError('Le serveur n’a pas confirmé la commande (erreur ' + response.status + '). Vos informations restent sur cette page ; réessayez pour vérifier l’envoi.');
                return;
            }

            window.location.assign(response.url);
        } catch {
            showError('La connexion a échoué pendant l’envoi. Vos informations restent sur cette page ; vérifiez votre réseau puis réessayez.');
        } finally {
            sending = false;
            submitter.disabled = false;
            retry.disabled = false;
            submitter.textContent = label;
        }
    };

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        event.stopImmediatePropagation();
        sendOrder();
    });

    retry.addEventListener('click', sendOrder);
    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
    updateStatus();
})();
