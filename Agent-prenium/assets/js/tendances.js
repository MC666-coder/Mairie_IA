/* =========================================================
   Page Tendances : bouton « Résumer avec l'IA »
   ---------------------------------------------------------
   Appelle resumer_tendances.php (le serveur recalcule les chiffres
   et n'envoie que des nombres à l'IA). Texte inséré avec textContent.
   ========================================================= */
(function () {
    "use strict";

    const bouton = document.getElementById("bouton-resume");
    const zone = document.getElementById("resultat-resume");
    if (!bouton || !zone) {
        return;
    }
    const jeton = document.querySelector('meta[name="csrf-token"]')?.content || "";

    bouton.addEventListener("click", async () => {
        const libelle = bouton.querySelector("span");
        bouton.disabled = true;
        libelle.textContent = "L’IA lit les chiffres…";
        zone.replaceChildren();
        let donnees = null;
        let statut = 0;
        try {
            const reponse = await fetch("../Backend/Agent_API/resumer_tendances.php", {
                method: "POST",
                headers: { "X-CSRF-Token": jeton, "X-Requested-With": "XMLHttpRequest", "Content-Type": "application/json" },
                body: JSON.stringify({ service_id: Number(bouton.dataset.serviceId || 0) })
            });
            statut = reponse.status;
            donnees = await reponse.json();
        } catch (e) {
            donnees = null;
        }
        bouton.disabled = false;
        libelle.textContent = "Résumer à nouveau";

        if (!donnees || statut !== 200 || !donnees.resume) {
            const p = document.createElement("p");
            p.className = "font-medium text-red-700";
            p.textContent = (donnees && donnees.error) || "Le résumé n’a pas pu être fait.";
            zone.appendChild(p);
            return;
        }
        const texte = document.createElement("p");
        texte.className = "leading-relaxed";
        texte.textContent = donnees.resume;
        const note = document.createElement("p");
        note.className = "mt-2 text-xs text-violet-900/70";
        note.textContent = "Écrit par l’IA à partir des chiffres ci-dessous (" + donnees.perimetre + "). Vérifiez avant de le diffuser.";
        zone.append(texte, note);
    });
})();
