/* =========================================================
   Tableau de bord citoyen : mise à jour automatique (AJAX)
   ---------------------------------------------------------
   Rafraîchit les statistiques et la liste des demandes sans recharger
   la page :
   - immédiatement quand le chatbot confirme une demande
     (événement « demande:creee ») ;
   - toutes les 30 secondes tant que l'onglet est visible, pour voir les
     changements faits par les agents (statut, service...) ;
   - au retour sur l'onglet.
   Le serveur ne renvoie le HTML (déjà échappé) que si les données ont
   changé : rien n'est redessiné inutilement.
   ========================================================= */
document.addEventListener("DOMContentLoaded", () => {

    const stats = document.getElementById("stats-citoyen");
    const liste = document.getElementById("liste-demandes");
    const annonce = document.getElementById("annonce-tableau");
    const blocNotifications = document.getElementById("notifications");
    if (!stats || !liste) {
        return;
    }

    const URL_TABLEAU = "../Backend/citoyen/tableau_de_bord.php";
    const INTERVALLE_MS = 30000;
    let enCours = false;
    let minuterie = null;

    async function rafraichir() {
        if (enCours) {
            return;                       // pas deux requêtes en même temps
        }
        enCours = true;
        try {
            const signature = liste.dataset.signature || "";
            const res = await fetch(`${URL_TABLEAU}?signature=${encodeURIComponent(signature)}`, {
                headers: { "Accept": "application/json" },
                credentials: "same-origin",
                cache: "no-store"
            });

            if (res.status === 401) {     // session expirée : retour à la connexion avec un message
                arreter();
                window.location.href = "connexion_citoyen.php?session=expiree&retour=Portail_citoyen.php";
                annoncer("Votre session a expiré. Rechargez la page pour vous reconnecter.");
                return;
            }
            if (!res.ok) {
                return;                   // erreur passagère : prochain essai plus tard
            }

            const data = await res.json();
            if (!data.modifie) {
                return;
            }

            const anciensIds = idsAffiches();
            stats.innerHTML = data.stats;         // HTML échappé côté serveur
            liste.innerHTML = data.demandes;
            afficherNotifications(data.notifications, data.non_lues);
            liste.dataset.signature = data.signature;

            // Mise en évidence des demandes apparues depuis le dernier affichage
            const nouvelles = (data.ids || []).filter(id => !anciensIds.has(id));
            nouvelles.forEach(id => {
                liste.querySelector(`.carte-demande[data-id="${id}"]`)?.classList.add("carte-nouvelle");
            });
            annoncer(nouvelles.length
                ? `${nouvelles.length} nouvelle(s) demande(s) dans votre tableau de bord.`
                : "Votre tableau de bord a été mis à jour.");
        } catch (e) {
            // réseau indisponible : on réessaiera au prochain cycle
        } finally {
            enCours = false;
        }
    }

    /* Notifications : bloc du tableau de bord + compteur de la cloche (HTML échappé côté serveur) */
    function afficherNotifications(html, nonLues) {
        if (blocNotifications && typeof html === "string") {
            blocNotifications.innerHTML = html;
            blocNotifications.hidden = html === "";
        }
        const compteur = document.getElementById("compteur-notifications");
        const cloche = document.getElementById("cloche-notifications");
        if (compteur && typeof nonLues === "number") {
            compteur.textContent = nonLues > 9 ? "9+" : String(nonLues);
            compteur.hidden = nonLues === 0;
            const libelle = nonLues > 1 ? `${nonLues} notifications non lues` : (nonLues === 1 ? "1 notification non lue" : "Notifications");
            cloche?.setAttribute("aria-label", libelle);
            cloche?.setAttribute("title", libelle);
        }
    }

    // « Tout marquer comme lu » (le bouton est redessiné avec le bloc : délégation)
    blocNotifications?.addEventListener("click", async (e) => {
        const bouton = e.target.closest("#tout-lu");
        if (!bouton) return;
        bouton.disabled = true;
        try {
            const res = await fetch("../Backend/citoyen/notifications.php", {
                method: "POST",
                headers: {
                    "Accept": "application/json",
                    "X-CSRF-Token": document.querySelector('meta[name="csrf-token"]')?.content || ""
                },
                credentials: "same-origin"
            });
            const data = await res.json();
            if (res.ok && data.succes) {
                afficherNotifications(data.notifications, data.non_lues);
                annoncer("Toutes les notifications sont marquées comme lues.");
            } else {
                bouton.disabled = false;
            }
        } catch (err) {
            bouton.disabled = false;
        }
    });

    function idsAffiches() {
        return new Set([...liste.querySelectorAll(".carte-demande[data-id]")].map(c => Number(c.dataset.id)));
    }

    function annoncer(texte) {
        if (annonce) {
            annonce.textContent = texte;
        }
    }

    function demarrer() {
        if (!minuterie) {
            minuterie = setInterval(rafraichir, INTERVALLE_MS);
        }
    }

    function arreter() {
        clearInterval(minuterie);
        minuterie = null;
    }

    // Une demande vient d'être confirmée dans le chatbot
    document.addEventListener("demande:creee", rafraichir);

    // Pas de requêtes quand l'onglet est caché ; mise à jour au retour
    document.addEventListener("visibilitychange", () => {
        if (document.hidden) {
            arreter();
        } else {
            rafraichir();
            demarrer();
        }
    });

    demarrer();
});
