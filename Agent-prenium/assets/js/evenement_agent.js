/* ============================================================
   FORMULAIRE D'UN ÉVÉNEMENT (portail agent)
   « Voir l'adresse sur la carte » : le lien suit la saisie, pour
   vérifier l'adresse dans Google Maps AVANT d'enregistrer.
   Même règle que lienCarteEvenement() en PHP : l'adresse si elle est
   remplie, sinon le nom du lieu, toujours suivi de la commune.
============================================================ */
document.addEventListener("DOMContentLoaded", () => {
    const lien = document.getElementById("voir-carte");
    const lieu = document.getElementById("lieu");
    const adresse = document.getElementById("adresse");
    if (!lien || !lieu || !adresse) return;

    function mettreAJour() {
        const recherche = adresse.value.trim() || lieu.value.trim();
        lien.hidden = recherche === "";
        lien.href = recherche === ""
            ? "#"
            : lien.dataset.url + encodeURIComponent(recherche + ", " + lien.dataset.commune);
    }

    lieu.addEventListener("input", mettreAJour);
    adresse.addEventListener("input", mettreAJour);
    mettreAJour();
});
