/* =========================================================
   Signalements regroupés : propositions de l'IA (regroupements_demandes.php)
   ---------------------------------------------------------
   « Chercher les doublons avec l'IA » → proposer_regroupements.php.
   Pour chaque groupe proposé : choisir la demande principale, décocher
   une demande qui n'a rien à voir, puis « Regrouper » ou « Pas le même
   problème » (ajax/regrouper_demandes.php, qui revérifie tous les droits).
   Tout le texte venant du serveur est inséré avec textContent.
   ========================================================= */
(function () {
    "use strict";

    const bouton = document.getElementById("chercher-regroupements");
    const zone = document.getElementById("propositions-regroupements");
    const info = document.getElementById("message-regroupements");
    if (!bouton || !zone) {
        return;
    }
    const jeton = document.querySelector('meta[name="csrf-token"]')?.content || "";
    const entetes = { "X-CSRF-Token": jeton, "X-Requested-With": "XMLHttpRequest" };

    function el(balise, classe, texte) {
        const e = document.createElement(balise);
        if (classe) e.className = classe;
        if (texte !== undefined) e.textContent = texte;
        return e;
    }

    function annoncer(texte, erreur) {
        info.textContent = texte;
        info.className = "mt-3 text-sm " + (erreur ? "font-medium text-red-700" : "text-encre-600");
    }

    async function action(donnees) {
        try {
            const reponse = await fetch("../Backend/ajax/regrouper_demandes.php", { method: "POST", headers: entetes, body: donnees });
            return await reponse.json();
        } catch (e) {
            return { success: false, message: "Erreur réseau ou serveur." };
        }
    }

    function carte(groupe, numero) {
        const c = el("article", "rounded-2xl bg-white p-4 ring-1 ring-violet-600/20");
        const haut = el("div", "flex flex-wrap items-center justify-between gap-2");
        haut.append(el("h3", "font-semibold text-encre-900", groupe.titre),
                    el("span", "rounded-full bg-sky-50 px-2.5 py-0.5 text-xs font-semibold text-sky-800 ring-1 ring-sky-600/20",
                       groupe.demandes.length + " signalements · " + groupe.service));
        c.appendChild(haut);

        const liste = el("ul", "mt-3 space-y-2");
        groupe.demandes.forEach((d) => {
            const li = el("li", "grid grid-cols-[auto_minmax(0,1fr)] gap-x-3 rounded-xl bg-encre-50 p-2.5 text-sm");
            const choix = el("div", "flex flex-col items-center gap-1.5 pt-0.5");
            const coche = el("input", "size-4 accent-marque-600");
            coche.type = "checkbox"; coche.checked = true; coche.value = d.id;
            coche.setAttribute("aria-label", "Garder DEM-" + d.id + " dans le groupe");
            const radio = el("input", "size-4 accent-violet-700");
            radio.type = "radio"; radio.name = "principale-" + numero; radio.value = d.id;
            radio.checked = Number(d.id) === Number(groupe.principale);
            radio.setAttribute("aria-label", "DEM-" + d.id + " comme demande principale");
            radio.title = "Demande principale";
            choix.append(coche, radio);
            const texte = el("div", "min-w-0");
            const ligne = el("p", "flex flex-wrap items-center gap-x-2");
            const lien = el("a", "font-mono font-bold text-encre-900 hover:text-marque-700 hover:underline", "DEM-" + d.id);
            lien.href = "gestion_demande.php?id=" + encodeURIComponent(d.id);
            ligne.append(lien, el("span", "text-xs text-encre-500", d.date + " · " + d.statut + " · " + d.type));
            if (d.regroupees > 0) {
                ligne.appendChild(el("span", "text-xs font-semibold text-sky-800", "déjà " + d.regroupees + " regroupée(s)"));
            }
            texte.append(ligne, el("p", "mt-0.5 line-clamp-2 text-encre-600", d.extrait));
            li.append(choix, texte);
            liste.appendChild(li);
        });
        c.appendChild(liste);
        c.appendChild(el("p", "mt-2 text-xs text-encre-500", "Case : garder dans le groupe · rond : demande principale (celle depuis laquelle vous répondrez)."));

        const erreur = el("p", "mt-2 text-sm font-medium text-red-700");
        erreur.setAttribute("role", "alert");
        const actions = el("div", "mt-3 flex flex-wrap justify-end gap-2");
        const refuser = el("button", "cursor-pointer rounded-xl px-4 py-2 text-sm font-semibold text-encre-600 ring-1 ring-encre-200 hover:bg-encre-50", "Pas le même problème");
        const valider = el("button", "cursor-pointer rounded-xl bg-marque-600 px-4 py-2 text-sm font-semibold text-white hover:bg-marque-700", "Regrouper");
        refuser.type = valider.type = "button";
        actions.append(refuser, valider);
        c.append(erreur, actions);

        const terminer = (texte) => {
            const fait = el("p", "rounded-2xl bg-marque-50 p-3 text-sm font-medium text-marque-800 ring-1 ring-marque-600/20", texte);
            c.replaceWith(fait);
        };

        valider.addEventListener("click", async () => {
            erreur.textContent = "";
            const gardees = [...c.querySelectorAll('input[type="checkbox"]:checked')].map((i) => i.value);
            const principale = c.querySelector('input[type="radio"]:checked')?.value;
            if (!principale || !gardees.includes(principale)) {
                erreur.textContent = "La demande principale doit rester cochée.";
                return;
            }
            if (gardees.length < 2) {
                erreur.textContent = "Gardez au moins deux demandes pour faire un groupe.";
                return;
            }
            const donnees = new FormData();
            donnees.append("action", "regrouper");
            donnees.append("principale", principale);
            gardees.filter((id) => id !== principale).forEach((id) => donnees.append("ids[]", id));
            valider.disabled = refuser.disabled = true;
            const r = await action(donnees);
            valider.disabled = refuser.disabled = false;
            if (r.success) {
                terminer(r.message + " Répondez au groupe depuis DEM-" + principale + ".");
            } else {
                erreur.textContent = r.message || "Le regroupement a été refusé.";
            }
        });

        refuser.addEventListener("click", async () => {
            erreur.textContent = "";
            const donnees = new FormData();
            donnees.append("action", "refuser");
            groupe.demandes.forEach((d) => donnees.append("ids[]", d.id));
            valider.disabled = refuser.disabled = true;
            const r = await action(donnees);
            valider.disabled = refuser.disabled = false;
            if (r.success) {
                terminer(r.message);
            } else {
                erreur.textContent = r.message || "Impossible d’enregistrer le refus.";
            }
        });
        return c;
    }

    bouton.addEventListener("click", async () => {
        const libelle = bouton.querySelector("span");
        bouton.disabled = true;
        libelle.textContent = "L’IA compare les demandes…";
        annoncer("", false);
        zone.replaceChildren();
        let donnees = null;
        let statut = 0;
        try {
            const reponse = await fetch("../Backend/Agent_API/proposer_regroupements.php", {
                method: "POST", headers: { ...entetes, "Content-Type": "application/json" }, body: "{}"
            });
            statut = reponse.status;
            donnees = await reponse.json();
        } catch (e) {
            donnees = null;
        }
        bouton.disabled = false;
        libelle.textContent = "Chercher les doublons avec l’IA";

        if (!donnees || statut !== 200 || !Array.isArray(donnees.groupes)) {
            annoncer((donnees && donnees.error) || "La recherche n’a pas abouti. Réessayez dans un moment.", true);
            return;
        }
        if (donnees.info) {
            annoncer(donnees.info, false);
            return;
        }
        if (donnees.groupes.length === 0) {
            annoncer(donnees.comparees + " demandes comparées : aucun doublon trouvé.", false);
            return;
        }
        annoncer(donnees.comparees + " demandes comparées · " + donnees.groupes.length + " groupe(s) proposé(s). L’IA peut se tromper : vérifiez avant de regrouper.", false);
        donnees.groupes.forEach((g, i) => zone.appendChild(carte(g, i)));
    });
})();
