
const form = document.getElementById("formLogin");
const message = document.getElementById("message");
const bouton = document.getElementById("btnLogin");

function afficherMessage(texte, type = "danger") {
    message.textContent = texte;
    message.className = `alert alert-${type}`;
}

form.addEventListener("submit", async function (e) {
    e.preventDefault();

    message.className = "alert d-none";

    const email = document.getElementById("email").value.trim();
    const password = document.getElementById("password").value;

    if (!email || !password) {
        afficherMessage("Veuillez remplir tous les champs.");
        return;
    }

    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        afficherMessage("Adresse email invalide.");
        return;
    }

    bouton.disabled = true;
    bouton.textContent = "Connexion en cours...";

    try {
        const response = await fetch(form.action, {
            method: "POST",
            body: new FormData(form)
        });

        const data = await response.json();

        if (!response.ok || data.erreur) {
            afficherMessage(data.erreur || "Erreur de connexion.");
            return;
        }

        afficherMessage(data.message, "success");

        if (data.redirect) {
            setTimeout(() => {
                window.location.href = data.redirect;
            }, 500);
        }

    } catch (error) {
        afficherMessage("Impossible de contacter le serveur.");
        console.error(error);

    } finally {
        bouton.disabled = false;
        bouton.textContent = "Se connecter";
    }
});
