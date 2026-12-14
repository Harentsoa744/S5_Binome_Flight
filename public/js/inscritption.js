const form = document.getElementById("formInscription");
const message = document.getElementById("message");
const bouton = document.getElementById("btnInscription");

function afficherMessage(texte, type = "danger") {
    message.textContent = texte;
    message.className = `alert alert-${type}`;
}

form.addEventListener("submit", async function (e) {
    e.preventDefault();

    message.className = "alert d-none";

    const nom = document.getElementById("nom").value.trim();
    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;
    const confirmation = document.getElementById("confirmation").value;

    // Validation front-end
    if (nom.length < 2) {
        afficherMessage("Le nom doit contenir au moins 2 caractères.");
        return;
    }

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        afficherMessage("Adresse email invalide.");
        return;
    }

    if (password.length < 8) {
        afficherMessage("Le mot de passe doit contenir au moins 8 caractères.");
        return;
    }

    if (password !== confirmation) {
        afficherMessage("Les mots de passe ne correspondent pas.");
        return;
    }

    bouton.disabled = true;
    bouton.textContent = "Inscription en cours...";

    try {
        const response = await fetch(form.action, {
            method: "POST",
            body: new FormData(form),
            headers: {
                "X-Requested-With": "XMLHttpRequest"
            }
        });

        const data = await response.json();

        // Erreur renvoyée par PHP
        if (!response.ok || data.erreur) {
            afficherMessage(data.erreur || "Une erreur est survenue.");
            Object.entries(data.erreurs || {}).forEach(([champ, texte]) => {
                if (!texte) return;
                const input = form.querySelector(`[name="${champ}"]`);
                if (!input) return;
                input.classList.add("is-invalid");
                input.setAttribute("aria-describedby", `${champ}-erreur`);
                let feedback = document.getElementById(`${champ}-erreur`);
                if (!feedback) {
                    feedback = document.createElement("div");
                    feedback.id = `${champ}-erreur`;
                    feedback.className = "invalid-feedback";
                    input.insertAdjacentElement("afterend", feedback);
                }
                feedback.textContent = texte;
            });
            return;
        }

        // Inscription réussie
        afficherMessage(data.message, "success");

        form.reset();

        // Redirection après réussite
        if (data.redirect) {
            setTimeout(() => {
                window.location.href = data.redirect;
            }, 1000);
        }

    } catch (error) {
        afficherMessage("Impossible de contacter le serveur.");
        console.error(error);

    } finally {
        bouton.disabled = false;
        bouton.textContent = "S'inscrire";
    }
});
