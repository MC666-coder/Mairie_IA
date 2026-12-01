/* ============================================================
   MODIFIER UN AGENT (Agent-prenium/agent_droits.php)
   Changer la fonction propose le profil associé (data-profil),
   sauf si le choix du profil est bloqué (son propre compte).
   Le serveur revérifie tout (traitement_agent.php).
============================================================ */
document.addEventListener("DOMContentLoaded", () => {
    const fonction = document.getElementById("role");
    if (!fonction) return;

    fonction.addEventListener("change", () => {
        const profil = fonction.selectedOptions[0]?.dataset.profil;
        const radio = profil ? document.querySelector(`input[name="niveau_acces"][value="${CSS.escape(profil)}"]`) : null;
        if (radio && !radio.disabled) radio.checked = true;
    });
});
