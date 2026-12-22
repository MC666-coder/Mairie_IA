/* =========================================================
   « Proposer une réponse » (page d'une demande, agent assigné)
   ---------------------------------------------------------
   L'agent choisit le type de réponse ; le serveur
   (proposer_reponse_citoyen.php) donne à l'IA les vrais délais du
   service et vérifie la proposition. Le texte REMPLIT la zone
   « Votre message au citoyen », surlignée en violet : rien n'est
   envoyé, l'agent relit puis clique lui-même sur « Envoyer ».
   Tout est inséré en texte brut (value / textContent).
   ========================================================= */
(function () {
    "use strict";

    const bloc = document.getElementById("reponse-ia");
    const zone = document.getElementById("message-agent");
    if (!bloc || !zone) {
        return;
    }
    const bouton = document.getElementById("bouton-reponse-ia");
    const resultat = document.getElementById("resultat-reponse-ia");
    const libelle = bouton.querySelector("span");
    const SURLIGNAGE = ["ring-2", "ring-violet-300", "bg-violet-50"];

    function afficher(texte, erreur, points) {
        const boite = document.createElement("div");
        boite.className = "rounded-xl p-2.5 " + (erreur ? "bg-red-50 text-red-700" : "bg-white text-encre-700 ring-1 ring-violet-600/15");
        const p = document.createElement("p");
        p.textContent = texte;
        boite.appendChild(p);
        if (points && points.length) {
            const titre = document.createElement("p");
            titre.className = "mt-1.5 font-semibold text-amber-800";
            titre.textContent = "À vérifier avant l’envoi :";
            const liste = document.createElement("ul");
            liste.className = "mt-0.5 list-disc pl-5 text-amber-900";
            points.forEach((point) => {
                const li = document.createElement("li");
                li.textContent = point;
                liste.appendChild(li);
            });
            boite.append(titre, liste);
        }
        resultat.replaceChildren(boite);
    }

    bouton.addEventListener("click", async () => {
        const ton = bloc.querySelector('input[name="ton-reponse-ia"]:checked')?.value || "prise_en_charge";
        if (zone.value.trim() !== "" && !window.confirm("Votre message en cours sera remplacé par la proposition de l’IA. Continuer ?")) {
            return;
        }
        bouton.disabled = true;
        libelle.textContent = "Rédaction…";
        resultat.replaceChildren();

        let donnees = null;
        let statut = 0;
        try {
            const reponse = await fetch("../Backend/Agent_API/proposer_reponse_citoyen.php", {
                method: "POST",
                credentials: "same-origin",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": bloc.dataset.csrf,
                    "X-Requested-With": "XMLHttpRequest"
                },
                body: JSON.stringify({ demande_id: Number(bloc.dataset.demandeId), ton })
            });
            statut = reponse.status;
            donnees = await reponse.json();
        } catch (e) {
            donnees = null;
        }
        bouton.disabled = false;
        libelle.textContent = "Proposer une réponse";

        if (!donnees || statut !== 200 || typeof donnees.message !== "string") {
            afficher((donnees && (donnees.error || donnees.message)) || "L’IA n’a pas pu proposer de réponse. Réessayez.", true);
            return;
        }
        zone.value = donnees.message;
        zone.dispatchEvent(new Event("input", { bubbles: true }));
        zone.classList.add(...SURLIGNAGE);
        zone.addEventListener("input", () => zone.classList.remove(...SURLIGNAGE), { once: true });
        zone.style.height = "auto";
        zone.style.height = Math.min(zone.scrollHeight + 4, 360) + "px";
        zone.focus();
        afficher("Message proposé dans la zone ci-dessous (en violet) : relisez-le, complétez les [à compléter], puis envoyez-le vous-même.",
            false, Array.isArray(donnees.a_verifier) ? donnees.a_verifier : []);
    });
})();
