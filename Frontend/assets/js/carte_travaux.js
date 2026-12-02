/* ============================================================
   CARTE DES TRAVAUX (Frontend/travaux.php) — MapLibre GL
   ------------------------------------------------------------
   - 3 fonds OpenFreeMap : « clair » (positron), « nuit » (dark),
     « 3D » (liberty : immeubles en relief, carte inclinée).
   - Lignes Naolib (assets/data/naolib-lignes.geojson) aux couleurs
     officielles ; pour le chantier choisi : la ligne déviée (trajet
     habituel en pointillés gris), sa déviation animée, la ligne
     conseillée en surbrillance, les arrêts non desservis barrés.
   - Interrupteur « Trajet habituel / Pendant les travaux ».
   Données des chantiers : JSON dans la page (#donnees-travaux).
   Textes affichés : toujours via textContent (jamais innerHTML de données).
============================================================ */
import * as maplibregl from '../vendor/maplibre/maplibre-gl.js';

// Le « worker » de MapLibre est servi par le site lui-même (CSP « 'self' »)
maplibregl.setWorkerUrl(new URL('../vendor/maplibre/maplibre-gl-worker.js', import.meta.url).href);

const STYLES = {
    clair:  'https://tiles.openfreemap.org/styles/positron',
    nuit:   'https://tiles.openfreemap.org/styles/dark',
    relief: 'https://tiles.openfreemap.org/styles/liberty',
};
const CENTRE_NANTES = [-1.5536, 47.2184];
const COULEUR_CHANTIER = '#EF9F27';
const ATTRIBUTION_NAOLIB = 'Lignes : <a href="https://data.nantesmetropole.fr/" target="_blank" rel="noopener">Naolib – Nantes Métropole</a> (ODbL)';
const SANS_ANIMATION = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

const donnees = JSON.parse(document.getElementById('donnees-travaux')?.textContent || '{"chantiers":[]}');
const chantiers = donnees.chantiers || [];
const couleurs = donnees.couleurs || {};

let carte;
let styleActuel = 'clair';
let choisi = null;          // chantier affiché
let modeTravaux = true;     // true : « pendant les travaux », false : « trajet habituel »
let lignesGeo = null;       // réseau Naolib (GeoJSON)
let arretsGeo = null;
let marqueursArrets = [];
let animation = null;

/* ---------- Petites aides ---------- */
const lire = (cle, defaut) => { try { return localStorage.getItem(cle) || defaut; } catch { return defaut; } };
const ecrire = (cle, valeur) => { try { localStorage.setItem(cle, valeur); } catch { /* stockage indisponible */ } };
const normaliser = (t) => (t || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/[^a-z0-9]+/g, ' ').trim();
const couleurLigne = (ligne) => (couleurs[ligne] || ['#475569', '#ffffff']);
const COULEUR_SURE = /^#[0-9a-f]{6}$/i;
const sure = (c, defaut) => (COULEUR_SURE.test(c) ? c : defaut);

function element(balise, classe, texte) {
    const el = document.createElement(balise);
    if (classe) el.className = classe;
    if (texte !== undefined) el.textContent = texte;
    return el;
}

/** Cercle (polygone) de rayon r mètres autour d'un point : la zone du chantier. */
function cercle([lon, lat], rayonM, pas = 48) {
    const points = [];
    const dLat = rayonM / 110540;
    const dLon = rayonM / (111320 * Math.cos(lat * Math.PI / 180));
    for (let i = 0; i <= pas; i++) {
        const a = (i / pas) * 2 * Math.PI;
        points.push([lon + dLon * Math.cos(a), lat + dLat * Math.sin(a)]);
    }
    return { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [points] } };
}

/** Motif hachuré orange (zone de chantier), dessiné dans un petit canevas. */
function motifHachures() {
    const taille = 16;
    const canevas = document.createElement('canvas');
    canevas.width = canevas.height = taille;
    const ctx = canevas.getContext('2d');
    ctx.fillStyle = 'rgba(239,159,39,0.18)';
    ctx.fillRect(0, 0, taille, taille);
    ctx.strokeStyle = 'rgba(239,159,39,0.85)';
    ctx.lineWidth = 2;
    ctx.beginPath();
    ctx.moveTo(-2, taille + 2); ctx.lineTo(taille + 2, -2);
    ctx.moveTo(-2, 4); ctx.lineTo(4, -2);
    ctx.moveTo(taille - 4, taille + 2); ctx.lineTo(taille + 2, taille - 4);
    ctx.stroke();
    return ctx.getImageData(0, 0, taille, taille);
}

/* ---------- Couches ajoutées sur le fond (à refaire à chaque changement de style) ---------- */
function ajouterCouches() {
    const nuit = styleActuel === 'nuit';
    if (!carte.hasImage('hachures')) carte.addImage('hachures', motifHachures());

    carte.addSource('lignes', { type: 'geojson', data: lignesGeo || { type: 'FeatureCollection', features: [] } });
    carte.addSource('zones', { type: 'geojson', data: { type: 'FeatureCollection', features: chantiers.map((c) => cercle(c.position, c.rayon_m)) } });
    carte.addSource('selection', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
    carte.addSource('deviation', { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });

    // Tout le réseau, discret
    carte.addLayer({
        id: 'reseau', type: 'line', source: 'lignes',
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: {
            'line-color': ['get', 'couleur'],
            'line-opacity': nuit ? 0.45 : 0.32,
            'line-width': ['interpolate', ['linear'], ['zoom'], 11, 1, 15, 2.5, 18, 4],
        },
    });

    // Zones de chantier hachurées
    carte.addLayer({ id: 'zones-fond', type: 'fill', source: 'zones', paint: { 'fill-pattern': 'hachures', 'fill-opacity': 0.9 } });
    carte.addLayer({ id: 'zones-bord', type: 'line', source: 'zones', paint: { 'line-color': COULEUR_CHANTIER, 'line-width': 1.5, 'line-dasharray': [2, 1.5] } });

    // Lignes touchées / conseillées du chantier choisi
    carte.addLayer({ // halo des lignes conseillées
        id: 'selection-halo', type: 'line', source: 'selection', filter: ['==', ['get', 'role'], 'conseillee'],
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: { 'line-color': ['get', 'couleur'], 'line-width': 14, 'line-opacity': 0.28, 'line-blur': 6 },
    });
    // Ligne touchée « coupée » pendant les travaux : pointillés gris (couche à part)
    carte.addLayer({
        id: 'selection-coupee', type: 'line', source: 'selection', filter: ['==', ['get', 'role'], 'coupee'],
        layout: { 'line-join': 'round', 'line-cap': 'butt' },
        paint: { 'line-color': nuit ? '#9ca3af' : '#94a3b8', 'line-width': 3.5, 'line-dasharray': [1.4, 1.6] },
    });
    // Ligne en couleur officielle (trajet habituel, ou ligne conseillée)
    carte.addLayer({
        id: 'selection-bord', type: 'line', source: 'selection', filter: ['!=', ['get', 'role'], 'coupee'],
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: { 'line-color': nuit ? '#1e2229' : '#ffffff', 'line-width': 8 },
    });
    carte.addLayer({
        id: 'selection', type: 'line', source: 'selection', filter: ['!=', ['get', 'role'], 'coupee'],
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: { 'line-color': ['get', 'couleur'], 'line-width': 5 },
    });

    // Déviation : bord + trait animé
    carte.addLayer({
        id: 'deviation-bord', type: 'line', source: 'deviation',
        layout: { 'line-join': 'round', 'line-cap': 'round' },
        paint: { 'line-color': nuit ? '#1e2229' : '#ffffff', 'line-width': 10 },
    });
    carte.addLayer({
        id: 'deviation', type: 'line', source: 'deviation',
        layout: { 'line-join': 'round', 'line-cap': 'butt' },
        paint: { 'line-color': ['get', 'couleur'], 'line-width': 6, 'line-dasharray': [2, 1.2] },
    });

    // Arrêts du réseau à fort zoom
    if (arretsGeo) {
        carte.addSource('arrets', { type: 'geojson', data: arretsGeo });
        carte.addLayer({
            id: 'arrets', type: 'circle', source: 'arrets', minzoom: 14.5,
            paint: {
                'circle-radius': 3.5, 'circle-color': nuit ? '#1e2229' : '#ffffff',
                'circle-stroke-width': 1.5, 'circle-stroke-color': nuit ? '#9ca3af' : '#64748b',
            },
        });
    }
    afficherChantier(choisi, false);
}

/* ---------- Chantier choisi : lignes, déviation, arrêts fermés, fiche ---------- */
function featuresLigne(ligne) {
    return (lignesGeo?.features || []).filter((f) => f.properties.ligne === ligne);
}

function afficherChantier(chantier, deplacer = true) {
    choisi = chantier;
    const selection = [];
    const deviations = [];

    if (chantier) {
        for (const l of chantier.lignes) {
            const [couleur] = couleurLigne(l.ligne);
            for (const f of featuresLigne(l.ligne)) {
                // Pendant les travaux, une ligne déviée ou interrompue est montrée « coupée » (pointillés gris)
                const role = l.effet === 'conseillee' ? 'conseillee' : (modeTravaux ? 'coupee' : 'normale');
                if (l.effet === 'conseillee' && !modeTravaux) continue; // ligne conseillée : seulement pendant les travaux
                selection.push({ ...f, properties: { ...f.properties, role, couleur: sure(couleur, '#475569') } });
            }
            if (modeTravaux && l.effet === 'deviee' && Array.isArray(l.trace)) {
                deviations.push({ type: 'Feature', properties: { couleur: sure(couleur, '#D85A30') }, geometry: { type: 'LineString', coordinates: l.trace } });
            }
        }
    }

    if (carte?.getSource('selection')) {
        carte.getSource('selection').setData({ type: 'FeatureCollection', features: selection });
        carte.getSource('deviation').setData({ type: 'FeatureCollection', features: deviations });
    }
    placerArretsFermes();
    remplirFiche();
    animerDeviation(deviations.length > 0);

    document.querySelectorAll('[data-chantier]').forEach((b) =>
        b.setAttribute('aria-pressed', String(chantier && Number(b.dataset.chantier) === chantier.id)));

    if (chantier && deplacer && carte) {
        carte.flyTo({ center: chantier.position, zoom: 16, speed: 1.2, essential: true,
                      ...(styleActuel === 'relief' ? { pitch: 55, bearing: -17 } : {}) });
    }
}

/** Pointillés qui avancent dans le sens de la déviation. */
const ETAPES_POINTILLES = [[0, 2, 1.2], [0.4, 2, 0.8], [0.8, 2, 0.4], [1.2, 2, 0], [0, 0.4, 2, 0.8], [0, 0.8, 2, 0.4]];
function animerDeviation(actif) {
    if (animation) { clearInterval(animation); animation = null; }
    if (!actif || SANS_ANIMATION || !carte) return;
    let etape = 0;
    animation = setInterval(() => {
        if (!carte.getLayer('deviation')) return;
        etape = (etape + 1) % ETAPES_POINTILLES.length;
        carte.setPaintProperty('deviation', 'line-dasharray', ETAPES_POINTILLES[etape]);
    }, 90);
}

/** Arrêts non desservis : rond barré rouge (marqueur HTML, au-dessus de tout). */
function placerArretsFermes() {
    marqueursArrets.forEach((m) => m.remove());
    marqueursArrets = [];
    if (!choisi || !modeTravaux || !arretsGeo || !carte) return;
    const voulus = new Set(choisi.arrets_fermes.map(normaliser));
    for (const f of arretsGeo.features) {
        if (!voulus.has(normaliser(f.properties.nom))) continue;
        const el = element('div', 'arret-ferme');
        el.setAttribute('role', 'img');
        el.setAttribute('aria-label', `Arrêt non desservi : ${f.properties.nom}`);
        el.title = `${f.properties.nom} : non desservi`;
        marqueursArrets.push(new maplibregl.Marker({ element: el }).setLngLat(f.geometry.coordinates).addTo(carte));
    }
}

/** Fiche du chantier : titre, dates, lignes touchées, interrupteur avant / pendant. */
function remplirFiche() {
    const fiche = document.getElementById('fiche-chantier');
    if (!fiche) return;
    fiche.replaceChildren();
    if (!choisi) { fiche.hidden = true; return; }
    fiche.hidden = false;

    const haut = element('div', 'flex items-start justify-between gap-3');
    const bloc = element('div', 'min-w-0');
    bloc.append(element('p', 'm-0 text-sm font-bold text-slate-900', choisi.titre));
    bloc.append(element('p', 'm-0 mt-0.5 text-xs text-slate-500', `${choisi.rue} · du ${dateFr(choisi.date_debut)} au ${dateFr(choisi.date_fin)}`));
    const fermer = element('button', 'grid size-8 shrink-0 cursor-pointer place-items-center rounded-full border-0 bg-slate-100 text-slate-600 hover:bg-slate-200', '✕');
    fermer.type = 'button';
    fermer.setAttribute('aria-label', 'Fermer la fiche du chantier');
    fermer.addEventListener('click', () => afficherChantier(null, false));
    haut.append(bloc, fermer);
    fiche.append(haut);

    if (choisi.lignes.length) {
        // Interrupteur « Trajet habituel / Pendant les travaux »
        const inter = element('div', 'mt-3 inline-flex rounded-full bg-slate-100 p-1');
        inter.setAttribute('role', 'group');
        inter.setAttribute('aria-label', 'Comparer les trajets');
        for (const [valeur, texte] of [[false, 'Trajet habituel'], [true, 'Pendant les travaux']]) {
            const b = element('button', 'cursor-pointer rounded-full border-0 px-3 py-1 text-xs font-bold transition ' +
                (modeTravaux === valeur ? 'bg-white text-slate-900 shadow-sm' : 'bg-transparent text-slate-500'), texte);
            b.type = 'button';
            b.setAttribute('aria-pressed', String(modeTravaux === valeur));
            b.addEventListener('click', () => { modeTravaux = valeur; afficherChantier(choisi, false); });
            inter.append(b);
        }
        fiche.append(inter);

        const liste = element('ul', 'm-0 mt-3 grid list-none gap-2 p-0');
        for (const l of choisi.lignes) {
            const [fond, texte] = couleurLigne(l.ligne);
            const li = element('li', 'flex items-start gap-2 text-xs text-slate-700');
            const pastille = element('span', 'shrink-0 rounded-full px-2 py-0.5 text-[11px] font-extrabold', l.ligne);
            pastille.style.background = sure(fond, '#475569');
            pastille.style.color = sure(texte, '#ffffff');
            const libelle = { deviee: 'Déviée', interrompue: 'Interrompue', conseillee: 'Conseillée' }[l.effet] || l.effet;
            const corps = element('span', 'min-w-0');
            corps.append(element('strong', 'font-semibold text-slate-900', libelle + (l.minutes_en_plus ? ` · +${l.minutes_en_plus} min` : '')));
            if (l.message) corps.append(element('span', 'block text-slate-600', l.message));
            li.append(pastille, corps);
            liste.append(li);
        }
        fiche.append(liste);
    } else {
        fiche.append(element('p', 'm-0 mt-3 text-xs text-slate-600', choisi.impact));
    }
}

function dateFr(iso) {
    const [a, m, j] = iso.split('-').map(Number);
    return new Date(a, m - 1, j).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short' });
}

/* ---------- Marqueurs des chantiers (cône + halo qui pulse) ---------- */
function placerChantiers() {
    for (const c of chantiers) {
        const el = element('button', 'marqueur-chantier' + (c.statut === 'a_venir' ? ' a-venir' : ''));
        el.type = 'button';
        el.setAttribute('aria-label', `Chantier : ${c.titre}`);
        el.append(element('span', 'halo'));
        const icone = element('span', 'icone-chantier');
        icone.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false"><path d="M12 3 20 20H4Z" fill="#fff"/><rect x="8" y="11" width="8" height="2.2" fill="#EF9F27"/><rect x="6.6" y="15.2" width="10.8" height="2.2" fill="#EF9F27"/></svg>';
        el.append(icone);
        el.addEventListener('click', (e) => { e.stopPropagation(); afficherChantier(c); });
        new maplibregl.Marker({ element: el, anchor: 'center' }).setLngLat(c.position).addTo(carte);
    }
}

/* ---------- Styles de carte ---------- */
function changerStyle(nom) {
    if (!STYLES[nom] || nom === styleActuel) return;
    styleActuel = nom;
    ecrire('carte_travaux_style', nom);
    document.querySelectorAll('.bouton-style').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.style === nom)));
    carte.setStyle(STYLES[nom]);
    carte.once('style.load', ajouterCouches);
    // En 3D, on se rapproche du chantier pour voir les immeubles en relief
    carte.easeTo(nom === 'relief'
        ? { pitch: 55, bearing: -17, zoom: Math.max(carte.getZoom(), 16.2), ...(choisi ? { center: choisi.position } : {}), duration: 1200 }
        : { pitch: 0, bearing: 0, duration: 700 });
}

/* ---------- Démarrage ---------- */
async function demarrer() {
    const conteneur = document.getElementById('carte-travaux');
    if (!conteneur) return;

    styleActuel = STYLES[lire('carte_travaux_style', 'clair')] ? lire('carte_travaux_style', 'clair') : 'clair';
    document.querySelectorAll('.bouton-style').forEach((b) => {
        b.setAttribute('aria-pressed', String(b.dataset.style === styleActuel));
        b.addEventListener('click', () => changerStyle(b.dataset.style));
    });

    [lignesGeo, arretsGeo] = await Promise.all([
        fetch('assets/data/naolib-lignes.geojson').then((r) => (r.ok ? r.json() : null)).catch(() => null),
        fetch('assets/data/naolib-arrets.geojson').then((r) => (r.ok ? r.json() : null)).catch(() => null),
    ]);

    // Chantier affiché d'abord : celui demandé dans l'adresse (?chantier=3), sinon le premier qui touche les transports
    const demande = Number(new URLSearchParams(location.search).get('chantier'));
    const premier = chantiers.find((c) => c.id === demande) || chantiers.find((c) => c.lignes.length) || chantiers[0];

    carte = new maplibregl.Map({
        container: conteneur,
        style: STYLES[styleActuel],
        center: premier?.position || CENTRE_NANTES,
        zoom: styleActuel === 'relief' ? 16.2 : 14.2,
        pitch: styleActuel === 'relief' ? 55 : 0,
        bearing: styleActuel === 'relief' ? -17 : 0,
        maxPitch: 70,
        attributionControl: false,
        cooperativeGestures: false,
    });
    // Problème de chargement (fond de carte, tuiles…) : visible dans la console, sans bloquer la page
    carte.on('error', (e) => console.warn('Carte des travaux :', e?.error?.message || e));
    carte.addControl(new maplibregl.NavigationControl({ visualizePitch: true }), 'top-right');
    carte.addControl(new maplibregl.AttributionControl({ compact: true, customAttribution: ATTRIBUTION_NAOLIB }), 'bottom-right');
    carte.on('style.load', function premierChargement() {
        carte.off('style.load', premierChargement);
        // Crédits repliés (bouton « i ») pour ne pas cacher la carte, surtout sur téléphone
        conteneur.querySelector('.maplibregl-ctrl-attrib')?.classList.remove('maplibregl-compact-show');
        ajouterCouches();
        placerChantiers();
        // Toute la zone des chantiers à l'écran
        if (chantiers.length > 1 && styleActuel !== 'relief') {
            const lons = chantiers.map((c) => c.position[0]);
            const lats = chantiers.map((c) => c.position[1]);
            carte.fitBounds([[Math.min(...lons), Math.min(...lats)], [Math.max(...lons), Math.max(...lats)]],
                            { padding: 90, maxZoom: 15.5, duration: 0 });
        }
        if (premier) afficherChantier(premier, Boolean(demande));
    });

    document.querySelectorAll('[data-chantier]').forEach((b) => b.addEventListener('click', () => {
        const c = chantiers.find((x) => x.id === Number(b.dataset.chantier));
        if (c) {
            afficherChantier(c);
            if (window.matchMedia('(max-width: 1023px)').matches) conteneur.scrollIntoView({ behavior: SANS_ANIMATION ? 'auto' : 'smooth', block: 'start' });
        }
    }));
}

demarrer();
