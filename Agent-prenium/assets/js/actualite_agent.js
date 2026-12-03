/* ============================================================
   FORMULAIRE D'UNE ACTUALITÉ (portail agent)
   - Aperçu de la photo choisie, avant l'envoi (rien n'est envoyé ici :
     l'image est lue dans le navigateur, le serveur la vérifie ensuite).
   - Photo trop lourde : prévenu tout de suite, le champ est vidé.
============================================================ */
document.addEventListener("DOMContentLoaded", () => {
    const champ = document.getElementById("image");
    const apercu = document.getElementById("apercu-image");
    const sansImage = document.getElementById("sans-image");
    const alt = document.getElementById("image_alt");
    if (!champ || !apercu) return;

    const MAX_OCTETS = 5 * 1024 * 1024;
    const imageDepart = apercu.getAttribute("src");
    let adresse = null;

    champ.addEventListener("change", () => {
        if (adresse) URL.revokeObjectURL(adresse);
        adresse = null;
        const fichier = champ.files[0];

        if (fichier && fichier.size > MAX_OCTETS) {
            alert("Cette photo pèse plus de 5 Mo : choisissez une image plus légère.");
            champ.value = "";
        } else if (fichier) {
            adresse = URL.createObjectURL(fichier);
            apercu.src = adresse;
            apercu.hidden = false;
            sansImage.hidden = true;
            if (alt) alt.required = true;
            return;
        }
        // Aucun fichier : on revient à la photo d'origine
        apercu.src = imageDepart || "";
        apercu.hidden = !imageDepart;
        sansImage.hidden = !!imageDepart;
    });
});
