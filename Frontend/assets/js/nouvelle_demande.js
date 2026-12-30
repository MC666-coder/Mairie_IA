/* ============================================================
   NOUVELLE DEMANDE (Frontend/nouvelle_demande.php)
   1. Le citoyen décrit sa demande puis clique « Continuer » :
      l'IA propose nature + sujet (Backend/chatbot/proposer_sujet.php).
   2. « C'est bien ça » coche le sujet proposé ; « Choisir moi-même »
      (ou une IA qui ne répond pas) ouvre les tuiles nature → sujet.
   2 bis. Même problème déjà signalé au même endroit : carte
      « Moi aussi » (Backend/chatbot/signalement_connu.php).
   3. Le lieu n'est demandé que pour les sujets qui en ont besoin.
   Récapitulatif en direct à droite. Sans JavaScript, les tuiles et le
   lieu restent affichés. Le serveur revérifie tout
   (traitement_nouvelle_demande.php) : le sujet décide du service.
============================================================ */
(function () {
    "use strict";

    const form = document.getElementById("form-nouvelle-demande");
    if (!form) return;

    const message = form.querySelector("#message");
    const compteur = document.getElementById("compteur-message");
    const manquant = document.getElementById("recap-manquant");
    const bouton = document.getElementById("envoyer-demande");
    const zoneAnalyse = document.getElementById("zone-analyse");
    const analyser = document.getElementById("analyser-demande");
    const etat = document.getElementById("etat-analyse");
    const compris = document.getElementById("compris");
    const comprisTexte = document.getElementById("compris-texte");
    const comprisBoutons = document.getElementById("compris-boutons");
    const comprisValide = document.getElementById("compris-valide");
    const choixManuel = document.getElementById("choix-manuel");
    const zoneLieu = document.getElementById("zone-lieu");
    const lieu = document.getElementById("lieu");
    const aideLieu = document.getElementById("aide-lieu");
    const ligneLieu = form.querySelector('[data-recap-ligne="lieu"]');
    const min = Number(message.getAttribute("minlength")) || 0;
    const max = Number(compteur.dataset.max) || 0;
    const jeton = document.querySelector('meta[name="csrf-token"]')?.content || "";
    const connu = document.getElementById("deja-connu");
    const champMoiAussi = document.getElementById("moi-aussi");
    let proposition = null;
    let cleVerifiee = "";       // sujet + lieu déjà comparés aux signalements ouverts
    let attenteVerif = 0;

    const sujetCoche = () => form.querySelector('input[name="sujet_id"]:checked');

    function vide(element, estVide) {
        element.classList.toggle("text-slate-400", estVide);
        element.classList.toggle("text-slate-800", !estVide);
    }

    function recap(nom, valeur) {
        const cible = form.querySelector('[data-recap="' + nom + '"]');
        cible.textContent = valeur || cible.dataset.vide;
        vide(cible, !valeur);
    }

    /* Tuiles : seulement les sujets de la nature choisie */
    function filtrerSujets(nature) {
        form.querySelectorAll("[data-groupe-nature]").forEach((g) => {
            g.hidden = Boolean(nature) && g.dataset.groupeNature !== nature;
        });
    }

    function ouvrirTuiles(texteEtat) {
        choixManuel.hidden = false;
        const sujet = sujetCoche();
        const nature = sujet ? sujet.dataset.nature : (proposition ? proposition.nature : "");
        const radio = nature && form.querySelector('input[name="nature"][value="' + nature + '"]');
        if (radio) radio.checked = true;
        filtrerSujets(nature);
        if (texteEtat) etat.textContent = texteEtat;
        majTout();
    }

    function majTout() {
        const sujet = sujetCoche();
        const avecLieu = Boolean(sujet && sujet.dataset.lieu === "1");
        // Lieu : affiché et obligatoire seulement si le sujet le demande
        zoneLieu.hidden = !avecLieu;
        ligneLieu.hidden = !avecLieu;
        lieu.required = avecLieu;
        aideLieu.textContent = avecLieu ? "Obligatoire pour ce sujet : l’agent doit savoir où intervenir." : "";

        recap("nature", sujet ? sujet.dataset.natureLibelle : "");
        recap("sujet", sujet ? sujet.dataset.libelle : "");
        recap("service", sujet ? sujet.dataset.service : "");
        recap("lieu", avecLieu ? lieu.value.trim() : "");
        const texte = message.value.trim();
        recap("message", texte);

        const manque = [];
        if (texte.length < min) manque.push("une description d’au moins " + min + " caractères");
        if (!sujet) manque.push("le sujet (cliquez sur « Continuer »)");
        if (avecLieu && lieu.value.trim().length < 3) manque.push("le lieu");
        manquant.hidden = manque.length === 0;
        manquant.textContent = manque.length ? "Il manque encore : " + manque.join(", ") + "." : "";

        const longueur = message.value.length;
        compteur.textContent = longueur + " / " + max;
        compteur.classList.toggle("text-amber-600", longueur > max * 0.9);
        planifierVerification();
    }

    /* 1. Proposition de l'IA */
    async function proposer() {
        const texte = message.value.trim();
        if (texte.length < min) {
            etat.textContent = "Décrivez votre demande en " + min + " caractères au moins.";
            message.focus();
            return;
        }
        analyser.disabled = true;
        analyser.querySelector("span").textContent = "Nous lisons votre demande…";
        etat.textContent = "";
        let donnees = null;
        let statut = 0;
        try {
            const reponse = await fetch("../Backend/chatbot/proposer_sujet.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": jeton, "X-Requested-With": "XMLHttpRequest" },
                body: JSON.stringify({ description: texte, service_prefere: Number(analyser.dataset.servicePrefere || 0) })
            });
            statut = reponse.status;
            donnees = await reponse.json();
        } catch (e) {
            donnees = null;
        }
        analyser.disabled = false;
        analyser.querySelector("span").textContent = "Relancer la proposition";

        if (statut === 401) {
            etat.textContent = (donnees && donnees.error) || "Votre session a expiré. Reconnectez-vous.";
            return;
        }
        if (!donnees || !donnees.sujet) {
            proposition = null;
            compris.hidden = true;
            ouvrirTuiles((donnees && donnees.error) || "Choisissez le sujet qui correspond le mieux dans la liste ci-dessous.");
            return;
        }
        proposition = donnees.sujet;
        comprisTexte.textContent = proposition.nature_libelle + " · " + proposition.libelle + " · service " + proposition.service;
        compris.hidden = false;
        comprisBoutons.hidden = false;
        comprisValide.hidden = true;
        choixManuel.hidden = true;
        document.getElementById("compris-oui").focus();
    }

    analyser.addEventListener("click", proposer);
    document.getElementById("choisir-directement").addEventListener("click", () => ouvrirTuiles(""));

    /* 2. Le citoyen valide ou choisit lui-même */
    document.getElementById("compris-oui").addEventListener("click", () => {
        const radio = proposition && form.querySelector('input[name="sujet_id"][value="' + Number(proposition.id) + '"]');
        if (!radio) {
            ouvrirTuiles("Choisissez le sujet dans la liste ci-dessous.");
            return;
        }
        radio.checked = true;
        if (proposition.avec_lieu && proposition.lieu && !lieu.value.trim()) {
            lieu.value = proposition.lieu;
        }
        comprisBoutons.hidden = true;
        comprisValide.hidden = false;
        majTout();
        if (proposition.avec_lieu) {
            if (proposition.lieu) aideLieu.textContent = "Repris de votre description : vérifiez-le.";
            lieu.focus();
        } else {
            bouton.focus();
        }
    });
    document.getElementById("compris-non").addEventListener("click", () => {
        compris.hidden = true;
        ouvrirTuiles("Choisissez ce qui correspond le mieux.");
    });
    document.getElementById("compris-modifier").addEventListener("click", () => ouvrirTuiles(""));

    /* 2 bis. Ce problème est-il déjà signalé ? */
    function cleSignalement() {
        const sujet = sujetCoche();
        const ou = lieu.value.trim();
        return sujet && sujet.dataset.nature === "signalement" && sujet.dataset.lieu === "1" && ou.length >= 3
            ? sujet.value + "|" + ou.toLowerCase() : "";
    }

    function planifierVerification() {
        if (cleSignalement() !== cleVerifiee) {
            connu.hidden = true;      // la carte parlait d'un autre sujet ou d'un autre lieu
            cleVerifiee = "";         // retour au premier lieu : on revérifie
        }
        clearTimeout(attenteVerif);
        attenteVerif = setTimeout(verifierConnu, 700);
    }

    /* Renvoie true si une carte vient d'être affichée. Panne ou refus : l'envoi normal reste possible. */
    async function verifierConnu() {
        clearTimeout(attenteVerif);
        const cle = cleSignalement();
        if (!cle || cle === cleVerifiee) return false;
        cleVerifiee = cle;
        connu.hidden = true;
        let c = null;
        try {
            const reponse = await fetch("../Backend/chatbot/signalement_connu.php", {
                method: "POST",
                headers: { "Content-Type": "application/json", "X-CSRF-Token": jeton, "X-Requested-With": "XMLHttpRequest" },
                body: JSON.stringify({ sujet_id: Number(sujetCoche().value), lieu: lieu.value.trim(), description: message.value.trim() }),
                signal: AbortSignal.timeout(5000)
            });
            c = (await reponse.json()).connu || null;
        } catch (e) { /* pas de carte */ }
        if (!c || cle !== cleSignalement()) return false;

        const aMoi = Number.isInteger(c.ma_demande);
        document.getElementById("connu-titre").textContent =
            (aMoi ? "Vous l’avez déjà signalé : " : "Déjà signalé : ") + c.probleme + ", " + c.lieu;
        document.getElementById("connu-infos").textContent = "Service " + c.service + " · signalé " + c.quand;
        const etape = connu.querySelector('[data-etape="charge"]');
        etape.classList.toggle("border-green-600", c.en_charge);
        etape.classList.toggle("text-green-800", c.en_charge);
        etape.classList.toggle("font-semibold", c.en_charge);
        etape.classList.toggle("border-slate-300", !c.en_charge);
        etape.classList.toggle("text-slate-600", !c.en_charge);
        document.getElementById("connu-moi-aussi").hidden = aMoi;
        const lien = document.getElementById("connu-ma-demande");
        lien.hidden = !aMoi;
        if (aMoi) lien.href = "details_demande.php?id=" + c.ma_demande;
        document.getElementById("connu-aide").textContent = aMoi
            ? "Vous pouvez y ajouter un message plutôt que d’envoyer une nouvelle demande."
            : "« Moi aussi » envoie votre demande, reliée à ce problème : vous serez prévenu quand il sera réglé.";
        connu.hidden = false;
        return true;
    }

    document.getElementById("connu-moi-aussi").addEventListener("click", () => {
        champMoiAussi.value = "1";
        form.requestSubmit();
        // Champ manquant : le navigateur a bloqué l'envoi
        if (!bouton.disabled) champMoiAussi.value = "";
    });
    document.getElementById("connu-autre").addEventListener("click", () => {
        connu.hidden = true;
        etat.textContent = "";
        bouton.focus();
    });

    form.querySelectorAll('input[name="nature"]').forEach((r) => r.addEventListener("change", () => {
        filtrerSujets(r.value);
        const sujet = sujetCoche();
        if (sujet && sujet.dataset.nature !== r.value) sujet.checked = false;
        majTout();
    }));
    form.addEventListener("change", majTout);
    message.addEventListener("input", majTout);
    lieu.addEventListener("input", majTout);

    /* Envoi : un sujet est obligatoire (les tuiles peuvent être masquées) */
    form.addEventListener("submit", (e) => {
        if (sujetCoche() && cleSignalement() && cleSignalement() !== cleVerifiee) {
            // Envoi très rapide : on compare d'abord aux signalements ouverts, une seule fois
            e.preventDefault();
            bouton.disabled = true;
            verifierConnu().then((affichee) => {
                bouton.disabled = false;
                if (affichee) {
                    connu.focus();
                } else {
                    form.requestSubmit();
                }
            });
            return;
        }
        if (!sujetCoche()) {
            e.preventDefault();
            if (message.value.trim().length >= min && !proposition) {
                proposer();
            } else {
                ouvrirTuiles("Choisissez le sujet de votre demande avant de l’envoyer.");
            }
            return;
        }
        bouton.disabled = true;
        bouton.lastChild.textContent = " Envoi en cours…";
    });

    /* Message écrit à l'assistant quand l'IA ne répondait pas (chatbot.js) :
       repris une seule fois dans cet onglet, le citoyen le relit avant d'envoyer */
    try {
        const brouillon = sessionStorage.getItem("mairie_demande_brouillon");
        sessionStorage.removeItem("mairie_demande_brouillon");
        if (brouillon && !message.value.trim()) {
            message.value = brouillon.slice(0, max || 2000);
            etat.textContent = "Votre message à l’assistant a été repris : vérifiez-le, puis cliquez sur « Continuer ».";
        }
    } catch (e) { /* stockage indisponible : formulaire vide */ }

    /* Départ : avec JavaScript, on commence par la description */
    zoneAnalyse.hidden = false;
    if (sujetCoche()) {
        ouvrirTuiles("");            // retour après une erreur : le choix est gardé
    } else {
        choixManuel.hidden = true;
    }
    majTout();
})();
