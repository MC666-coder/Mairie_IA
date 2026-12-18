/* =========================================================
   Générateur de questions du jeu (page dédiée, 3 étapes)
   ---------------------------------------------------------
   1. texte source → generer_enigmes.php (propositions vérifiées) ;
   2. une carte par proposition : relire, « Modifier », « Écarter » ;
   3. « Ajouter au jeu » → ajouter_enigme_ia.php (question MASQUÉE).
   Tout est affiché en texte brut (textContent / value), jamais en HTML.
   Le serveur refait toutes les vérifications.
   ========================================================= */
(function () {
    "use strict";

    const racine = document.getElementById("generateur-enigmes");
    if (!racine) {
        return;
    }
    const csrf = racine.dataset.csrf || "";
    const form = document.getElementById("form-source-ia");
    const source = document.getElementById("source-ia");
    const compteur = document.getElementById("compteur-source-ia");
    const niveau = document.getElementById("niveau-ia");
    const nombre = document.getElementById("nombre-ia");
    const fiable = document.getElementById("source-fiable-ia");
    const erreur = document.getElementById("erreur-source-ia");
    const bouton = document.getElementById("bouton-proposer-ia");
    const zone = document.getElementById("propositions-ia");

    const SOURCE_MIN = 200;
    const FORMES = { qcm: "Choix multiples", texte: "Réponse à écrire", date: "Année à trouver" };
    const NIVEAUX = { facile: "Facile", moyen: "Moyen", difficile: "Difficile" };
    const LIMITES = { titre: 120, lieu: 120, question: 1000, reponse: 150, faux1: 150, faux2: 150, faux3: 150,
        autres_reponses: 450, indice: 255, explication: 1000 };
    let ajoutees = 0;
    let bilan = null;

    /* ---------- Petits outils ---------- */
    function el(tag, classe, texte) {
        const e = document.createElement(tag);
        if (classe) {
            e.className = classe;
        }
        if (texte !== undefined) {
            e.textContent = texte;
        }
        return e;
    }

    function boutonCarte(texte, principal) {
        const b = el("button", "cursor-pointer rounded-lg px-3 py-1.5 text-xs font-semibold transition disabled:opacity-60 " + (principal
            ? "bg-violet-600 text-white hover:bg-violet-700"
            : "bg-white text-encre-700 ring-1 ring-encre-900/15 hover:bg-encre-50"), texte);
        b.type = "button";
        return b;
    }

    function message(texte, erreurOuNon) {
        return el("p", "rounded-xl p-3 text-sm " + (erreurOuNon ? "bg-red-50 text-red-700" : "bg-violet-50 text-violet-700"), texte);
    }

    async function appeler(url, corps) {
        try {
            const reponse = await fetch(url, {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": csrf,
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify(corps),
            });
            const data = await reponse.json().catch(() => ({}));
            return { ok: reponse.ok, data: data };
        } catch (e) {
            return { ok: false, data: { error: "Connexion impossible. Vérifiez votre réseau et réessayez." } };
        }
    }

    /* ---------- Étapes ---------- */
    function etape(n) {
        document.querySelectorAll("#etapes-generateur [data-etape]").forEach((li) => {
            const k = Number(li.dataset.etape);
            li.className = "rounded-full px-3 py-1 font-semibold ring-1 " + (k === n
                ? "bg-violet-600 text-white ring-violet-600"
                : k < n ? "bg-violet-50 text-violet-700 ring-violet-600/20" : "bg-white text-encre-500 ring-encre-900/10");
            if (k === n) {
                li.setAttribute("aria-current", "step");
            } else {
                li.removeAttribute("aria-current");
            }
        });
    }

    function majBilan() {
        if (!bilan) {
            return;
        }
        const p = el("p", "text-sm font-semibold text-emerald-800",
            ajoutees + " question" + (ajoutees > 1 ? "s" : "") + " ajoutée" + (ajoutees > 1 ? "s" : "") + " au jeu, masquée" + (ajoutees > 1 ? "s" : "") + " pour l’instant. ");
        const lien = el("a", "underline hover:text-emerald-950", "Voir la liste du jeu");
        lien.href = "gestion_jeu.php";
        p.append(lien);
        bilan.replaceChildren(p);
        bilan.hidden = ajoutees === 0;
    }

    /* ---------- Une carte par proposition ---------- */
    function ligne(libelle, valeur) {
        if (!valeur) {
            return null;
        }
        const p = el("p", "text-xs text-encre-600");
        p.append(el("span", "font-semibold text-encre-800", libelle + " : "), document.createTextNode(valeur));
        return p;
    }

    function vueLecture(d, q) {
        const vue = el("div", "grid gap-2");
        const tete = el("div", "flex flex-wrap items-start justify-between gap-2");
        tete.append(el("p", "text-sm font-bold text-encre-900", d.titre));
        tete.append(el("span", "rounded-full bg-encre-100 px-2 py-0.5 text-[11px] font-semibold text-encre-600",
            (FORMES[d.forme] || d.forme) + " · " + (NIVEAUX[d.niveau] || d.niveau)));
        vue.append(tete, el("p", "text-sm text-encre-800", d.question));

        if (d.forme === "qcm") {
            const liste = el("ul", "flex flex-wrap gap-1.5");
            [d.reponse, d.faux1, d.faux2, d.faux3].forEach((p, i) => {
                liste.append(el("li", "rounded-lg px-2 py-1 text-xs ring-1 " + (i === 0
                    ? "bg-emerald-50 font-semibold text-emerald-800 ring-emerald-600/30"
                    : "bg-white text-encre-700 ring-encre-900/10"), (i === 0 ? "✓ " : "") + p));
            });
            vue.append(liste);
        } else {
            vue.append(ligne("Réponse", d.reponse));
            if (d.forme === "texte" && d.autres_reponses) {
                vue.append(ligne("Aussi accepté", d.autres_reponses.split("\n").join(", ")));
            }
        }
        [ligne("Indice", d.indice), ligne("Lieu ou thème", d.lieu), ligne("Explication", d.explication)]
            .forEach((l) => l && vue.append(l));

        const citation = el("blockquote", "border-l-2 border-violet-300 pl-3 text-xs italic text-encre-600", "« " + q.citation + " »");
        const ok = el("span", "ml-1 not-italic font-semibold text-emerald-700", "· trouvée dans votre texte");
        citation.append(ok);
        vue.append(citation);

        const alertes = (q.avertissements || []).slice();
        if (q.doublon) {
            alertes.unshift("Ressemble à « " + q.doublon.titre + " », déjà dans le jeu.");
        }
        alertes.forEach((a) => vue.append(el("p", "rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800", "⚠ " + a)));
        return vue;
    }

    function champ(d, cle, libelle, multiligne) {
        const id = "ia-" + cle + "-" + Math.random().toString(36).slice(2, 8);
        const bloc = el("div", cle === "question" || cle === "explication" || cle === "autres_reponses" ? "sm:col-span-2" : "");
        const label = el("label", "text-xs font-semibold text-encre-800", libelle);
        label.htmlFor = id;
        const entree = el(multiligne ? "textarea" : "input", "champ-agent mt-1 w-full text-sm");
        if (multiligne) {
            entree.rows = cle === "question" ? 2 : 3;
        } else {
            entree.type = "text";
        }
        entree.id = id;
        entree.maxLength = LIMITES[cle] || 255;
        entree.value = d[cle] || "";
        entree.addEventListener("input", () => { d[cle] = entree.value; });
        bloc.append(label, entree);
        return bloc;
    }

    function vueEdition(d) {
        const grille = el("div", "grid gap-3 sm:grid-cols-2");
        grille.append(champ(d, "titre", "Titre"));
        const blocNiveau = el("div");
        const idNiveau = "ia-niveau-" + Math.random().toString(36).slice(2, 8);
        const lab = el("label", "text-xs font-semibold text-encre-800", "Niveau");
        lab.htmlFor = idNiveau;
        const sel = el("select", "champ-agent mt-1 w-full text-sm");
        sel.id = idNiveau;
        Object.entries(NIVEAUX).forEach(([cle, texte]) => {
            const o = el("option", "", texte);
            o.value = cle;
            o.selected = d.niveau === cle;
            sel.append(o);
        });
        sel.addEventListener("change", () => { d.niveau = sel.value; });
        blocNiveau.append(lab, sel);
        grille.append(blocNiveau, champ(d, "question", "Question", true), champ(d, "reponse", "Bonne réponse"));
        if (d.forme === "qcm") {
            grille.append(champ(d, "faux1", "Mauvaise proposition 1"), champ(d, "faux2", "Mauvaise proposition 2"),
                champ(d, "faux3", "Mauvaise proposition 3"));
        } else if (d.forme === "texte") {
            grille.append(champ(d, "autres_reponses", "Autres réponses acceptées (une par ligne)", true));
        }
        grille.append(champ(d, "indice", "Indice"), champ(d, "lieu", "Lieu ou thème"), champ(d, "explication", "Explication", true));
        return grille;
    }

    function carte(q) {
        const d = {};
        ["titre", "forme", "niveau", "question", "reponse", "faux1", "faux2", "faux3", "autres_reponses", "indice", "lieu", "explication"]
            .forEach((cle) => { d[cle] = q[cle] || ""; });

        const article = el("article", "carte-agent grid gap-3 ring-1 ring-violet-600/15");
        const contenu = el("div");
        const retour = el("div", "", "");
        const actions = el("div", "flex flex-wrap items-center gap-2");
        const bAjouter = boutonCarte(q.doublon ? "Ajouter quand même" : "Ajouter au jeu", true);
        const bModifier = boutonCarte("Modifier");
        const bEcarter = boutonCarte("Écarter");
        let edition = false;

        function afficher() {
            contenu.replaceChildren(edition ? vueEdition(d) : vueLecture(d, q));
            bModifier.textContent = edition ? "Terminer la modification" : "Modifier";
        }

        bModifier.addEventListener("click", () => {
            edition = !edition;
            afficher();
            if (edition) {
                contenu.querySelector("input, textarea")?.focus();
            }
        });

        bEcarter.addEventListener("click", () => {
            const ecartee = !article.classList.contains("opacity-50");
            article.classList.toggle("opacity-50", ecartee);
            contenu.hidden = ecartee;
            bAjouter.hidden = ecartee;
            bModifier.hidden = ecartee;
            bEcarter.textContent = ecartee ? "Remettre la proposition" : "Écarter";
            retour.replaceChildren(ecartee ? el("p", "text-sm font-semibold text-encre-600", "Écartée : « " + d.titre + " »") : "");
        });

        bAjouter.addEventListener("click", async () => {
            bAjouter.disabled = true;
            bAjouter.textContent = "Ajout en cours…";
            const { ok, data } = await appeler("../Backend/Agent_API/ajouter_enigme_ia.php", d);
            if (!ok || !data.id) {
                bAjouter.disabled = false;
                bAjouter.textContent = q.doublon ? "Ajouter quand même" : "Ajouter au jeu";
                retour.replaceChildren(message(data.error || "L’ajout n’a pas fonctionné. Réessayez.", true));
                if (!edition) {
                    edition = true;
                    afficher();
                }
                return;
            }
            edition = false;
            afficher();
            article.classList.remove("ring-violet-600/15");
            article.classList.add("ring-emerald-600/30");
            const fait = el("p", "rounded-xl bg-emerald-50 p-3 text-sm font-medium text-emerald-800", "Ajoutée au jeu, masquée pour l’instant. ");
            const lien = el("a", "font-semibold underline hover:text-emerald-950", "Ouvrir la question (photo, remise dans le jeu)");
            lien.href = data.url;
            fait.append(lien);
            retour.replaceChildren(fait);
            actions.remove();
            ajoutees++;
            majBilan();
            etape(3);
        });

        actions.append(bAjouter, bModifier, bEcarter);
        afficher();
        article.append(contenu, retour, actions);
        return article;
    }

    /* ---------- Étape 1 : envoi du texte ---------- */
    function erreurSource(texte) {
        erreur.textContent = texte;
        erreur.hidden = !texte;
    }

    source.addEventListener("input", () => {
        compteur.textContent = source.value.length + " / 8000";
        erreurSource("");
    });
    fiable.addEventListener("change", () => erreurSource(""));

    form.addEventListener("submit", async (evenement) => {
        evenement.preventDefault();
        const texte = source.value.trim();
        if (texte.length < SOURCE_MIN) {
            erreurSource("Collez un texte plus long (" + SOURCE_MIN + " caractères au moins) : l’IA ne pose des questions que sur ce qu’il contient.");
            source.focus();
            return;
        }
        if (!fiable.checked) {
            erreurSource("Cochez la case : seul un texte fiable peut servir de source aux questions du jeu.");
            fiable.focus();
            return;
        }
        bouton.disabled = true;
        bouton.textContent = "L’IA lit votre texte…";
        zone.replaceChildren(message("Propositions en cours : cela peut prendre jusqu’à une minute.", false));
        const { ok, data } = await appeler("../Backend/Agent_API/generer_enigmes.php", {
            texte: texte,
            nombre: Number(nombre.value),
            niveau: niveau.value,
            forme: "",
        });
        bouton.disabled = false;
        bouton.textContent = "Proposer d’autres questions";
        if (!ok || !Array.isArray(data.questions)) {
            zone.replaceChildren(message(data.error || "L’IA n’a pas pu proposer de questions. Réessayez.", true));
            return;
        }

        const entete = el("div", "flex flex-wrap items-baseline justify-between gap-2");
        const n = data.questions.length;
        entete.append(el("h2", "text-lg font-extrabold text-encre-900", n + " proposition" + (n > 1 ? "s" : "") + " à relire"));
        if (data.ecartees > 0) {
            entete.append(el("p", "text-xs text-encre-500", data.ecartees + " autre" + (data.ecartees > 1 ? "s" : "")
                + " écartée" + (data.ecartees > 1 ? "s" : "") + " par le site (réponse introuvable dans le texte ou format du jeu)."));
        }
        bilan = el("div", "rounded-xl bg-emerald-50 p-3 ring-1 ring-emerald-600/20");
        bilan.setAttribute("role", "status");
        ajoutees = 0;
        majBilan();
        zone.replaceChildren(entete, bilan, ...data.questions.map(carte));
        etape(2);
        zone.scrollIntoView({ behavior: "smooth", block: "start" });
    });
})();
