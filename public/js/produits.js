(() => {
    document.addEventListener('submit', (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-confirm-submit')) {
            return;
        }

        if (!window.confirm(form.dataset.confirmSubmit || 'Confirmer l’enregistrement des modifications ?')) {
            event.preventDefault();
        }
    });

    const results = document.querySelector('#produits-results');
    if (!results) {
        return;
    }

    const loadPage = async (url, updateHistory) => {
        const requestUrl = new URL(url, window.location.href);
        requestUrl.searchParams.set('fragment', '1');

        try {
            const response = await fetch(requestUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) {
                throw new Error('Le chargement des produits a échoué.');
            }

            results.innerHTML = await response.text();
            if (updateHistory) {
                const pageUrl = new URL(url, window.location.href);
                pageUrl.searchParams.delete('fragment');
                window.history.pushState({}, '', pageUrl);
            }
        } catch (error) {
            results.innerHTML = '';
            const alert = document.createElement('div');
            alert.className = 'alert alert-danger';
            alert.setAttribute('role', 'alert');
            alert.textContent = error instanceof Error
                ? error.message
                : 'Le chargement des produits a échoué.';
            results.append(alert);
        }
    };

    results.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const link = target.closest('a[data-page]');
        if (!link) {
            return;
        }

        event.preventDefault();
        loadPage(link.href, true);
    });

    window.addEventListener('popstate', () => {
        loadPage(window.location.href, false);
    });
})();
