<?php
/* =========================================================
   Panneau « Proposition de l'IA » (actualité, newsletter)
   ---------------------------------------------------------
   Modèle 2 : la proposition s'affiche À CÔTÉ du formulaire ;
   rien ne change dans les champs tant que l'agent ne clique pas
   sur « Utiliser ». Bouton « Plus clair » sous le texte (modèle 3).
   Comportement : Agent-prenium/assets/js/redaction_ia.js ;
   serveur : Backend/Agent_API/rediger_ia.php.
   ========================================================= */

/**
 * @param string $type    actualite | newsletter
 * @param array  $cibles  champ proposé => id du champ du formulaire (ex. 'titre' => 'titre')
 */
function panneauRedactionIA(string $type, array $cibles, string $jeton): string
{
    $e = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $exemple = $type === 'newsletter'
        ? 'Marché de Noël place Royale du 1er au 24 décembre, patinoire gratuite le mercredi, concert à la cathédrale le 20 à 20 h…'
        : 'Mairie fermée le 24 décembre après-midi, réouverture le 26 à 8 h 30, urgences état civil : numéro d’astreinte…';
    return '<section id="redaction-ia" class="carte-agent ring-1 ring-violet-600/20" aria-labelledby="titre-redaction-ia"'
        . ' data-type="' . $e($type) . '" data-csrf="' . $e($jeton) . '" data-cibles="' . $e(json_encode($cibles)) . '">'
        . '<h2 id="titre-redaction-ia" class="titre-carte text-violet-800">Proposition de l’IA</h2>'
        . '<p class="mt-1 text-xs text-encre-500">Écrivez vos notes : l’IA propose un texte, vous reprenez ce que vous voulez, relisez et publiez vous-même.</p>'
        . '<label for="notes-ia" class="mt-3 block text-sm font-semibold text-encre-800">Vos notes</label>'
        . '<textarea id="notes-ia" rows="4" maxlength="4000" class="champ-agent mt-1 w-full resize-y text-sm" placeholder="' . $e($exemple) . '"></textarea>'
        . '<button type="button" data-proposer-ia class="mt-2 inline-flex cursor-pointer items-center gap-2 rounded-xl bg-violet-600 px-4 py-2 text-sm font-semibold text-white transition hover:bg-violet-700 disabled:opacity-60">Proposer un texte</button>'
        . '<p class="mt-2 text-xs text-encre-500">Les noms, e-mails et téléphones sont masqués avant l’envoi à l’IA : complétez les [crochets] vous-même.</p>'
        . '<div id="resultat-redaction-ia" class="mt-3" aria-live="polite"></div>'
        . '</section>';
}

/** Bouton « Plus clair » sous le champ texte : la version réécrite arrive dans le panneau. */
function boutonPlusClairIA(): string
{
    return '<button type="button" data-plus-clair-ia class="mt-2 inline-flex cursor-pointer items-center rounded-lg px-3 py-1 text-xs font-semibold text-violet-700 ring-1 ring-violet-600/30 transition hover:bg-violet-50 disabled:opacity-60">Plus clair (IA)</button>';
}
