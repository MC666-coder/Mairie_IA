<?php
/* =========================================================
   NOTIFICATIONS AU CITOYEN
   ---------------------------------------------------------
   Créées par le portail agent quand une demande avance :
     - statut changé (en cours, en attente, résolue, clôturée)
       → notification + e-mail court (sans détail du dossier) ;
     - demande transmise à un autre service → notification ;
     - nouveau message de l'agent → notification (l'e-mail est
       déjà envoyé par conversation_demande.php).
   Affichées au citoyen : cloche de l'en-tête (gabarit_public.php)
   et liste « Notifications » du tableau de bord (tableau_citoyen.php).
   Marquées lues quand le citoyen ouvre la demande, ou toutes d'un coup
   (Backend/citoyen/notifications.php).
   Une notification ne doit JAMAIS bloquer l'action de l'agent :
   toute erreur est seulement journalisée.
   ========================================================= */

require_once __DIR__ . '/../Config/app.php';   // url_app(), NOM_COMMUNE
require_once __DIR__ . '/sendMail.php';

const NOTIFICATIONS_AFFICHEES  = 8;
const NOTIFICATIONS_CONSERVEES_JOURS = 183; // 6 mois, puis effacées

/** Statuts qui méritent d'être signalés au citoyen : [texte, e-mail ?]. %d = numéro de la demande. */
const NOTIFICATIONS_STATUT = [
    'en_cours'   => ['Votre demande n°%d est prise en charge par la mairie.', true],
    'en_attente' => ['Votre demande n°%d est en attente : la mairie a peut-être besoin d’une précision, consultez-la.', true],
    'resolue'    => ['Votre demande n°%d est résolue.', true],
    'cloturee'   => ['Votre demande n°%d est clôturée.', true],
];

/**
 * Crée une notification pour le citoyen de la demande (rien si la demande
 * n'a plus de citoyen : compte effacé). E-mail facultatif, sans détail du dossier.
 */
function notifierCitoyen(PDO $pdo, int $demandeId, string $type, string $texte, bool $email = false): void
{
    try {
        $stmt = $pdo->prepare("SELECT c.id, c.email_citoyen, c.prenom_citoyen, c.anonymise_le
                               FROM demandes d JOIN citoyens c ON c.id = d.citoyen_id WHERE d.id = ?");
        $stmt->execute([$demandeId]);
        $c = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$c || !empty($c['anonymise_le'])) {
            return;
        }
        $pdo->prepare("INSERT INTO notifications (citoyen_id, demande_id, type, contenu) VALUES (?, ?, ?, ?)")
            ->execute([(int) $c['id'], $demandeId, $type, $texte]);
        // Ménage : les notifications de plus de 6 mois de ce citoyen
        $pdo->prepare("DELETE FROM notifications WHERE citoyen_id = ? AND created_at < NOW() - INTERVAL "
                      . NOTIFICATIONS_CONSERVEES_JOURS . " DAY")->execute([(int) $c['id']]);

        if ($email && filter_var($c['email_citoyen'], FILTER_VALIDATE_EMAIL)) {
            $lien = url_app('Frontend/details_demande.php?id=' . $demandeId);
            $html = '<p>Bonjour ' . htmlspecialchars((string) $c['prenom_citoyen'], ENT_QUOTES, 'UTF-8') . ',</p>'
                  . '<p>' . htmlspecialchars($texte, ENT_QUOTES, 'UTF-8') . '</p>'
                  . '<p><a href="' . htmlspecialchars($lien, ENT_QUOTES, 'UTF-8') . '">Voir ma demande dans mon espace citoyen</a></p>'
                  . '<p>Mairie de ' . htmlspecialchars(NOM_COMMUNE, ENT_QUOTES, 'UTF-8') . '</p>';
            if (!sendMail($c['email_citoyen'], 'Votre demande n°' . $demandeId . ' a avancé', $html)) {
                error_log("notifications : e-mail non envoyé (demande $demandeId)");
            }
        }
    } catch (Throwable $e) {
        error_log("notifications : notification impossible (demande $demandeId)");
    }
}

/** Changement de statut : notifie seulement les statuts utiles au citoyen, et seulement s'il change. */
function notifierChangementStatut(PDO $pdo, int $demandeId, string $ancien, string $nouveau): void
{
    if ($ancien === $nouveau || !isset(NOTIFICATIONS_STATUT[$nouveau])) {
        return;
    }
    [$texte, $email] = NOTIFICATIONS_STATUT[$nouveau];
    notifierCitoyen($pdo, $demandeId, 'statut', sprintf($texte, $demandeId), $email);
}

/** Dernières notifications du citoyen (non lues d'abord). */
function notificationsCitoyen(PDO $pdo, int $citoyenId): array
{
    $stmt = $pdo->prepare("SELECT id, demande_id, type, contenu, lu, created_at FROM notifications
                           WHERE citoyen_id = ? ORDER BY lu ASC, created_at DESC, id DESC
                           LIMIT " . NOTIFICATIONS_AFFICHEES);
    $stmt->execute([$citoyenId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function nombreNotificationsNonLues(PDO $pdo, int $citoyenId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM notifications WHERE citoyen_id = ? AND lu = 0");
    $stmt->execute([$citoyenId]);
    return (int) $stmt->fetchColumn();
}

/** Marque comme lues les notifications du citoyen (d'une seule demande si $demandeId). */
function marquerNotificationsLues(PDO $pdo, int $citoyenId, ?int $demandeId = null): void
{
    $sql = "UPDATE notifications SET lu = 1 WHERE citoyen_id = ? AND lu = 0";
    $valeurs = [$citoyenId];
    if ($demandeId !== null) {
        $sql .= " AND demande_id = ?";
        $valeurs[] = $demandeId;
    }
    $pdo->prepare($sql)->execute($valeurs);
}

/** « il y a 5 min », « hier à 14h02 », « le 3 déc. » */
function quandNotification(string $date): string
{
    $t = strtotime($date);
    $ecart = time() - $t;
    if ($ecart < 60) {
        return 'à l’instant';
    }
    if ($ecart < 3600) {
        return 'il y a ' . intdiv($ecart, 60) . ' min';
    }
    if (date('Y-m-d', $t) === date('Y-m-d')) {
        return 'aujourd’hui à ' . date('H\hi', $t);
    }
    if (date('Y-m-d', $t) === date('Y-m-d', strtotime('-1 day'))) {
        return 'hier à ' . date('H\hi', $t);
    }
    $mois = ['', 'janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
    return 'le ' . date('j', $t) . ' ' . $mois[(int) date('n', $t)];
}

/** Liste HTML (texte échappé ici, côté serveur) ; '' s'il n'y a aucune notification. */
function htmlNotificationsCitoyen(array $notifications): string
{
    if (!$notifications) {
        return '';
    }
    $icones = ['statut' => 'horloge', 'service' => 'mairie', 'message' => 'courrier', 'document' => 'trombone'];
    $html = '<ul class="m-0 grid list-none gap-2 p-0">';
    foreach ($notifications as $n) {
        $nonLue = (int) $n['lu'] === 0;
        $ancre = $n['type'] === 'message' ? '#messagerie-citoyen' : '';
        $html .= '<li><a href="details_demande.php?id=' . (int) $n['demande_id'] . $ancre . '"'
            . ' class="flex items-start gap-3 rounded-2xl px-4 py-3 text-left no-underline transition '
            . ($nonLue ? 'bg-[#e6eef9] ring-1 ring-[#003b8e]/20 hover:bg-blue-100' : 'bg-white ring-1 ring-slate-900/5 hover:bg-slate-50') . '">'
            . '<span class="mt-0.5 grid size-8 shrink-0 place-items-center rounded-full ' . ($nonLue ? 'bg-[#003b8e] text-white' : 'bg-slate-100 text-slate-500') . '">'
            . icone($icones[$n['type']] ?? 'alerte') . '</span>'
            . '<span class="min-w-0 flex-1"><span class="block text-sm ' . ($nonLue ? 'font-semibold text-slate-900' : 'text-slate-600') . '">'
            . htmlspecialchars((string) $n['contenu'], ENT_QUOTES, 'UTF-8') . '</span>'
            . '<span class="mt-0.5 block text-xs text-slate-500">' . htmlspecialchars(quandNotification($n['created_at']), ENT_QUOTES, 'UTF-8')
            . ($nonLue ? ' · <span class="font-semibold text-[#003b8e]">nouveau</span>' : '') . '</span></span>'
            . '</a></li>';
    }
    return $html . '</ul>';
}
