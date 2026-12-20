document.addEventListener("DOMContentLoaded", () => {

    // Débogage côté navigateur uniquement : les fichiers .log du serveur ne sont pas accessibles par URL
    function jsLog(message) {
        console.log("[JS LOG] " + message);
    }

    jsLog("assistant.js chargé");

    const btn = document.getElementById("ia-agent-button");
    const win = document.getElementById("ia-agent-window");
    const closeBtn = document.getElementById("ia-close-btn");
    const sendBtn = document.getElementById("ia-send-btn");
    const input = document.getElementById("ia-input");
    const messages = document.getElementById("ia-messages");
    const loader = document.getElementById("ia-loader");

    if (!btn || !win || !closeBtn || !sendBtn || !input || !messages || !loader) {
        jsLog("Erreur: un élément HTML est introuvable");
        return;
    }

    btn.onclick = () => win.classList.remove("hidden");
    closeBtn.onclick = () => win.classList.add("hidden");

    /* ---------------------------------------------------------
       AUTO‑RESIZE DU CHAMP
    --------------------------------------------------------- */
    input.addEventListener("input", () => {
        input.style.height = "auto";
        input.style.height = input.scrollHeight + "px";
    });

    /* ---------------------------------------------------------
       FORMATAGE MARKDOWN → HTML, SANS RISQUE
       La réponse de l'IA peut recopier le texte d'un citoyen : tout
       est d'abord ÉCHAPPÉ (aucune balise venue de l'IA ou du citoyen
       n'est interprétée), puis seuls **gras** et les listes « - »
       sont transformés en balises que nous écrivons nous-mêmes.
    --------------------------------------------------------- */
    function echapper(texte) {
        return texte.replace(/&/g, "&amp;").replace(/</g, "&lt;").replace(/>/g, "&gt;")
                    .replace(/"/g, "&quot;").replace(/'/g, "&#39;");
    }

    function formatAIText(text) {
        const gras = ligne => echapper(ligne).replace(/\*\*(.+?)\*\*/g, "<strong>$1</strong>");
        let html = "";
        let dansListe = false;
        for (const ligne of String(text).split("\n")) {
            const puce = /^\s*[-•]\s+(.*)$/.exec(ligne);
            if (puce) {
                if (!dansListe) { html += "<ul>"; dansListe = true; }
                html += "<li>" + gras(puce[1]) + "</li>";
                continue;
            }
            if (dansListe) { html += "</ul>"; dansListe = false; }
            html += ligne.trim() === "" ? "<br>" : "<p>" + gras(ligne) + "</p>";
        }
        if (dansListe) html += "</ul>";
        return html;
    }

    /* ---------------------------------------------------------
       AJOUT D’UN MESSAGE
    --------------------------------------------------------- */
    function addMessage(text, type) {
        const div = document.createElement("div");
        div.className = type === "agent" ? "msg-agent" : "msg-ia";

        if (type === "ia") {
            div.innerHTML = formatAIText(text);
        } else {
            div.textContent = text;
        }

        messages.appendChild(div);
        messages.scrollTop = messages.scrollHeight;
        return div;
    }

    /* Message d'erreur : bulle rouge avec une croix (styles .msg-erreur dans assistant.css) */
    function afficherErreur(texte) {
        const div = document.createElement("div");
        div.className = "msg-ia msg-erreur";
        div.setAttribute("role", "alert");
        const span = document.createElement("span");
        span.textContent = texte;
        div.appendChild(span);
        if (window.iconeElement) div.prepend(iconeElement("croix"));
        messages.appendChild(div);
        messages.scrollTop = messages.scrollHeight;
    }

    /* ---------------------------------------------------------
       LOCK / UNLOCK
    --------------------------------------------------------- */
    function lockInput() {
        sendBtn.disabled = true;
        input.disabled = true;
        input.classList.add("disabled");
    }

    function unlockInput() {
        sendBtn.disabled = false;
        input.disabled = false;
        input.classList.remove("disabled");
        input.focus();
    }

    /* ---------------------------------------------------------
       EFFET DE FRAPPE IA (Markdown restauré)
    --------------------------------------------------------- */
    async function typeWriterEffect(text) {
        return new Promise(resolve => {
            const div = document.createElement("div");
            div.className = "msg-ia";
            messages.appendChild(div);

            let index = 0;
            let buffer = ""; // texte brut accumulé

            function type() {
                if (index < text.length) {
                    // 3 caractères par pas ; mise en forme appliquée en direct
                    // (formatAIText échappe tout le HTML d'abord : sans risque)
                    buffer += text.slice(index, index + 3);
                    index += 3;
                    div.innerHTML = formatAIText(buffer);
                    messages.scrollTop = messages.scrollHeight;
                    setTimeout(type, 12);
                } else {
                    div.innerHTML = formatAIText(buffer);
                    resolve(div);
                }
            }

            type();
        });
    }

    /* ---------------------------------------------------------
       ENVOI DU MESSAGE
    --------------------------------------------------------- */
    async function sendMessage() {
        const msg = input.value.trim();
        if (!msg || msg.length < 2) {
            jsLog("Message vide ou trop court");
            return;
        }

        jsLog("Message envoyé (" + msg.length + " caractères)");
        addMessage(msg, "agent");
        input.value = "";
        input.style.height = "40px";

        lockInput();
        loader.classList.remove("hidden");

        // Le serveur détermine lui-même l'agent et son service (session) :
        // on n'envoie que le message et le mode.
        const payload = {
            message: msg,
            action: "free_prompt"
        };

        // Jeton anti-CSRF : posé par le serveur sur le bouton de l'assistant (ou dans la page)
        const jeton = document.getElementById("ia-agent-button")?.dataset.csrf
            || document.querySelector('meta[name="csrf-token"]')?.content || "";

        let res;
        try {
            res = await fetch("../Backend/Agent_API/chat_agent.php", {
                method: "POST",
                credentials: "include",
                headers: {
                    "Content-Type": "application/json",
                    "X-CSRF-Token": jeton,
                    "X-Requested-With": "XMLHttpRequest" // erreurs renvoyées en JSON
                },
                body: JSON.stringify(payload)
            });
        } catch (e) {
            jsLog("Erreur fetch: " + e.message);
            loader.classList.add("hidden");
            afficherErreur("Impossible de joindre l'assistant IA. Vérifiez votre connexion puis réessayez.");
            unlockInput();
            return;
        }

        // On lit le texte UNE fois (le corps d'une réponse ne peut être lu qu'une seule fois)
        const texteBrut = await res.text();
        let data;
        try {
            data = JSON.parse(texteBrut);
        } catch (e) {
            jsLog("Erreur JSON: " + e.message);
            jsLog("Réponse brute: " + texteBrut.slice(0, 300));
            loader.classList.add("hidden");
            afficherErreur("Le serveur a renvoyé une réponse illisible (erreur HTTP " + res.status + "). Réessayez dans un instant.");
            unlockInput();
            return;
        }

        loader.classList.add("hidden");

        // Erreur de l'assistant ({error}) ou refus du serveur ({success:false, message} : session, jeton…)
        if (data.error || data.success === false) {
            afficherErreur(data.error || data.message || "La demande a été refusée.");
            unlockInput();
            return;
        }

        const bulle = await typeWriterEffect(data.response);
        afficherLiens(bulle, data.demandes, data.liens);

        unlockInput();
    }

    /* ---------------------------------------------------------
       LIENS SOUS LA RÉPONSE (fabriqués et vérifiés par le serveur :
       liens_agent_ia.php). Revérifiés ici : seule une page du portail
       agent est acceptée ; tout est écrit avec textContent.
    --------------------------------------------------------- */
    const ADRESSE_SURE = /^[a-z_]+\.php(\?id=\d{1,9})?$/;

    function afficherLiens(bulle, demandes, liens) {
        const bloc = document.createElement("div");
        bloc.className = "ia-liens";

        for (const d of Array.isArray(demandes) ? demandes : []) {
            if (!d || !ADRESSE_SURE.test(d.url)) continue;
            const a = document.createElement("a");
            a.className = "ia-carte-demande";
            a.href = d.url;
            const gauche = document.createElement("span");
            const numero = document.createElement("strong");
            numero.textContent = d.numero;
            gauche.append(numero, " · " + d.service);
            const statut = document.createElement("span");
            statut.className = "ia-statut " + String(d.classes || "").replace(/[^a-z0-9\-\/ ]/gi, "");
            statut.textContent = d.statut;
            const fleche = document.createElement("span");
            fleche.className = "ia-fleche";
            fleche.setAttribute("aria-hidden", "true");
            fleche.textContent = "→";
            a.setAttribute("aria-label", "Ouvrir la demande " + d.numero + " (" + d.statut + ")");
            a.append(gauche, statut, fleche);
            bloc.appendChild(a);
        }
        for (const l of Array.isArray(liens) ? liens : []) {
            if (!l || !ADRESSE_SURE.test(l.url)) continue;
            const a = document.createElement("a");
            a.className = "ia-lien-page";
            a.href = l.url;
            const texte = document.createElement("span");
            texte.textContent = "Ouvrir « " + l.titre + " »";
            const fleche = document.createElement("span");
            fleche.className = "ia-fleche";
            fleche.setAttribute("aria-hidden", "true");
            fleche.textContent = "→";
            a.append(texte, fleche);
            bloc.appendChild(a);
        }
        if (bloc.childElementCount === 0) return;
        bulle.after(bloc);
        messages.scrollTop = messages.scrollHeight;
    }

    sendBtn.onclick = sendMessage;

    /* ---------------------------------------------------------
       ENTRÉE = envoyer / SHIFT+ENTRÉE = nouvelle ligne
    --------------------------------------------------------- */
    input.addEventListener("keydown", function(e) {

        if (input.disabled) return;

        if (e.key === "Enter" && e.shiftKey) {
            return;
        }

        if (e.key === "Enter") {
            e.preventDefault();
            sendMessage();
        }
    });

});