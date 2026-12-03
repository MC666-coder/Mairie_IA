/* =========================================================
   Bandeau « En bref » de l'accueil : bouton pause / lecture
   ---------------------------------------------------------
   Le défilement (CSS) s'arrête déjà au survol et au clavier ;
   ce bouton permet de l'arrêter durablement (accessibilité :
   tout contenu qui bouge plus de 5 secondes doit pouvoir être arrêté).
   ========================================================= */
(function () {
    "use strict";

    document.querySelectorAll(".bandeau-infos .bandeau-pause").forEach(function (bouton) {
        const bandeau = bouton.closest(".bandeau-infos");
        bouton.addEventListener("click", function () {
            const enPause = bandeau.classList.toggle("en-pause");
            bouton.setAttribute("aria-pressed", enPause ? "true" : "false");
            bouton.setAttribute("aria-label", enPause ? "Reprendre le défilement" : "Mettre le défilement en pause");
        });
    });
})();
