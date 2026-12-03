<?php
/* =========================================================
   NEWSLETTER — règles communes
   ---------------------------------------------------------
   Inscription en DEUX temps (double confirmation, preuve du
   consentement RGPD) : le formulaire enregistre l'adresse « à
   confirmer » et envoie un lien ; seules les adresses confirmées
   reçoivent les lettres. Chaque lettre contient un lien personnel
   « Se désinscrire » (et l'en-tête List-Unsubscribe des messageries).

   Jeton : clé aléatoire de 64 caractères propre à chaque abonné,
   gardée en clair car elle sert à construire ses liens à chaque envoi ;
   elle ne permet QUE de confirmer ou de supprimer cette inscription.

   Utilisé par : Frontend/traitement_newletter.php, confirmer_newsletter.php,
   desinscription_newsletter.php, et les pages agent *newsletter*.
   ========================================================= */

require_once __DIR__ . '/../Config/app.php';   // url_app(), NOM_COMMUNE
require_once __DIR__ . '/sendMail.php';

const NEWSLETTER_LIMITES = ['sujet' => 150, 'contenu' => 20000];
const NEWSLETTER_NON_CONFIRMEE_JOURS = 30; // adresses jamais confirmées : effacées ensuite

function nouveauJetonNewsletter(): string
{
    return bin2hex(random_bytes(32));
}

/** Jeton valide (64 caractères hexadécimaux) ou null. */
function jetonNewsletterValide(mixed $jeton): ?string
{
    return is_string($jeton) && preg_match('/^[a-f0-9]{64}$/', $jeton) ? $jeton : null;
}

/** Abonné par son jeton, ou null. */
function abonneParJeton(PDO $pdo, string $jeton): ?array
{
    $stmt = $pdo->prepare("SELECT id, nom_complet, email, confirme_le FROM newsletter_subscribers WHERE jeton = ?");
    $stmt->execute([$jeton]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Nombre d'abonnés confirmés et d'adresses encore à confirmer. */
function compteursNewsletter(PDO $pdo): array
{
    $n = $pdo->query("SELECT COALESCE(SUM(confirme_le IS NOT NULL), 0) AS confirmes,
                             COALESCE(SUM(confirme_le IS NULL), 0) AS a_confirmer
                      FROM newsletter_subscribers")->fetch(PDO::FETCH_ASSOC);
    return ['confirmes' => (int) $n['confirmes'], 'a_confirmer' => (int) $n['a_confirmer']];
}

/** Efface les inscriptions jamais confirmées depuis plus de 30 jours (minimisation RGPD). */
function purgerNewsletterNonConfirmees(PDO $pdo): void
{
    $pdo->exec("DELETE FROM newsletter_subscribers WHERE confirme_le IS NULL
                AND created_at < NOW() - INTERVAL " . NEWSLETTER_NON_CONFIRMEE_JOURS . " DAY");
}

/** E-mail « Confirmez votre inscription ». */
function envoyerConfirmationNewsletter(string $email, string $nom, string $jeton): bool
{
    $lien = url_app('Frontend/confirmer_newsletter.php?jeton=' . $jeton);
    $commune = htmlspecialchars(NOM_COMMUNE, ENT_QUOTES, 'UTF-8');
    $html = '<p>Bonjour ' . htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') . ',</p>'
          . '<p>Vous avez demandé à recevoir la newsletter de la mairie de ' . $commune . '.</p>'
          . '<p><a href="' . htmlspecialchars($lien, ENT_QUOTES, 'UTF-8') . '">Confirmer mon inscription</a></p>'
          . '<p>Si vous n’êtes pas à l’origine de cette demande, ignorez cet e-mail : vous ne recevrez rien.</p>';
    return sendMail($email, 'Confirmez votre inscription à la newsletter', $html);
}

/* ---------------------------------------------------------
   Lettres
--------------------------------------------------------- */

function lettreParId(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare("SELECT * FROM newsletter_lettres WHERE id = ?");
    $stmt->execute([$id]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/** Vérifie sujet et texte. Retourne [données, saisie, erreur ou '']. */
function lireFormulaireLettre(array $post): array
{
    $saisie = [];
    foreach (['sujet', 'contenu'] as $champ) {
        $valeur = $post[$champ] ?? '';
        $saisie[$champ] = is_string($valeur) ? trim(str_replace("\r\n", "\n", $valeur)) : '';
    }
    if ($saisie['sujet'] === '' || $saisie['contenu'] === '') {
        return [null, $saisie, 'L’objet et le texte de la lettre sont obligatoires.'];
    }
    if (preg_match('/[\r\n]/', $saisie['sujet'])) {
        return [null, $saisie, 'L’objet doit tenir sur une seule ligne.'];
    }
    foreach (NEWSLETTER_LIMITES as $champ => $max) {
        if (mb_strlen($saisie[$champ], 'UTF-8') > $max) {
            return [null, $saisie, ($champ === 'sujet' ? 'L’objet' : 'Le texte') . " dépasse $max caractères."];
        }
    }
    return [$saisie, $saisie, ''];
}

/**
 * Corps HTML de la lettre (styles en ligne : les messageries ignorent les feuilles de style).
 * Texte saisi par l'agent échappé ; une ligne vide = nouveau paragraphe.
 * $lienDesinscription : lien personnel de l'abonné (ou '#' pour un aperçu).
 */
function corpsLettre(string $sujet, string $contenu, string $lienDesinscription): string
{
    $commune = htmlspecialchars(NOM_COMMUNE, ENT_QUOTES, 'UTF-8');
    $paragraphes = '';
    foreach (preg_split('/\n\s*\n/', trim($contenu)) as $bloc) {
        if (trim($bloc) !== '') {
            $paragraphes .= '<p style="margin:0 0 14px;font-size:15px;line-height:1.6;color:#1e293b">'
                          . nl2br(htmlspecialchars(trim($bloc), ENT_QUOTES, 'UTF-8')) . '</p>';
        }
    }
    $site = htmlspecialchars(url_app('Frontend/index.php'), ENT_QUOTES, 'UTF-8');
    return '<div style="background:#f1f5f9;padding:24px 12px;font-family:Arial,Helvetica,sans-serif">'
        . '<div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:14px;overflow:hidden">'
        . '<div style="background:#003b8e;padding:18px 24px;color:#ffffff;font-size:13px">Mairie de <strong style="font-size:16px">' . $commune . '</strong> · Newsletter</div>'
        . '<div style="padding:24px">'
        . '<h1 style="margin:0 0 16px;font-size:22px;line-height:1.3;color:#0f172a">' . htmlspecialchars($sujet, ENT_QUOTES, 'UTF-8') . '</h1>'
        . $paragraphes
        . '<p style="margin:20px 0 0"><a href="' . $site . '" style="color:#003b8e;font-weight:bold">Voir le site de la mairie</a></p>'
        . '</div>'
        . '<div style="padding:16px 24px;background:#f8fafc;color:#64748b;font-size:12px;line-height:1.5">'
        . 'Vous recevez cet e-mail car vous êtes inscrit à la newsletter de la mairie de ' . $commune . '. '
        . '<a href="' . htmlspecialchars($lienDesinscription, ENT_QUOTES, 'UTF-8') . '" style="color:#64748b">Se désinscrire</a>'
        . '</div></div></div>';
}

/** Lien « Se désinscrire » personnel d'un abonné. */
function lienDesinscription(string $jeton): string
{
    return url_app('Frontend/desinscription_newsletter.php?jeton=' . $jeton);
}

/**
 * Envoie la lettre à tous les abonnés confirmés. Retourne [envoyés, échecs].
 * Un abonné sans jeton (inscrit avant la migration 024) en reçoit un d'abord.
 */
function envoyerLettreAuxAbonnes(PDO $pdo, array $lettre): array
{
    @set_time_limit(0); // une petite commune : quelques centaines d'adresses au plus
    $abonnes = $pdo->query("SELECT id, email, jeton FROM newsletter_subscribers
                            WHERE confirme_le IS NOT NULL AND email IS NOT NULL ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
    $envoyes = $echecs = 0;
    $ajoutJeton = $pdo->prepare("UPDATE newsletter_subscribers SET jeton = ? WHERE id = ? AND jeton IS NULL");
    foreach ($abonnes as $a) {
        if (!filter_var($a['email'], FILTER_VALIDATE_EMAIL)) {
            $echecs++;
            continue;
        }
        $jeton = jetonNewsletterValide($a['jeton']);
        if ($jeton === null) {
            $jeton = nouveauJetonNewsletter();
            $ajoutJeton->execute([$jeton, $a['id']]);
        }
        $lien = lienDesinscription($jeton);
        $ok = sendMail($a['email'], $lettre['sujet'], corpsLettre($lettre['sujet'], $lettre['contenu'], $lien),
                       ['List-Unsubscribe: <' . $lien . '>']);
        $ok ? $envoyes++ : $echecs++;
    }
    return [$envoyes, $echecs];
}
