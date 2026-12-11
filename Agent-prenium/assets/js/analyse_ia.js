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

    /* -------------------------------------------------------
       « À appliquer en un clic » (modèle 1) : un bouton par action,
       confirmation « avant → après » juste en dessous. Chaque action
       passe par le traitement HABITUEL du portail (droits, jeton CSRF,
       historique, notification au citoyen) avec origine=ia.
       ------------------------------------------------------- */
    function fermerConfirmations(sauf) {
        zone.querySelectorAll("[data-confirmation]").forEach(c => {
            if (c !== sauf) { c.hidden = true; }
        });
    }

    function resultat(ligne, texte, erreur) {
        const p = ligne.querySelector("[data-resultat-action]");
        p.className = "mt-2 text-xs font-semibold " + (erreur ? "text-red-700" : "text-emerald-700");
        p.textContent = texte;
    }

    function insererMessage(ligne) {
        const champ = document.getElementById("message-agent");
        if (!champ) {
            resultat(ligne, "Zone « Votre message au citoyen » introuvable : seul l’agent assigné peut écrire au citoyen.", true);
            return;
        }
        champ.value = ligne.querySelector("[data-texte-action]").textContent;
        champ.dispatchEvent(new Event("input", { bubbles: true }));
        champ.scrollIntoView({ behavior: "smooth", block: "center" });
        champ.focus();
        resultat(ligne, "Message inséré : relisez-le, puis cliquez sur « Envoyer au citoyen ».", false);
    }

    /* Liste des boutons recalculée par le serveur (sans appel à l'IA) :
       appelée ici et par demande.js après un changement dans « Traitement ». */
    async function rafraichirActionsIA() {
        const actuel = document.getElementById("actions-ia");
        if (!actuel) {
            return; // pas encore de fiche
        }
        try {
            const reponse = await fetch("../Backend/Agent_API/actions_analyse_ia.php?demande_id=" + encodeURIComponent(zone.dataset.demandeId), {
                headers: { "X-Requested-With": "XMLHttpRequest" },
            });
            const data = await reponse.json();
            if (reponse.ok && typeof data.html === "string") {
                actuel.outerHTML = data.html; // HTML construit et échappé par le serveur (htmlActionsIA)
            }
        } catch (e) {
            // liste laissée telle quelle : elle sera juste au prochain affichage
        }
    }
    window.rafraichirActionsIA = rafraichirActionsIA;

    /* Met à jour la page comme le font les formulaires de « Traitement » */
    function reporterSurLaPage(cle, champs) {
        if (cle === "statut") {
            const liste = document.getElementById("statut");
            if (liste) { liste.value = champs.statut; }
            const choix = liste && liste.value === champs.statut ? liste.selectedOptions[0] : null;
            const badge = document.querySelector(".statut");
            if (badge) {
                badge.className = "statut statut-" + champs.statut;
                badge.textContent = choix ? choix.textContent.trim() : champs.statut;
            }
        } else if (cle === "priorite") {
            const liste = document.getElementById("priorite");
            if (liste) { liste.value = champs.priorite; }
            const choix = liste ? liste.selectedOptions[0] : null;
            const badge = document.getElementById("badge-priorite");
            if (badge) {
                const span = document.createElement("span");
                span.className = choix ? (choix.dataset.classe || "") : "";
                span.textContent = "Priorité " + (choix ? choix.textContent.trim().toLowerCase() : champs.priorite);
                badge.replaceChildren(span);
            }
        }
        if (typeof window.rafraichirHistoriqueNotes === "function") {
            window.rafraichirHistoriqueNotes(); // historique et notes internes
        }
    }

    async function appliquer(ligne, bouton) {
        const donnees = new FormData();
        const champs = JSON.parse(ligne.dataset.champs || "{}");
        // Texte modifiable (note interne) : on envoie la version corrigée par l'agent
        const modifiable = ligne.querySelector("[data-texte-modifiable]");
        if (modifiable) {
            const texte = modifiable.value.trim();
            if (texte === "") {
                resultat(ligne, "Le texte ne peut pas être vide.", true);
                return;
            }
            champs[modifiable.dataset.texteModifiable] = texte;
        }
        Object.keys(champs).forEach(cle => donnees.append(cle, champs[cle]));
        donnees.append("origine", "ia"); // historique : « proposé par l'IA, validé par l'agent »
        bouton.disabled = true;
        try {
            const reponse = await fetch(ligne.dataset.url, {
                method: "POST",
                headers: { "X-CSRF-Token": meta ? meta.content : "", "X-Requested-With": "XMLHttpRequest" },
                body: donnees,
            });
            const data = await reponse.json().catch(() => ({}));
            if (!reponse.ok || data.success === false) {
                resultat(ligne, data.message || data.error || "L’action n’a pas pu être appliquée.", true);
                bouton.disabled = false;
                return;
            }
            // Réorientée : l'agent peut ne plus voir la demande → retour à la liste
            if (ligne.dataset.actionIa === "reorienter") {
                resultat(ligne, "Appliqué. Retour à la liste des demandes…", false);
                setTimeout(() => {
                    window.location.href = "gestion_demandes.php?reorientee=" + encodeURIComponent(zone.dataset.demandeId);
                }, 900);
                return;
            }
            // Sans rechargement : la page et la liste des boutons suivent en direct
            resultat(ligne, "Appliqué.", false);
            reporterSurLaPage(ligne.dataset.actionIa, champs);
            setTimeout(rafraichirActionsIA, 1200);
        } catch (e) {
            resultat(ligne, "Connexion impossible avec le serveur. Réessayez.", true);
            bouton.disabled = false;
        }
    }

    document.addEventListener("click", function (ev) {
        const bouton = ev.target.closest("[data-analyser-demande]");
        if (bouton) {
            ev.preventDefault();
            analyser(bouton);
            return;
        }
        const ligne = ev.target.closest("[data-action-ia]");
        if (!ligne || !zone.contains(ligne)) {
            return;
        }
        const confirmation = ligne.querySelector("[data-confirmation]");
        if (ev.target.closest("[data-ouvrir-action]")) {
            fermerConfirmations(confirmation);
            confirmation.hidden = !confirmation.hidden;
        } else if (ev.target.closest("[data-annuler-action]")) {
            confirmation.hidden = true;
        } else if (ev.target.closest("[data-confirmer-action]")) {
            if (ligne.dataset.actionIa === "message") {
                insererMessage(ligne);
            } else {
                appliquer(ligne, ev.target.closest("[data-confirmer-action]"));
            }
        }
    });
})();
