/* =========================================================
   Bouton « Analyser cette demande » (gestion_demande.php)
   ---------------------------------------------------------
   Envoie seulement le NUMÉRO de la demande : c'est le serveur
   (Backend/Agent_API/analyser_demande.php) qui prépare le dossier
   masqué, appelle l'IA, vérifie et garde la fiche, puis renvoie
   son HTML déjà échappé côté serveur.
   ========================================================= */
(function () {
    "use strict";

    const zone = document.getElementById("zone-analyse-ia");
    if (!zone) {
        return;
    }
    const meta = document.querySelector('meta[name="csrf-token"]');

    function message(texte, erreur) {
        const p = document.createElement("p");
        p.className = "mt-4 rounded-xl p-3 text-sm " + (erreur ? "bg-red-50 text-red-700" : "bg-violet-50 text-violet-700");
        p.textContent = texte; // texte brut : jamais de HTML venant de la réponse
        zone.replaceChildren(p);
    }

    async function analyser(bouton) {
        const boutons = document.querySelectorAll("[data-analyser-demande]");
        boutons.forEach(b => { b.disabled = true; });
        const ancienneFiche = zone.innerHTML;
        message("Analyse en cours… (quelques secondes)", false);

        try {
            const reponse = await fetch("../Backend/Agent_API/analyser_demande.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": meta ? meta.content : "",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify({ demande_id: Number(zone.dataset.demandeId) }),
            });
            const data = await reponse.json().catch(() => ({}));
            if (!reponse.ok || typeof data.html !== "string") {
                message(data.error || data.message || "L’analyse n’a pas abouti. Réessayez.", true);
                if (ancienneFiche.trim() !== "") {
                    setTimeout(() => { zone.innerHTML = ancienneFiche; }, 4000);
                }
                return;
            }
            zone.innerHTML = data.html; // HTML construit et échappé par le serveur (htmlAnalyseIA)
            // Le bouton de l'en-tête disparaît : « Relancer l’analyse » est dans la fiche
            const entete = document.querySelector("#titre-message")?.parentElement?.querySelector("[data-analyser-demande]");
            entete?.remove();
            if (data.statut === "analyse_ia") {
                const badge = document.querySelector(".statut");
                if (badge) {
                    badge.className = "statut statut-analyse_ia";
                    badge.textContent = "Analysée IA";
                }
                const liste = document.getElementById("statut");
                if (liste && liste.querySelector('option[value="analyse_ia"]')) {
                    liste.value = "analyse_ia";
                }
            }
        } catch (e) {
            message("Connexion impossible avec le serveur. Réessayez.", true);
        } finally {
            document.querySelectorAll("[data-analyser-demande]").forEach(b => { b.disabled = false; });
        }
    }

    document.addEventListener("click", function (ev) {
        const bouton = ev.target.closest("[data-analyser-demande]");
        if (bouton) {
            ev.preventDefault();
            analyser(bouton);
        }
    });
})();
