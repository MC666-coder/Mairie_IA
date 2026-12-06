/* ============================================================
   FORMULAIRE D'UNE QUESTION DU JEU (portail agent)
   Affiche seulement les champs de la forme choisie :
     - choix multiples : les 3 mauvaises propositions (obligatoires) ;
     - réponse à écrire : les autres réponses acceptées ;
     - année : l'aide « une année, 6 essais ».
   Le serveur refait toutes les vérifications (traitement_enigme.php).
============================================================ */
document.addEventListener("DOMContentLoaded", () => {
    const formulaire = document.getElementById("form-enigme");
    if (!formulaire) return;
    const reponse = document.getElementById("reponse");

    function appliquer() {
        const forme = formulaire.querySelector('input[name="forme"]:checked')?.value || "qcm";
        formulaire.querySelectorAll("[data-forme]").forEach((bloc) => {
            const visible = bloc.dataset.forme === forme;
            bloc.hidden = !visible;
            bloc.querySelectorAll("input").forEach((champ) => {
                if (champ.name.startsWith("faux")) champ.required = visible;
            });
        });
        formulaire.querySelectorAll("[data-aide-forme]").forEach((aide) => {
            aide.hidden = aide.dataset.aideForme !== forme;
        });
        if (reponse) {
            reponse.inputMode = forme === "date" ? "numeric" : "text";
            reponse.placeholder = forme === "date" ? "1598" : "Le château des ducs de Bretagne";
        }
    }

    formulaire.querySelectorAll('input[name="forme"]').forEach((radio) => radio.addEventListener("change", appliquer));
    appliquer();
});
