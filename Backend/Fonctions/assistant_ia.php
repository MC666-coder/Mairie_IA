<?php
/* =========================================================
   ASSISTANT IA DES CITOYENS : la fenêtre de chat, sur tout le site
   ---------------------------------------------------------
   Ajoutée par piedDePage() sur chaque page publique.
   - Visiteur non connecté : l'assistant répond aux questions mais
     ne sait pas qui il est ; il ne prépare pas de demande (le serveur
     le refuse, send_message.php) et invite à se connecter.
   - Citoyen connecté : en plus, il prépare des demandes à confirmer.
   - Nouvelle page = nouvelle conversation : la fenêtre est vide à
     l'affichage, l'historique côté serveur est donc vidé aussi.
   - Absente des pages du jeu (pour ne pas souffler les réponses).
   (08-chatbot.css, chatbot.js, click_chatbot.js)
   ========================================================= */

require_once __DIR__ . '/icones.php';
require_once __DIR__ . '/../Middleware/auth.php';   // jeton_csrf()
require_once __DIR__ . '/../Config/app.php';        // MAIRIE_TELEPHONE

/** Pages publiques sans assistant. */
const PAGES_SANS_ASSISTANT = ['Jeu-enigme.php', 'Programme.php'];

function assistantIA(): string
{
    $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if (in_array($page, PAGES_SANS_ASSISTANT, true) || session_status() !== PHP_SESSION_ACTIVE) {
        return '';
    }
    unset($_SESSION['chat_ia_historique'], $_SESSION['brouillon_demande'], $_SESSION['chat_ia_reponses']);

    $connecte = isset($_SESSION['citoyen_id']);
    $prenom = '';
    if ($connecte) {
        global $pdo;
        require_once __DIR__ . '/../Config/db.php';
        $stmt = $pdo->prepare("SELECT prenom_citoyen FROM citoyens WHERE id = ?");
        $stmt->execute([(int) $_SESSION['citoyen_id']]);
        $prenom = trim((string) $stmt->fetchColumn());
    }
    $e = fn (string $t) => htmlspecialchars($t, ENT_QUOTES, 'UTF-8');

    $accueil = $connecte
        ? 'Bonjour' . ($prenom !== '' ? ' ' . $e($prenom) : '') . ' ! Je suis l’assistant d’accueil de la mairie, une intelligence artificielle. '
          . 'Je réponds à vos questions jour et nuit, et je peux préparer une demande que vous relirez avant de l’envoyer. Que puis-je faire ?'
        : 'Bonjour ! Je suis l’assistant d’accueil de la mairie, une intelligence artificielle. '
          . 'Je réponds jour et nuit à vos questions : horaires, démarches, travaux, agenda… '
          . 'Pour envoyer une demande à la mairie, il faudra vous connecter. Que puis-je faire ?';
    $suggestions = $connecte
        ? ['Quels sont les horaires de la mairie ?' => 'Horaires de la mairie',
           'Comment obtenir un acte de naissance ?' => 'Acte de naissance',
           'Je veux signaler un lampadaire en panne.' => 'Signaler un problème',
           'Où en est ma demande ?' => 'Suivre ma demande']
        : ['La mairie est-elle ouverte maintenant ?' => 'Ouvert maintenant ?',
           'Comment refaire ma carte d’identité ?' => 'Carte d’identité',
           'Quels travaux gênent la circulation en ce moment ?' => 'Travaux en cours',
           'Que se passe-t-il ce week-end ?' => 'Agenda du week-end'];
    $boutons = '';
    foreach ($suggestions as $question => $libelle) {
        $boutons .= '<button type="button" data-suggestion="' . $e($question) . '">' . $e($libelle) . '</button>';
    }
    $version = fn (string $f) => @filemtime(__DIR__ . '/../../Frontend/assets/js/' . $f);

    // Icônes des lignes d'une réponse simple (chatbot.js les choisit selon les mots de la ligne)
    $iconesSimple = '';
    foreach (['valide', 'calendrier', 'horloge', 'telephone', 'position', 'carte-identite', 'euro', 'bus', 'maison', 'ecole', 'courrier', 'alerte', 'fleche-droite'] as $ic) {
        $iconesSimple .= '<span data-icone="' . $ic . '">' . icone($ic) . '</span>';
    }

    // Raccourcis montrés quand l'IA est en pause (pause_ia.php) : la mairie reste joignable
    $raccourcis = '';
    foreach ([['nouvelle_demande.php', 'stylo', 'Faire une demande'],
              ['Contacts.php', 'horloge', 'Horaires et contacts'],
              ['Services.php', 'mairie', 'Services et démarches'],
              ['Portail_citoyen.php', 'cloche', 'Mes demandes']] as [$url, $ic, $libelle]) {
        $raccourcis .= '<a href="' . $url . '">' . icone($ic) . '<span>' . $libelle . '</span></a>';
    }

    return '
<!-- ASSISTANT IA : fenêtre flottante au-dessus du bouton (Backend/Fonctions/assistant_ia.php) -->
<section id="chatbot" class="chatbot-hidden" role="dialog" aria-labelledby="chatbot-titre" aria-hidden="true"
         data-jeton="' . $e(jeton_csrf()) . '" data-mode="' . ($connecte ? 'citoyen' : 'visiteur') . '"
         data-telephone="' . $e(MAIRIE_TELEPHONE) . '">
    <header id="chatbot-header">
        <span class="chatbot-avatar">' . icone('assistant') . '</span>
        <div class="chatbot-identite">
            <!-- Règlement européen sur l\'IA : la personne doit savoir qu\'elle échange avec une IA (visible en permanence) -->
            <h2 id="chatbot-titre">Assistant IA de la mairie</h2>
            <p><span class="chatbot-pastille"></span> Intelligence artificielle · vérifiez les informations importantes auprès de la mairie</p>
        </div>
        <!-- Réponses en Facile à lire et à comprendre (chatbot.js ; choix gardé dans l\'onglet) -->
        <button type="button" id="chatbot-simple" aria-pressed="false" title="Réponses plus simples : phrases courtes, une idée par ligne">
            <span class="chatbot-simple-curseur" aria-hidden="true"></span> Simple
        </button>
        <button type="button" id="chatbot-fermer" aria-label="Fermer l’assistant">' . icone('fermer') . '</button>
    </header>
    <template id="chatbot-icones-simple">' . $iconesSimple . '</template>
    <!-- IA en pause après plusieurs pannes : affiché par chatbot.js (état lu dans etat_assistant.php) -->
    <div id="chatbot-pause" hidden>
        <p class="chatbot-pause-alerte" role="status">' . icone('alerte') . '<span>Assistant en pause quelques minutes. La mairie reste joignable.</span></p>
        <nav class="chatbot-raccourcis" aria-label="Contacter la mairie sans l’assistant">' . $raccourcis . '</nav>
        <p class="chatbot-pause-reprise" id="chatbot-pause-reprise">Nouvel essai automatique dans quelques minutes.</p>
    </div>
    <div id="chat-window" role="log" aria-live="polite" aria-label="Conversation avec l’assistant">
        <div class="message bot-message">' . $accueil . '</div>
        <div id="chat-suggestions" class="chat-suggestions">' . $boutons . '</div>
    </div>
    <div id="ia-loading" style="display:none;" aria-live="polite">
        <span class="points-attente"><span></span><span></span><span></span></span>
        L’assistant rédige sa réponse…
    </div>
    <div id="chat-input">
        <label for="chatbot-message" class="sr-only">Votre message</label>
        <input type="text" id="chatbot-message" maxlength="500" autocomplete="off"
               placeholder="Écrivez dans votre langue… / Write in any language…" dir="auto">
        <button id="send" type="button" aria-label="Envoyer le message">' . icone('envoyer') . '</button>
    </div>
</section>
<button id="ia-toggle-btn" class="ia-floating-btn" type="button" aria-controls="chatbot" aria-expanded="false" aria-label="Ouvrir l’assistant IA">
    <span class="icone-ouvrir">
        <svg class="robot" width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="currentColor"
             stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <g class="robot-antenne"><path d="M12 8V4"/><circle cx="12" cy="3" r="1" fill="currentColor"/></g>
            <rect x="4" y="8" width="16" height="12" rx="3"/>
            <path d="M2 14h2"/><path d="M20 14h2"/>
            <g class="robot-yeux"><path d="M9 13v2"/><path d="M15 13v2"/></g>
        </svg>
    </span>
    <span class="icone-fermer">' . icone('fermer') . '</span>
</button>
<script src="assets/js/chatbot.js?v=' . $version('chatbot.js') . '"></script>
<script src="assets/js/click_chatbot.js?v=' . $version('click_chatbot.js') . '"></script>';
}
