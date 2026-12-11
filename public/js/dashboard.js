(() => {
    const canvas = document.querySelector('#graphique-ca');
    if (!(canvas instanceof HTMLCanvasElement)) {
        return;
    }

    const labels = (canvas.dataset.labels || '').split('|').filter(Boolean);
    const valeurs = (canvas.dataset.valeurs || '').split('|').map((valeur) => Number(valeur) || 0);

    const form = document.querySelector('#periode-dashboard');
    const periode = form instanceof HTMLFormElement
        ? form.querySelector('[name="periode"]')
        : null;
    const debut = form instanceof HTMLFormElement
        ? form.querySelector('[name="debut"]')
        : null;
    const fin = form instanceof HTMLFormElement
        ? form.querySelector('[name="fin"]')
        : null;

    if (periode instanceof HTMLSelectElement) {
        periode.addEventListener('change', () => {
            if (periode.value !== 'perso') {
                form.requestSubmit();
            }
        });
    }

    if (periode instanceof HTMLSelectElement && debut instanceof HTMLInputElement && fin instanceof HTMLInputElement) {
        [debut, fin].forEach((champ) => {
            champ.addEventListener('change', () => {
                if (periode.value === 'perso') {
                    form.requestSubmit();
                }
            });
        });
    }

    const dessiner = () => {
        const largeur = canvas.clientWidth;
        if (largeur < 1) {
            return;
        }

        const hauteur = 260;
        const ratio = window.devicePixelRatio || 1;
        canvas.width = largeur * ratio;
        canvas.height = hauteur * ratio;

        const ctx = canvas.getContext('2d');
        if (!ctx) {
            return;
        }
        ctx.setTransform(ratio, 0, 0, ratio, 0, 0);

        const padding = { gauche: 54, droite: 12, haut: 16, bas: 38 };
        const largeurGraphique = largeur - padding.gauche - padding.droite;
        const hauteurGraphique = hauteur - padding.haut - padding.bas;
        const maximum = Math.max(...valeurs, 1);

        ctx.clearRect(0, 0, largeur, hauteur);
        ctx.font = '12px sans-serif';
        ctx.textAlign = 'right';
        ctx.textBaseline = 'middle';
        ctx.strokeStyle = '#dee2e6';
        ctx.fillStyle = '#6c757d';

        for (let ligne = 0; ligne <= 4; ligne++) {
            const y = padding.haut + (hauteurGraphique * ligne / 4);
            const montant = maximum * (1 - ligne / 4);
            ctx.beginPath();
            ctx.moveTo(padding.gauche, y);
            ctx.lineTo(padding.gauche + largeurGraphique, y);
            ctx.stroke();
            ctx.fillText(Math.round(montant).toLocaleString('fr-FR'), padding.gauche - 8, y);
        }

        if (labels.length === 0) {
            ctx.textAlign = 'center';
            ctx.fillText('Aucune donnée', padding.gauche + largeurGraphique / 2, padding.haut + hauteurGraphique / 2);
            return;
        }

        const espace = largeurGraphique / labels.length;
        const largeurBarre = Math.max(4, Math.min(44, espace * 0.62));
        ctx.textAlign = 'center';
        ctx.textBaseline = 'top';

        valeurs.forEach((valeur, index) => {
            const hauteurBarre = hauteurGraphique * valeur / maximum;
            const x = padding.gauche + espace * index + (espace - largeurBarre) / 2;
            const y = padding.haut + hauteurGraphique - hauteurBarre;
            ctx.fillStyle = '#198754';
            ctx.fillRect(x, y, largeurBarre, hauteurBarre);
            ctx.fillStyle = '#6c757d';
            ctx.fillText(labels[index], x + largeurBarre / 2, padding.haut + hauteurGraphique + 8);
        });
    };

    dessiner();
    window.addEventListener('resize', dessiner);
})();
