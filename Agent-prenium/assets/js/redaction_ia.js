/* =========================================================
   Aide à la rédaction (actualité, newsletter) : modèle 2
   ---------------------------------------------------------
   La proposition de l'IA s'affiche dans le panneau ; un champ du
   formulaire ne change QUE si l'agent clique sur « Utiliser »
   (et « Annuler » remet son texte d'avant). Tout est inséré en
   texte brut (textContent / value), jamais en HTML.
   ========================================================= */
(function () {
    "use strict";

    const panneau = document.getElementById("redaction-ia");
    if (!panneau) {
        return;
    }
    const resultat = document.getElementById("resultat-redaction-ia");
    const cibles = JSON.parse(panneau.dataset.cibles || "{}");
    const LIBELLES = { titre: "Titre", resume: "Résumé", objet: "Objet", texte: "Texte" };

    function info(texte, erreur) {
        const p = document.createElement("p");
        p.className = "rounded-xl p-3 text-sm " + (erreur ? "bg-red-50 text-red-700" : "bg-violet-50 text-violet-700");
        p.textContent = texte;
        resultat.replaceChildren(p);
    }

    function bouton(texte, principal) {
        const b = document.createElement("button");
        b.type = "button";
        b.textContent = texte;
        b.className = "shrink-0 cursor-pointer rounded-lg px-3 py-1 text-xs font-semibold " + (principal
            ? "bg-violet-600 text-white hover:bg-violet-700"
            : "bg-white text-violet-700 ring-1 ring-violet-600/30 hover:bg-violet-50");
        return b;
    }

    /* « Utiliser » remplit le champ ; le même bouton devient « Annuler » */
    function utiliser(cle, valeur, b) {
        const champ = document.getElementById(cibles[cle]);
        if (!champ) {
            return;
        }
        if (b.dataset.avant !== undefined) {            // Annuler
            champ.value = b.dataset.avant;
            delete b.dataset.avant;
            b.textContent = "Utiliser";
        } else {
            b.dataset.avant = champ.value;
            champ.value = valeur;
            b.textContent = "Annuler";
            champ.classList.add("ring-2", "ring-violet-400");
            setTimeout(() => champ.classList.remove("ring-2", "ring-violet-400"), 1500);
        }
        champ.dispatchEvent(new Event("input", { bubbles: true }));
    }

    function afficher(proposition, titre) {
        const bloc = document.createElement("div");
        bloc.className = "rounded-xl bg-violet-50 p-3 ring-1 ring-violet-600/10";
        const t = document.createElement("p");
        t.className = "text-xs font-bold uppercase tracking-wider text-violet-700";
        t.textContent = titre;
        bloc.appendChild(t);

        const boutons = [];
        Object.keys(proposition).forEach(cle => {
            if (!cibles[cle]) {
                return;
            }
            const ligne = document.createElement("div");
            ligne.className = "mt-2 border-t border-violet-600/10 pt-2";
            const entete = document.createElement("div");
            entete.className = "flex items-center justify-between gap-2";
            const nom = document.createElement("span");
            nom.className = "text-xs font-semibold text-violet-800";
            nom.textContent = LIBELLES[cle] || cle;
            const b = bouton("Utiliser", false);
            b.addEventListener("click", () => utiliser(cle, proposition[cle], b));
            boutons.push(b);
            entete.append(nom, b);
            const texte = document.createElement("p");
            texte.className = "mt-1 whitespace-pre-line text-sm text-encre-800";
            texte.textContent = proposition[cle];
            ligne.append(entete, texte);
            bloc.appendChild(ligne);
        });

        if (boutons.length > 1) {
            const tout = bouton("Tout utiliser", true);
            tout.classList.add("mt-3");
            tout.addEventListener("click", () => boutons.forEach(b => { if (b.dataset.avant === undefined) { b.click(); } }));
            bloc.appendChild(tout);
        }
        const rappel = document.createElement("p");
        rappel.className = "mt-2 text-xs text-encre-500";
        rappel.textContent = "Proposition à relire : rien n’est enregistré tant que vous n’avez pas cliqué sur « Enregistrer » ou « Publier ».";
        bloc.appendChild(rappel);
        resultat.replaceChildren(bloc);
    }

    async function demander(mode, texte, declencheur) {
        const tous = document.querySelectorAll("[data-proposer-ia], [data-plus-clair-ia]");
        tous.forEach(b => { b.disabled = true; });
        info(mode === "clarifier" ? "Réécriture en cours… (quelques secondes)" : "Rédaction en cours… (quelques secondes)", false);
        if (mode === "clarifier") {
            panneau.scrollIntoView({ behavior: "smooth", block: "nearest" });
        }
        try {
            const reponse = await fetch("../Backend/Agent_API/rediger_ia.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": panneau.dataset.csrf || "",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify({ type: panneau.dataset.type, mode: mode, texte: texte }),
            });
            const data = await reponse.json().catch(() => ({}));
            if (!reponse.ok || !data.proposition) {
                info(data.error || data.message || "L’IA n’a pas pu proposer de texte. Réessayez.", true);
                return;
            }
            afficher(data.proposition, mode === "clarifier" ? "Votre texte, plus clair" : "Proposition de l’IA");
        } catch (e) {
            info("Connexion impossible avec le serveur. Réessayez.", true);
        } finally {
            tous.forEach(b => { b.disabled = false; });
        }
    }

    document.addEventListener("click", function (ev) {
        if (ev.target.closest("[data-proposer-ia]")) {
            demander("proposer", document.getElementById("notes-ia").value.trim());
        } else if (ev.target.closest("[data-plus-clair-ia]")) {
            const champ = document.getElementById(cibles.texte);
            demander("clarifier", champ ? champ.value.trim() : "");
        }
    });
})();
