/* =========================================================
   Chatbot citoyen : l'accueil IA de la mairie
   ---------------------------------------------------------
   - Tous les textes sont insérés avec textContent (jamais innerHTML) :
     ni le citoyen ni l'IA ne peuvent injecter de code dans la page.
   - Quand l'IA prépare une demande, une carte s'affiche : le citoyen
     relit, modifie si besoin, puis confirme ou annule.
   - Si l'IA ne répond pas : boutons de repli (demande avec ce message,
     appeler l'accueil, réessayer). Si elle est en pause après plusieurs
     pannes (pause_ia.php) : bandeau et raccourcis dès l'ouverture.
     Le message n'est gardé que dans cet onglet (sessionStorage), pour
     remplir le formulaire « Créer une demande » ; rien n'est envoyé.
   - Mode « réponse simple » (Facile à lire et à comprendre) : interrupteur
     « Simple » pour toutes les réponses, ou bouton « Plus simple » sous une
     réponse (le serveur la relit dans la session par son numéro).
   ========================================================= */
document.addEventListener("DOMContentLoaded", () => {

    const loader = document.getElementById("ia-loading");
    const sendBtn = document.getElementById("send");
    const input = document.getElementById("chatbot-message");   // pas « message » : la page Créer une demande a déjà ce nom
    const chatWindow = document.getElementById("chat-window");
    // Jeton anti-CSRF : porté par la fenêtre du chat (assistant_ia.php)
    const jeton = document.getElementById("chatbot")?.dataset.jeton
        ?? document.querySelector('meta[name="csrf-token"]')?.content ?? "";

    if (!loader || !sendBtn || !input || !chatWindow) {
        return;
    }

    const fenetre = document.getElementById("chatbot");
    const panneauPause = document.getElementById("chatbot-pause");
    const reprise = document.getElementById("chatbot-pause-reprise");
    const telephone = fenetre?.dataset.telephone || "";
    // Carte « déjà signalé » d'une demande préparée (français, anglais, espagnol)
    const TEXTES_CONNU = {
        fr: { deja: "Déjà signalé : ", moi: "Vous l'avez déjà signalé : ", semaine: "Signalé cette semaine", avant: "Signalé ces dernières semaines",
              charge: "pris en charge", voir: "Voir ma demande", aussi: "Moi aussi, me prévenir", autre: "C'est un autre problème, envoyer" },
        en: { deja: "Already reported: ", moi: "You already reported this: ", semaine: "Reported this week", avant: "Reported in the last few weeks",
              charge: "being handled", voir: "See my request", aussi: "Me too, keep me informed", autre: "It's another problem, send" },
        es: { deja: "Ya señalado: ", moi: "Usted ya lo señaló: ", semaine: "Señalado esta semana", avant: "Señalado en las últimas semanas",
              charge: "en curso", voir: "Ver mi solicitud", aussi: "Yo también, avísenme", autre: "Es otro problema, enviar" }
    };
    const CLE_BROUILLON = "mairie_demande_brouillon";   // lu par nouvelle_demande.js
    let finPause = 0;
    let minuteur = null;
    let dernierEtat = 0;

    /* ---------------------------------------------------------
       Réponses simples : interrupteur, bouton, mise en page aérée
    --------------------------------------------------------- */
    const CLE_SIMPLE = "mairie_assistant_simple";
    const btnSimple = document.getElementById("chatbot-simple");
    const modeleIcones = document.getElementById("chatbot-icones-simple");
    let modeSimple = false;
    try { modeSimple = sessionStorage.getItem(CLE_SIMPLE) === "1"; } catch (e) { /* stockage refusé */ }

    function majInterrupteur() {
        btnSimple?.setAttribute("aria-pressed", modeSimple ? "true" : "false");
        fenetre?.classList.toggle("chatbot-mode-simple", modeSimple);
    }
    btnSimple?.addEventListener("click", () => {
        modeSimple = !modeSimple;
        try { sessionStorage.setItem(CLE_SIMPLE, modeSimple ? "1" : "0"); } catch (e) { /* stockage refusé */ }
        majInterrupteur();
    });
    majInterrupteur();

    // Petite icône selon les mots de la ligne (repère visuel, le texte reste la référence)
    const ICONES_LIGNE = [
        [/urgen|danger|\b(112|15|17|18)\b|pompier|samu/i, "alerte"],
        // mots entiers (« mai » ne doit pas reconnaître « mairie »)
        [/(?<!\p{L})(rendez-vous|date|lundi|mardi|mercredi|jeudi|vendredi|samedi|dimanche|janvier|février|mars|avril|mai|juin|juillet|août|septembre|octobre|novembre|décembre)(?!\p{L})/iu, "calendrier"],
        [/heure|horaire|ouvert|fermé|\d+\s?h\b|\d+h\d+/i, "horloge"],
        [/appel|téléphon|\d{2} \d{2} \d{2}/i, "telephone"],
        [/€|euro|gratuit|payant|prix|coût|tarif/i, "euro"],
        [/photo|carte d.identité|passeport|pièce|justificatif|document|formulaire|dossier/i, "carte-identite"],
        [/\bbus\b|tram|ligne|arrêt|naolib/i, "bus"],
        [/domicile|facture|logement|maison|adresse/i, "maison"],
        [/école|cantine|enfant|crèche/i, "ecole"],
        [/e-mail|courriel|courrier|lettre/i, "courrier"],
        [/allez|rendez-vous à|guichet|accueil|mairie annexe|rue |place /i, "position"],
        [/site|en ligne|internet|ants|page/i, "fleche-droite"]
    ];
    function iconeLigne(ligne) {
        const trouve = ICONES_LIGNE.find(([motif]) => motif.test(ligne));
        const nom = trouve ? trouve[1] : "valide";
        const span = modeleIcones?.content.querySelector('[data-icone="' + nom + '"]');
        return span ? span.cloneNode(true) : document.createElement("span");
    }

    /** Écrit un texte simple dans une bulle : une ligne = une idée, avec son icône. */
    function rendreSimple(bulle, texte, etiquette) {
        bulle.textContent = "";
        bulle.classList.add("message-simple");
        bulle.style.whiteSpace = "normal";
        if (etiquette) {
            const tag = document.createElement("span");
            tag.className = "etiquette-simple";
            tag.textContent = etiquette;
            bulle.appendChild(tag);
        }
        String(texte).split("\n").map(l => l.trim()).filter(Boolean).forEach(l => {
            const ligne = document.createElement("div");
            ligne.className = "ligne-simple";
            const mots = document.createElement("span");
            mots.textContent = l;                     // texte brut, jamais de HTML
            ligne.append(iconeLigne(l), mots);
            bulle.appendChild(ligne);
        });
    }

    /** Bouton « Plus simple » sous une réponse normale. */
    function boutonPlusSimple(apres, numero, langue) {
        const bouton = document.createElement("button");
        bouton.type = "button";
        bouton.className = "bouton-plus-simple";
        bouton.textContent = "Plus simple";
        bouton.setAttribute("aria-label", "Reformuler cette réponse plus simplement");
        bouton.addEventListener("click", () => {
            if (finPause > Date.now()) return;
            bouton.disabled = true;
            bouton.textContent = "Je simplifie…";
            fetch("../Backend/chatbot/send_message.php", {
                method: "POST",
                headers: entetes,
                body: JSON.stringify({ simplifier: numero })
            })
            .then(lireJson)
            .then(data => {
                if (data.simple) {
                    const bulle = document.createElement("div");
                    bulle.className = "message bot-message";
                    bulle.dir = "auto";
                    if (data.langue || langue) bulle.lang = data.langue || langue;
                    rendreSimple(bulle, data.response, "Version simple");
                    bouton.replaceWith(bulle);
                    chatWindow.scrollTop = chatWindow.scrollHeight;
                    return;
                }
                if (data.indisponible && data.pause > 0) afficherPause(Number(data.pause));
                bouton.disabled = false;
                bouton.textContent = "Plus simple";
                addMessage(data.response ?? "La version simple n'est pas disponible.", "bot");
            })
            .catch(() => {
                bouton.disabled = false;
                bouton.textContent = "Plus simple";
                addMessage("La version simple n'est pas disponible pour le moment.", "bot");
            });
        });
        apres.after(bouton);
        chatWindow.scrollTop = chatWindow.scrollHeight;
    }

    const entetes = {
        "Content-Type": "application/json",
        "Accept": "application/json",
        "X-CSRF-Token": jeton
    };

    // Suggestions de l'accueil : un clic envoie la question
    document.getElementById("chat-suggestions")?.addEventListener("click", e => {
        const bouton = e.target.closest("button[data-suggestion]");
        if (bouton) {
            sendMessage(bouton.dataset.suggestion);
        }
    });

    /* ---------------------------------------------------------
       IA en pause : bandeau + raccourcis, champ fermé jusqu'à la reprise
    --------------------------------------------------------- */
    function afficherPause(secondes) {
        if (!panneauPause) return;
        finPause = secondes > 0 ? Date.now() + secondes * 1000 : 0;
        const enPause = finPause > 0;
        panneauPause.hidden = !enPause;
        fenetre.classList.toggle("chatbot-en-pause", enPause);
        input.disabled = enPause;
        input.placeholder = enPause ? "Assistant en pause…" : input.dataset.placeholder;
        clearInterval(minuteur);
        if (!enPause) {
            attente(false);
            return;
        }
        sendBtn.disabled = true;
        const majReprise = () => {
            const reste = Math.max(0, Math.ceil((finPause - Date.now()) / 60000));
            reprise.textContent = reste > 1
                ? "Nouvel essai automatique dans " + reste + " min."
                : "Nouvel essai automatique dans moins d’une minute.";
            if (Date.now() >= finPause) {
                afficherPause(0);       // fin de la pause : on rouvre le champ (le serveur réessaiera l'IA)
            }
        };
        majReprise();
        minuteur = setInterval(majReprise, 15000);
    }

    /* État lu à l'ouverture de la fenêtre (au plus toutes les 30 s) */
    function lireEtat() {
        if (Date.now() - dernierEtat < 30000) return;
        dernierEtat = Date.now();
        fetch("../Backend/chatbot/etat_assistant.php", { headers: { "Accept": "application/json" } })
            .then(r => r.json())
            .then(d => afficherPause(Number(d.pause) || 0))
            .catch(() => {});           // état inconnu : l'assistant reste utilisable
    }
    input.dataset.placeholder = input.placeholder;
    document.getElementById("ia-toggle-btn")?.addEventListener("click", lireEtat);
    if (new URLSearchParams(location.search).get("assistant") === "ouvert") lireEtat();

    /* ---------------------------------------------------------
       L'IA n'a pas répondu : 3 boutons sous le message
    --------------------------------------------------------- */
    function afficherRepli(texte) {
        retirerChoix();
        const bloc = document.createElement("div");
        bloc.className = "choix-demande repli-assistant";

        const demande = document.createElement("a");
        demande.href = "nouvelle_demande.php";
        demande.textContent = "Faire une demande avec ce message";
        demande.addEventListener("click", () => {
            try { sessionStorage.setItem(CLE_BROUILLON, texte.slice(0, 2000)); } catch (e) { /* stockage refusé : formulaire vide */ }
        });
        bloc.appendChild(demande);

        if (telephone) {
            const appel = document.createElement("a");
            appel.href = "tel:" + telephone.replace(/[^\d+]/g, "");
            appel.className = "secondaire";
            appel.textContent = "Appeler l’accueil · " + telephone;
            bloc.appendChild(appel);
        }

        const reessayer = document.createElement("button");
        reessayer.type = "button";
        reessayer.className = "secondaire";
        reessayer.textContent = finPause > Date.now() ? "Réessayer après la pause" : "Réessayer";
        reessayer.addEventListener("click", () => {
            if (finPause > Date.now()) {
                reessayer.textContent = "L’assistant est encore en pause";
                return;
            }
            bloc.remove();
            sendMessage(texte, true);
        });
        bloc.appendChild(reessayer);

        chatWindow.appendChild(bloc);
        chatWindow.scrollTop = chatWindow.scrollHeight;
    }

    sendBtn.addEventListener("click", () => sendMessage());
    input.addEventListener("keydown", e => {
        if (e.key === "Enter") {
            e.preventDefault();
            sendMessage();
        }
    });

    /**
     * Envoie le texte saisi, ou un texte imposé (bouton de choix).
     */
    function sendMessage(texteImpose, nouvelEssai) {
        const text = (texteImpose ?? input.value).trim();
        if (text.length === 0 || sendBtn.disabled || finPause > Date.now()) {
            return;
        }

        // Dès le premier message, les suggestions de l'accueil disparaissent
        document.getElementById("chat-suggestions")?.remove();
        if (!nouvelEssai) {
            addMessage(text, "user");
        }
        if (texteImpose === undefined) {
            input.value = "";
        }
        retirerChoix();
        attente(true);

        fetch("../Backend/chatbot/send_message.php", {
            method: "POST",
            headers: entetes,
            body: JSON.stringify({ message: text, simple: modeSimple })
        })
        .then(lireJson)
        .then(data => {
            attente(false);
            const bulle = addMessage(data.response ?? data.message ?? "Réponse invalide du serveur.", "bot", data.langue);
            if (data.indisponible) {
                if (data.pause > 0) afficherPause(Number(data.pause));
                afficherRepli(text);
                return;
            }
            if (data.simple) {
                rendreSimple(bulle, data.response, "");
            }
            if (Array.isArray(data.liens) && data.liens.length) {
                afficherLiens(bulle, data.liens);
            }
            // « Plus simple » sous une réponse normale (pas sous une carte de demande)
            if (!data.simple && Number.isInteger(data.reponse_id) && !data.brouillon) {
                boutonPlusSimple(bulle, data.reponse_id, data.langue);
            }
            if (data.brouillon) {
                afficherBrouillon(data.brouillon);
            } else if (data.choix) {
                afficherChoix(data.choix, data.langue);
            }
        })
        .catch(erreur => {
            attente(false);
            addMessage("L'assistant ne répond pas pour le moment. Votre message est gardé : choisissez une autre façon de joindre la mairie." + codeErreur(erreur), "bot");
            afficherRepli(text);
        });
    }

    /* ---------------------------------------------------------
       Choix du citoyen : faire sa demande lui-même ou la faire
       préparer par l'assistant
    --------------------------------------------------------- */
    function afficherChoix(choix, langue) {
        retirerChoix();

        const bloc = document.createElement("div");
        bloc.className = "choix-demande";
        bloc.dir = "auto";
        if (langue) {
            bloc.lang = langue;
        }

        const assistant = document.createElement("button");
        assistant.type = "button";
        assistant.textContent = choix.assistant;

        const moiMeme = document.createElement("button");
        moiMeme.type = "button";
        moiMeme.className = "secondaire";
        moiMeme.textContent = choix.moi_meme;

        // L'assistant prépare la demande : le choix lui est envoyé comme un message
        assistant.addEventListener("click", () => sendMessage(choix.assistant));

        // Le citoyen la fait lui-même : on lui montre où aller
        moiMeme.addEventListener("click", () => {
            retirerChoix();
            addMessage(choix.moi_meme, "user", langue);
            const bulle = addMessage(choix.ou_aller ||
                "Vous pouvez faire votre demande vous-même depuis la page « Créer une demande », accessible dans le menu en haut du portail.",
                "bot", langue);
            const lien = document.createElement("a");
            lien.href = "nouvelle_demande.php";
            lien.className = "lien-creer-demande";
            lien.textContent = choix.lien || "Ouvrir la page Créer une demande";
            bulle.appendChild(document.createElement("br"));
            bulle.appendChild(lien);
        });

        bloc.append(assistant, moiMeme);
        chatWindow.appendChild(bloc);
        chatWindow.scrollTop = chatWindow.scrollHeight;
    }

    /* ---------------------------------------------------------
       Liens proposés par l'assistant (pages du site ou sites
       officiels), déjà vérifiés par le serveur (liensReponseIA).
       Textes insérés avec textContent ; on revérifie le protocole.
    --------------------------------------------------------- */
    function afficherLiens(bulle, liens) {
        const bloc = document.createElement("div");
        bloc.className = "liens-assistant";
        liens.slice(0, 3).forEach(l => {
            if (typeof l.url !== "string" || typeof l.titre !== "string") return;
            if (l.externe ? !l.url.startsWith("https://") : !/^[A-Za-z_-]+\.php(\?[a-z_]+=\d+)?$/.test(l.url)) return;
            const a = document.createElement("a");
            a.href = l.url;
            a.textContent = l.titre + (l.externe ? " ↗" : "");
            if (l.externe) {
                a.target = "_blank";
                a.rel = "noopener noreferrer";
                a.setAttribute("aria-label", l.titre + " (site officiel, nouvel onglet)");
            }
            bloc.appendChild(a);
        });
        if (bloc.childElementCount) {
            bulle.appendChild(bloc);
            chatWindow.scrollTop = chatWindow.scrollHeight;
        }
    }

    function retirerChoix() {
        chatWindow.querySelectorAll(".choix-demande").forEach(b => b.remove());
    }

    /* Lit la réponse JSON du serveur. Si le serveur renvoie autre chose
       (page d'erreur Apache, accès refusé...), on garde le code HTTP pour
       pouvoir l'afficher : sans lui, impossible de savoir ce qui a échoué. */
    function lireJson(res) {
        return res.json().catch(() => {
            throw new Error("HTTP " + res.status);
        });
    }

    function codeErreur(erreur) {
        return erreur && /^HTTP \d+$/.test(erreur.message) ? ` (erreur technique : ${erreur.message})` : "";
    }

    function attente(active) {
        loader.style.display = active ? "flex" : "none";
        sendBtn.disabled = active || finPause > Date.now();
    }

    function addMessage(text, sender, langue) {
        const msg = document.createElement("div");
        msg.classList.add("message", sender === "user" ? "user-message" : "bot-message");
        msg.textContent = text;               // texte brut, retours à la ligne gérés en CSS
        msg.style.whiteSpace = "pre-line";
        msg.dir = "auto";                     // arabe, hébreu, persan... de droite à gauche
        if (langue) {
            msg.lang = langue;                // bonne prononciation par les lecteurs d'écran
        }
        chatWindow.appendChild(msg);
        chatWindow.scrollTop = chatWindow.scrollHeight;
        return msg;
    }

    /* ---------------------------------------------------------
       Carte de confirmation d'une demande préparée par l'IA
    --------------------------------------------------------- */
    function afficherBrouillon(b) {
        // Une seule carte active à la fois
        chatWindow.querySelectorAll(".brouillon-demande").forEach(c => c.remove());

        // Libellés traduits par l'IA dans la langue du citoyen (français par défaut)
        const t = Object.assign({
            entete: "Votre demande (à vérifier avant l'envoi)",
            service: "Service",
            priorite: "Priorité : " + b.priorite,
            aide: "Vous pouvez corriger ce texte. Rien n'est envoyé tant que vous n'avez pas confirmé.",
            confirmer: "Confirmer l'envoi",
            annuler: "Annuler"
        }, b.interface || {});

        const carte = document.createElement("div");
        carte.className = "brouillon-demande";
        carte.dir = "auto";
        if (b.langue) {
            carte.lang = b.langue;
        }

        const titre = document.createElement("strong");
        titre.textContent = t.entete;
        carte.appendChild(titre);

        const infos = document.createElement("p");
        infos.className = "brouillon-infos";
        infos.textContent = `${t.service} : ${b.service} · ${t.priorite}`;
        carte.appendChild(infos);

        const zone = document.createElement("textarea");
        zone.value = b.description;
        zone.rows = 5;
        zone.maxLength = 2000;
        zone.dir = "auto";
        zone.setAttribute("aria-label", t.entete);
        carte.appendChild(zone);

        const aide = document.createElement("p");
        aide.className = "brouillon-aide";
        aide.textContent = t.aide;
        carte.appendChild(aide);

        // Même problème déjà signalé au même endroit (signalement_connu.php)
        const c = b.connu;
        const m = TEXTES_CONNU[b.langue] || TEXTES_CONNU.fr;
        if (c) {
            const bloc = document.createElement("div");
            bloc.className = "brouillon-connu";
            if (!TEXTES_CONNU[b.langue]) bloc.lang = "fr";
            const fort = document.createElement("strong");
            fort.textContent = (c.ma_demande ? m.moi : m.deja) + c.lieu;
            const suite = document.createElement("p");
            suite.textContent = (c.recent ? m.semaine : m.avant) + (c.en_charge ? " · " + m.charge : "");
            bloc.append(fort, suite);
            if (c.ma_demande) {
                const lien = document.createElement("a");
                lien.href = "details_demande.php?id=" + Number(c.ma_demande);
                lien.textContent = m.voir;
                bloc.appendChild(lien);
            }
            carte.appendChild(bloc);
        }

        const boutons = document.createElement("div");
        boutons.className = "brouillon-boutons";
        if (c && !c.ma_demande) {
            const aussi = document.createElement("button");
            aussi.type = "button";
            aussi.textContent = m.aussi;
            aussi.addEventListener("click", () => envoyerConfirmation(carte, { description: zone.value, moi_aussi: true }, b.langue));
            boutons.appendChild(aussi);
        }
        const confirmer = document.createElement("button");
        confirmer.type = "button";
        confirmer.textContent = c ? m.autre : t.confirmer;
        if (c) confirmer.className = "secondaire";
        const annuler = document.createElement("button");
        annuler.type = "button";
        annuler.className = "secondaire";
        annuler.textContent = t.annuler;
        boutons.append(confirmer, annuler);
        carte.appendChild(boutons);

        confirmer.addEventListener("click", () => envoyerConfirmation(carte, { description: zone.value }, b.langue));
        annuler.addEventListener("click", () => envoyerConfirmation(carte, { annuler: true }, b.langue));

        chatWindow.appendChild(carte);
        chatWindow.scrollTop = chatWindow.scrollHeight;
    }

    function envoyerConfirmation(carte, corps, langue) {
        carte.querySelectorAll("button, textarea").forEach(el => el.disabled = true);

        fetch("../Backend/chatbot/confirmer_demande.php", {
            method: "POST",
            headers: entetes,
            body: JSON.stringify(corps)
        })
        .then(lireJson)
        .then(data => {
            if (data.success) {
                carte.remove();
                // Prévient le tableau de bord (tableau_citoyen.js) de se mettre à jour
                if (data.demande_id) {
                    document.dispatchEvent(new CustomEvent("demande:creee", { detail: { id: data.demande_id } }));
                }
            } else {
                carte.querySelectorAll("button, textarea").forEach(el => el.disabled = false);
            }
            addMessage(data.message ?? "Réponse invalide du serveur.", "bot", langue);
        })
        .catch(erreur => {
            carte.querySelectorAll("button, textarea").forEach(el => el.disabled = false);
            addMessage("La demande n'a pas pu être envoyée. Merci de réessayer." + codeErreur(erreur), "bot");
        });
    }
});
