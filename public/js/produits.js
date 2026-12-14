(() => {
    const results = document.querySelector('#produits-results');
    if (!results) {
        return;
    }

    const loadPage = async (url, updateHistory) => {
        const requestUrl = new URL(url, window.location.href);
        requestUrl.searchParams.set('fragment', '1');
        results.setAttribute('aria-busy', 'true');
        results.classList.add('opacity-50');
        const status = document.createElement('div');
        status.className = 'alert alert-info d-flex align-items-center gap-2';
        status.setAttribute('role', 'status');
        const spinner = document.createElement('span');
        spinner.className = 'spinner-border spinner-border-sm';
        spinner.setAttribute('aria-hidden', 'true');
        const message = document.createElement('span');
        message.textContent = 'Chargement de la liste des produits…';
        status.append(spinner, message);
        results.prepend(status);
        if (updateHistory) {
            const pageUrl = new URL(url, window.location.href);
            pageUrl.searchParams.delete('fragment');
            window.history.pushState({}, '', pageUrl);
        }

        try {
            const response = await fetch(requestUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!response.ok) {
                throw new Error('Le chargement des produits a échoué.');
            }

            results.innerHTML = await response.text();
        } catch (error) {
            const alert = document.createElement('div');
            alert.className = 'alert alert-danger';
            alert.setAttribute('role', 'alert');
            alert.textContent = 'Impossible de charger les produits. Vérifiez votre connexion puis réessayez.';
            results.append(alert);
        } finally {
            results.setAttribute('aria-busy', 'false');
            results.classList.remove('opacity-50');
            status.remove();
        }
    };

    results.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const link = target.closest('a[data-page], a[data-tri]');
        if (!link) {
            return;
        }

        event.preventDefault();
        loadPage(link.href, true);
    });

    const form = document.querySelector('#form-filtres');
    let filtreTimer = null;

    if (form instanceof HTMLFormElement) {
        const appliquerFiltres = () => {
            const url = new URL(window.location.href);
            const data = new FormData(form);

            ['q', 'categorie'].forEach((name) => {
                const value = String(data.get(name) || '').trim();
                if (value) {
                    url.searchParams.set(name, value);
                } else {
                    url.searchParams.delete(name);
                }
            });
            url.searchParams.delete('page');
            loadPage(url, true);
        };

        const champQ = form.querySelector('[name="q"]');
        if (champQ instanceof HTMLInputElement) {
            champQ.addEventListener('input', () => {
                window.clearTimeout(filtreTimer);
                filtreTimer = window.setTimeout(appliquerFiltres, 400);
            });
        }

        const champCategorie = form.querySelector('[name="categorie"]');
        if (champCategorie instanceof HTMLSelectElement) {
            champCategorie.addEventListener('change', appliquerFiltres);
        }

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            window.clearTimeout(filtreTimer);
            appliquerFiltres();
        });

        const resynchroniserFiltres = () => {
            const params = new URL(window.location.href).searchParams;
            if (champQ instanceof HTMLInputElement) {
                champQ.value = params.get('q') || '';
            }
            if (champCategorie instanceof HTMLSelectElement) {
                champCategorie.value = params.get('categorie') || '';
            }
        };

        window.addEventListener('popstate', () => {
            resynchroniserFiltres();
            loadPage(window.location.href, false);
        });
    } else {
        window.addEventListener('popstate', () => {
            loadPage(window.location.href, false);
        });
    }
})();
