/* =========================================================
   « Remplir avec l'IA à partir d'un texte » (nouvelle question)
   ---------------------------------------------------------
   Une seule proposition, à la forme et au niveau choisis dans le
   formulaire (generer_enigmes.php, vérifiée par le serveur). Les
   champs remplis sont surlignés en violet ; la case « Dans le jeu »
   est décochée : l'agent relit, puis enregistre lui-même.
   Tout est inséré en texte brut (value / textContent).
   ========================================================= */
(function () {
    "use strict";

    const bloc = document.getElementById("remplir-ia");
    const formulaire = document.getElementById("form-enigme");
    if (!bloc || !formulaire) {
        return;
    }
    const ouvrir = bloc.querySelector("[data-ouvrir-remplir-ia]");
    const zone = document.getElementById("zone-remplir-ia");
    const source = document.getElementById("source-remplir-ia");
    const bouton = bloc.querySelector("[data-remplir-ia]");
    const resultat = document.getElementById("resultat-remplir-ia");
    const CHAMPS = ["titre", "question", "reponse", "faux1", "faux2", "faux3", "autres_reponses", "indice", "lieu", "explication"];
    const SURLIGNAGE = ["ring-2", "ring-violet-300", "bg-violet-50"];

    function info(texte, erreur) {
        const p = document.createElement("p");
        p.className = "rounded-xl p-3 text-sm " + (erreur ? "bg-red-50 text-red-700" : "bg-white text-encre-700 ring-1 ring-violet-600/15");
        p.textContent = texte;
        resultat.replaceChildren(p);
        return p;
    }

    ouvrir.addEventListener("click", () => {
        zone.hidden = !zone.hidden;
        ouvrir.setAttribute("aria-expanded", String(!zone.hidden));
        if (!zone.hidden) {
            source.focus();
        }
    });

    function remplir(q) {
        CHAMPS.forEach((cle) => {
            const champ = document.getElementById(cle);
            if (!champ) {
                return;
            }
            champ.value = q[cle] || "";
            if (champ.value) {
                champ.classList.add(...SURLIGNAGE);
                champ.addEventListener("input", () => champ.classList.remove(...SURLIGNAGE), { once: true });
            }
        });
        const niveau = document.getElementById("niveau");
        if (niveau && q.niveau) {
            niveau.value = q.niveau;
        }
        const forme = formulaire.querySelector('input[name="forme"][value="' + q.forme + '"]');
        if (forme) {
            forme.checked = true;
            forme.dispatchEvent(new Event("change", { bubbles: true }));
        }
        const actif = formulaire.querySelector('input[name="actif"]');
        if (actif) {
            actif.checked = false;
        }
    }

    bouton.addEventListener("click", async () => {
        const texte = source.value.trim();
        if (texte.length < 200) {
            info("Collez un texte plus long (200 caractères au moins) : l’IA ne pose une question que sur ce qu’il contient.", true);
            source.focus();
            return;
        }
        const dejaRempli = ["titre", "question", "reponse"].some((cle) => (document.getElementById(cle)?.value || "").trim() !== "");
        if (dejaRempli && !window.confirm("Les champs déjà remplis seront remplacés par la proposition de l’IA. Continuer ?")) {
            return;
        }
        bouton.disabled = true;
        bouton.textContent = "L’IA lit votre texte…";
        info("Proposition en cours…", false);
        let data = {};
        let ok = false;
        try {
            const reponse = await fetch("../Backend/Agent_API/generer_enigmes.php", {
                method: "POST",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": bloc.dataset.csrf || "",
                    "X-Requested-With": "XMLHttpRequest",
                },
                body: JSON.stringify({
                    texte: texte,
                    nombre: 1,
                    niveau: document.getElementById("niveau")?.value || "",
                    forme: formulaire.querySelector('input[name="forme"]:checked')?.value || "",
                }),
            });
            data = await reponse.json().catch(() => ({}));
            ok = reponse.ok;
        } catch (e) {
            data = { error: "Connexion impossible. Vérifiez votre réseau et réessayez." };
        }
        bouton.disabled = false;
        bouton.textContent = "Proposer une autre question";

        const q = ok && Array.isArray(data.questions) ? data.questions[0] : null;
        if (!q) {
            info(data.error || "L’IA n’a pas pu proposer de question. Réessayez.", true);
            return;
        }
        remplir(q);

        const p = info("Champs remplis (en violet) : relisez-les. La case « Dans le jeu » est décochée ; cochez-la quand la question est prête.", false);
        const citation = document.createElement("blockquote");
        citation.className = "mt-2 border-l-2 border-violet-300 pl-3 text-xs italic text-encre-600";
        citation.textContent = "Phrase de votre texte : « " + q.citation + " »";
        p.append(citation);
        const alertes = (q.avertissements || []).slice();
        if (q.doublon) {
            alertes.unshift("Ressemble à « " + q.doublon.titre + " », déjà dans le jeu.");
        }
        alertes.forEach((a) => {
            const avert = document.createElement("p");
            avert.className = "mt-2 rounded-lg bg-amber-50 px-3 py-1.5 text-xs font-medium text-amber-800";
            avert.textContent = "⚠ " + a;
            p.append(avert);
        });
        document.getElementById("titre")?.scrollIntoView({ behavior: "smooth", block: "center" });
    });
})();
