/* =========================================================
   Signalements regroupés, page d'une demande
   ---------------------------------------------------------
   - « Détacher » (bouton data-detacher) → ajax/regrouper_demandes.php
   - « Envoyer aux N citoyens » → ajax/repondre_groupe.php : le message
     part dans CHAQUE demande du groupe (le serveur vérifie les droits).
   La page est rechargée après chaque action réussie.
   ========================================================= */
(function () {
    "use strict";

    const jeton = document.querySelector('meta[name="csrf-token"]')?.content || "";
    const entetes = { "X-CSRF-Token": jeton, "X-Requested-With": "XMLHttpRequest" };

    async function poster(url, donnees) {
        try {
            const reponse = await fetch(url, { method: "POST", headers: entetes, body: donnees });
            return await reponse.json();
        } catch (e) {
            return { success: false, message: "Erreur réseau ou serveur." };
        }
    }
    const succes = (m) => (window.showSuccess ? window.showSuccess(m) : null);
    const echec = (m) => (window.showError ? window.showError(m) : window.alert(m));

    document.querySelectorAll("[data-detacher]").forEach((bouton) => {
        bouton.addEventListener("click", async () => {
            const id = bouton.dataset.detacher;
            if (!window.confirm("Détacher DEM-" + id + " du groupe ? Elle sera de nouveau traitée seule.")) return;
            const donnees = new FormData();
            donnees.append("action", "detacher");
            donnees.append("id", id);
            bouton.disabled = true;
            const r = await poster("../Backend/ajax/regrouper_demandes.php", donnees);
            if (r.success) {
                succes(r.message);
                setTimeout(() => window.location.reload(), 700);
            } else {
                bouton.disabled = false;
                echec(r.message || "Impossible de détacher la demande.");
            }
        });
    });

    const form = document.getElementById("form-reponse-groupe");
    if (form) {
        const champ = document.getElementById("message-groupe");
        const erreur = document.getElementById("erreur-groupe");
        const envoyer = form.querySelector('button[type="submit"]');
        form.addEventListener("submit", async (e) => {
            e.preventDefault();
            erreur.textContent = "";
            const texte = champ.value.trim();
            if (!texte) {
                erreur.textContent = "Écrivez le message à envoyer.";
                return;
            }
            const donnees = new FormData();
            donnees.append("demande_id", form.dataset.demandeId);
            donnees.append("message", texte);
            envoyer.disabled = true;
            const r = await poster("../Backend/ajax/repondre_groupe.php", donnees);
            if (r.success) {
                succes(r.message);
                setTimeout(() => window.location.reload(), 900);
            } else {
                envoyer.disabled = false;
                erreur.textContent = r.message || "Le message n’a pas été envoyé.";
            }
        });
    }
})();
