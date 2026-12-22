/* =========================================================
   Vérification avant clôture (page d'une demande)
   ---------------------------------------------------------
   Appelée par demande.js quand le responsable choisit « Clôturée ».
   1. update_statut.php renvoie la liste de contrôle (409) : on
      l'affiche dans la fenêtre ;
   2. « Vérifier aussi avec l'IA » (facultatif) : verifier_cloture_ia.php ;
   3. « Clôturer » renvoie la demande avec confirme=1 et, si un point
      est en rouge, la justification (obligatoire, gardée en note).
   Le serveur refait tous les contrôles : cette fenêtre ne fait que
   les montrer. Tout est inséré en texte brut (textContent).
   ========================================================= */
(function () {
    "use strict";

    const dialog = document.getElementById("dialog-cloture");
    if (!dialog || typeof dialog.showModal !== "function") {
        return;
    }
    const liste = document.getElementById("controles-cloture");
    const boutonIA = document.getElementById("bouton-ia-cloture");
    const resultatIA = document.getElementById("resultat-ia-cloture");
    const zoneJustif = document.getElementById("zone-justification-cloture");
    const justif = document.getElementById("justification-cloture");
    const erreur = document.getElementById("erreur-cloture");
    const confirmer = document.getElementById("confirmer-cloture");
    let demandeId = null;
    let quandFini = null;
    let problemes = 0;
    const zoneGroupe = document.getElementById("zone-groupe-cloture");
    const caseGroupe = document.getElementById("groupe-cloture");
    const listeGroupe = document.getElementById("liste-groupe-cloture");
    let statutAvant = "";
    let cloturee = false;

    // Fenêtre fermée sans clôturer : la liste « Statut » revient au statut actuel
    dialog.addEventListener("close", () => {
        const select = document.getElementById("statut");
        if (!cloturee && select && statutAvant) select.value = statutAvant;
    });

    function entetes() {
        return typeof enTetesSecurite === "function" ? enTetesSecurite()
            : { "X-CSRF-Token": document.querySelector('meta[name="csrf-token"]')?.content || "", "X-Requested-With": "XMLHttpRequest" };
    }

    async function envoyer(confirme) {
        const donnees = new FormData();
        donnees.append("statut", "cloturee");
        // Signalements regroupés : le serveur ajoute leurs contrôles et les clôture aussi
        donnees.append("groupe", caseGroupe && caseGroupe.checked ? "1" : "0");
        if (confirme) {
            donnees.append("confirme", "1");
            donnees.append("justification", justif.value.trim());
        }
        const reponse = await fetch(`../Backend/ajax/update_statut.php?id=${encodeURIComponent(demandeId)}`, {
            method: "POST", headers: entetes(), body: donnees
        });
        return reponse.json();
    }

    function afficherGroupe(ids) {
        if (!zoneGroupe) return;
        const groupe = Array.isArray(ids) ? ids : [];
        zoneGroupe.hidden = groupe.length === 0;
        listeGroupe.textContent = groupe.map((id) => "DEM-" + Number(id)).join(", ");
    }

    // Cocher / décocher : la liste de contrôle est redemandée au serveur
    caseGroupe?.addEventListener("change", async () => {
        try {
            const donnees = await envoyer(false);
            if (donnees.verification) afficherControles(donnees.controles);
        } catch (e) { /* la liste affichée reste valable : le serveur revérifie à la clôture */ }
    });

    function afficherControles(controles) {
        liste.replaceChildren();
        problemes = 0;
        (Array.isArray(controles) ? controles : []).forEach((c) => {
            const li = document.createElement("li");
            li.className = "flex items-start gap-2 " + (c.ok ? "text-marque-700" : "font-medium text-red-700");
            const signe = document.createElement("span");
            signe.setAttribute("aria-hidden", "true");
            signe.className = "w-4 shrink-0 text-center font-bold";
            signe.textContent = c.ok ? "✓" : "✗";
            const texte = document.createElement("span");
            texte.textContent = (c.ok ? "" : "À revoir : ") + c.texte;
            li.append(signe, texte);
            liste.appendChild(li);
            if (!c.ok) problemes++;
        });
        zoneJustif.hidden = problemes === 0;
        confirmer.textContent = problemes ? "Clôturer avec cette note" : "Clôturer";
        confirmer.className = "cursor-pointer rounded-xl px-4 py-2 text-sm font-semibold text-white "
            + (problemes ? "bg-red-600 hover:bg-red-700" : "bg-marque-600 hover:bg-marque-700");
    }

    window.verifierAvantCloture = async function (id, rappel) {
        demandeId = id;
        quandFini = rappel;
        cloturee = false;
        statutAvant = (document.querySelector(".statut")?.className.match(/statut-([a-z_]+)/) || [])[1] || "";
        justif.value = "";
        erreur.textContent = "";
        resultatIA.replaceChildren();
        if (caseGroupe) caseGroupe.checked = true;
        let donnees;
        try {
            donnees = await envoyer(false);
        } catch (e) {
            window.showError?.("Erreur réseau ou serveur.");
            return;
        }
        if (donnees.success) {          // (ne devrait pas arriver : le serveur demande toujours la vérification)
            quandFini?.(donnees);
            return;
        }
        if (!donnees.verification) {
            window.showError?.(donnees.message || "La clôture a été refusée.");
            return;
        }
        afficherGroupe(donnees.regroupees);
        afficherControles(donnees.controles);
        dialog.showModal();
        (problemes ? justif : confirmer).focus();
    };

    document.getElementById("annuler-cloture").addEventListener("click", () => dialog.close());

    confirmer.addEventListener("click", async () => {
        erreur.textContent = "";
        if (problemes && justif.value.trim().length < 10) {
            erreur.textContent = "Expliquez pourquoi vous clôturez quand même (10 caractères au moins).";
            justif.focus();
            return;
        }
        confirmer.disabled = true;
        let donnees;
        try {
            donnees = await envoyer(true);
        } catch (e) {
            donnees = { success: false, message: "Erreur réseau ou serveur." };
        }
        confirmer.disabled = false;
        if (donnees.success) {
            cloturee = true;
            dialog.close();
            window.showSuccess?.(donnees.message || "Demande clôturée.");
            quandFini?.(donnees);
            return;
        }
        if (donnees.verification) {
            afficherControles(donnees.controles);   // le dossier a pu changer entre-temps
        }
        erreur.textContent = donnees.message || "La clôture a été refusée.";
    });

    boutonIA.addEventListener("click", async () => {
        const libelle = boutonIA.querySelector("span");
        boutonIA.disabled = true;
        libelle.textContent = "Vérification…";
        let donnees = null;
        let statut = 0;
        try {
            const reponse = await fetch("../Backend/Agent_API/verifier_cloture_ia.php", {
                method: "POST",
                headers: { ...entetes(), "Content-Type": "application/json" },
                body: JSON.stringify({ demande_id: Number(demandeId) })
            });
            statut = reponse.status;
            donnees = await reponse.json();
        } catch (e) {
            donnees = null;
        }
        boutonIA.disabled = false;
        libelle.textContent = "Vérifier aussi avec l’IA (facultatif)";

        const boite = document.createElement("div");
        if (!donnees || statut !== 200 || !donnees.repondu) {
            boite.className = "rounded-xl bg-red-50 p-2.5 text-red-700";
            boite.textContent = (donnees && donnees.error) || "L’IA n’a pas pu vérifier le dossier.";
            resultatIA.replaceChildren(boite);
            return;
        }
        const verdicts = { oui: "Oui, le citoyen a eu sa réponse.", en_partie: "En partie.", non: "Non, la réponse manque." };
        boite.className = "rounded-xl p-2.5 ring-1 " + (donnees.repondu === "oui"
            ? "bg-marque-50 text-marque-900 ring-marque-600/20" : "bg-violet-50 text-violet-950 ring-violet-600/20");
        const titre = document.createElement("p");
        titre.className = "font-semibold";
        titre.textContent = "Avis de l’IA : " + verdicts[donnees.repondu];
        const explication = document.createElement("p");
        explication.textContent = donnees.explication;
        boite.append(titre, explication);
        if (donnees.suggestion) {
            const suggestion = document.createElement("p");
            suggestion.className = "mt-1";
            suggestion.textContent = "Suggestion : " + donnees.suggestion;
            boite.appendChild(suggestion);
        }
        const note = document.createElement("p");
        note.className = "mt-1 text-xs opacity-75";
        note.textContent = "L’IA peut se tromper : c’est vous qui décidez.";
        boite.appendChild(note);
        resultatIA.replaceChildren(boite);
    });
})();
