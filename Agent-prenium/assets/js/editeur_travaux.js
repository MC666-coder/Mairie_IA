/* ============================================================
   ÉDITEUR DE CHANTIER (Agent-prenium/travaux_agent.php) — MapLibre
   ------------------------------------------------------------
   - Clic sur la carte : place le chantier (latitude / longitude) ;
     le repère se déplace aussi à la souris ; le curseur règle la zone.
   - « Dessiner la déviation » sur une ligne : chaque clic ajoute un
     point au tracé (Annuler le dernier point, Effacer, Terminer).
   - Arrêts à moins de 400 m : cases à cocher « non desservi ».
   Le serveur revérifie tout (traitement_travaux.php).
   Textes affichés : textContent uniquement.
============================================================ */
import * as maplibregl from '../../../Frontend/assets/vendor/maplibre/maplibre-gl.js';

maplibregl.setWorkerUrl(new URL('../../../Frontend/assets/vendor/maplibre/maplibre-gl-worker.js', import.meta.url).href);

const DONNEES = new URL('../../../Frontend/assets/data/', import.meta.url).href;
const STYLE = 'https://tiles.openfreemap.org/styles/positron';
const CENTRE_NANTES = [-1.5536, 47.2184];
const RAYON_ARRETS_M = 400;

const $ = (id) => document.getElementById(id);
const champLat = $('latitude');
const champLon = $('longitude');
const champRayon = $('rayon_m');
const zoneLignes = $('lignes');
const zoneArrets = $('arrets-proches');

let carte;
let marqueur = null;
let lignesGeo = null;
let arretsGeo = null;
let ligneEnDessin = null; // bloc .ligne-touchee en cours de dessin (sinon : on place le chantier)

/* ---------- Petites aides ---------- */
function distanceM([lon1, lat1], [lon2, lat2]) {
    const dx = (lon1 - lon2) * Math.cos(((lat1 + lat2) / 2) * Math.PI / 180) * 111320;
    const dy = (lat1 - lat2) * 110540;
    return Math.hypot(dx, dy);
}
function positionChantier() {
    const lat = parseFloat(champLat.value.replace(',', '.'));
    const lon = parseFloat(champLon.value.replace(',', '.'));
    return Number.isFinite(lat) && Number.isFinite(lon) ? [lon, lat] : null;
}
function cercle([lon, lat], rayonM, pas = 48) {
    const pts = [];
    const dLat = rayonM / 110540;
    const dLon = rayonM / (111320 * Math.cos(lat * Math.PI / 180));
    for (let i = 0; i <= pas; i++) {
        const a = (i / pas) * 2 * Math.PI;
        pts.push([lon + dLon * Math.cos(a), lat + dLat * Math.sin(a)]);
    }
    return { type: 'Feature', properties: {}, geometry: { type: 'Polygon', coordinates: [pts] } };
}
function couleurDe(numero) {
    const f = (lignesGeo?.features || []).find((x) => x.properties.ligne === numero);
    const c = f?.properties.couleur || '#D85A30';
    return /^#[0-9a-f]{6}$/i.test(c) ? c : '#D85A30';
}
function traceDe(bloc) {
    try {
        const t = JSON.parse(bloc.querySelector('.champ-trace').value || '[]');
        return Array.isArray(t) ? t : [];
    } catch { return []; }
}
function ecrireTrace(bloc, points) {
    bloc.querySelector('.champ-trace').value = points.length ? JSON.stringify(points.map(([x, y]) => [+x.toFixed(6), +y.toFixed(6)])) : '';
}

/* ---------- Affichage sur la carte ---------- */
function redessiner() {
    if (!carte?.getSource('zone')) return;
    const pos = positionChantier();
    $('valeur-rayon').textContent = champRayon.value;
    carte.getSource('zone').setData({ type: 'FeatureCollection', features: pos ? [cercle(pos, Number(champRayon.value))] : [] });

    const deviations = [];
    const points = [];
    const touchees = [];
    for (const bloc of zoneLignes.querySelectorAll('.ligne-touchee')) {
        const numero = bloc.querySelector('.champ-ligne').value;
        const effet = bloc.querySelector('.champ-effet').value;
        const trace = traceDe(bloc);
        const couleur = couleurDe(numero);
        if (numero) {
            for (const f of (lignesGeo?.features || []).filter((x) => x.properties.ligne === numero)) {
                touchees.push({ ...f, properties: { couleur, role: effet } });
            }
        }
        if (effet === 'deviee' && trace.length >= 2) {
            deviations.push({ type: 'Feature', properties: { couleur }, geometry: { type: 'LineString', coordinates: trace } });
        }
        if (bloc === ligneEnDessin) {
            trace.forEach((p, i) => points.push({ type: 'Feature', properties: { n: i + 1 }, geometry: { type: 'Point', coordinates: p } }));
        }
        // Bouton « Dessiner » seulement pour une ligne déviée ; état du tracé
        bloc.querySelector('.bouton-dessiner').hidden = effet !== 'deviee';
        bloc.querySelector('.etat-trace').textContent = effet !== 'deviee' ? ''
            : (trace.length >= 2 ? `Tracé : ${trace.length} points` : 'Pas encore de tracé');
        bloc.classList.toggle('ring-2', bloc === ligneEnDessin);
        bloc.classList.toggle('ring-marque-500', bloc === ligneEnDessin);
    }
    carte.getSource('touchees').setData({ type: 'FeatureCollection', features: touchees });
    carte.getSource('deviations').setData({ type: 'FeatureCollection', features: deviations });
    carte.getSource('points').setData({ type: 'FeatureCollection', features: points });
}

/** Repère du chantier (déplaçable). */
function placerRepere(pos, centrer = false) {
    if (!pos) return;
    if (!marqueur) {
        marqueur = new maplibregl.Marker({ color: '#EF9F27', draggable: true }).setLngLat(pos).addTo(carte);
        marqueur.on('dragend', () => {
            const { lng, lat } = marqueur.getLngLat();
            ecrirePosition([lng, lat]);
        });
    } else {
        marqueur.setLngLat(pos);
    }
    if (centrer) carte.easeTo({ center: pos, zoom: Math.max(carte.getZoom(), 15.5) });
}
function ecrirePosition([lon, lat]) {
    champLat.value = lat.toFixed(7);
    champLon.value = lon.toFixed(7);
    placerRepere([lon, lat]);
    listerArretsProches();
    redessiner();
}

/* ---------- Arrêts proches (cases à cocher) ---------- */
function listerArretsProches() {
    const pos = positionChantier();
    if (!arretsGeo || !pos) return;
    const coches = new Set([...zoneArrets.querySelectorAll('input:checked')].map((c) => c.value));
    const proches = arretsGeo.features
        .map((f) => ({ nom: f.properties.nom, d: distanceM(pos, f.geometry.coordinates) }))
        .filter((a) => a.d <= RAYON_ARRETS_M || coches.has(a.nom))
        .sort((a, b) => a.d - b.d);
    const vus = new Set();
    zoneArrets.replaceChildren();
    for (const a of proches) {
        if (vus.has(a.nom)) continue;
        vus.add(a.nom);
        const etiquette = document.createElement('label');
        etiquette.className = 'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-xs font-semibold ring-1 has-[:checked]:bg-red-50 has-[:checked]:text-red-800 has-[:checked]:ring-red-600/30 bg-white text-encre-700 ring-encre-900/10';
        const caseA = document.createElement('input');
        caseA.type = 'checkbox';
        caseA.name = 'arrets_fermes[]';
        caseA.value = a.nom;
        caseA.checked = coches.has(a.nom);
        caseA.className = 'accent-red-600';
        etiquette.append(caseA, document.createTextNode(` ${a.nom} · ${Math.round(a.d)} m`));
        zoneArrets.append(etiquette);
    }
    if (!vus.size) {
        const p = document.createElement('p');
        p.className = 'm-0 text-xs text-encre-500';
        p.textContent = 'Aucun arrêt à moins de 400 m.';
        zoneArrets.append(p);
    }
}

/* ---------- Mode dessin d'une déviation ---------- */
function changerMode(bloc) {
    ligneEnDessin = bloc;
    const numero = bloc?.querySelector('.champ-ligne').value;
    $('texte-mode').textContent = bloc
        ? `Déviation de la ligne ${numero || '?'} : cliquez sur la carte, point par point, dans le sens du trajet.`
        : 'Cliquez sur la carte pour placer le chantier.';
    $('outils-deviation').classList.toggle('hidden', !bloc);
    $('outils-deviation').classList.toggle('flex', Boolean(bloc));
    carte.getCanvas().style.cursor = bloc ? 'crosshair' : '';
    redessiner();
}

function ajouterLigne() {
    const n = Number(zoneLignes.dataset.prochain || 0);
    zoneLignes.dataset.prochain = String(n + 1);
    const modele = $('modele-ligne').innerHTML.replaceAll('__I__', String(n));
    zoneLignes.insertAdjacentHTML('beforeend', modele); // modèle écrit par le serveur (aucune donnée saisie)
    redessiner();
}

/* ---------- Démarrage ---------- */
async function demarrer() {
    [lignesGeo, arretsGeo] = await Promise.all([
        fetch(DONNEES + 'naolib-lignes.geojson').then((r) => (r.ok ? r.json() : null)).catch(() => null),
        fetch(DONNEES + 'naolib-arrets.geojson').then((r) => (r.ok ? r.json() : null)).catch(() => null),
    ]);
    const pos = positionChantier();
    carte = new maplibregl.Map({
        container: 'carte-editeur', style: STYLE, center: pos || CENTRE_NANTES, zoom: pos ? 16 : 14,
        attributionControl: false,
    });
    carte.on('error', (e) => console.warn('Éditeur de chantier :', e?.error?.message || e));
    carte.addControl(new maplibregl.NavigationControl(), 'bottom-right');
    carte.addControl(new maplibregl.AttributionControl({ compact: true }), 'bottom-left');

    carte.on('load', () => {
        carte.addSource('lignes', { type: 'geojson', data: lignesGeo || { type: 'FeatureCollection', features: [] } });
        for (const s of ['zone', 'touchees', 'deviations', 'points']) {
            carte.addSource(s, { type: 'geojson', data: { type: 'FeatureCollection', features: [] } });
        }
        carte.addLayer({ id: 'reseau', type: 'line', source: 'lignes', paint: { 'line-color': ['get', 'couleur'], 'line-opacity': 0.3, 'line-width': 2 } });
        carte.addLayer({ id: 'zone', type: 'fill', source: 'zone', paint: { 'fill-color': '#EF9F27', 'fill-opacity': 0.2 } });
        carte.addLayer({ id: 'zone-bord', type: 'line', source: 'zone', paint: { 'line-color': '#EF9F27', 'line-width': 1.5, 'line-dasharray': [2, 1.5] } });
        carte.addLayer({ id: 'touchees', type: 'line', source: 'touchees', layout: { 'line-cap': 'round', 'line-join': 'round' },
                         paint: { 'line-color': ['get', 'couleur'], 'line-width': 5, 'line-opacity': ['case', ['==', ['get', 'role'], 'deviee'], 0.35, 0.9] } });
        carte.addLayer({ id: 'deviations-bord', type: 'line', source: 'deviations', layout: { 'line-cap': 'round', 'line-join': 'round' },
                         paint: { 'line-color': '#ffffff', 'line-width': 9 } });
        carte.addLayer({ id: 'deviations', type: 'line', source: 'deviations', layout: { 'line-join': 'round' },
                         paint: { 'line-color': ['get', 'couleur'], 'line-width': 5, 'line-dasharray': [2, 1.2] } });
        carte.addLayer({ id: 'points', type: 'circle', source: 'points',
                         paint: { 'circle-radius': 6, 'circle-color': '#ffffff', 'circle-stroke-width': 3, 'circle-stroke-color': '#1D9E75' } });
        carte.addLayer({ id: 'points-num', type: 'symbol', source: 'points',
                         layout: { 'text-field': ['to-string', ['get', 'n']], 'text-size': 10, 'text-offset': [0, -1.4], 'text-font': ['Noto Sans Regular'] },
                         paint: { 'text-color': '#085041', 'text-halo-color': '#ffffff', 'text-halo-width': 1.5 } });
        placerRepere(pos);
        listerArretsProches();
        redessiner();
    });

    carte.on('click', (e) => {
        const point = [e.lngLat.lng, e.lngLat.lat];
        if (ligneEnDessin) {
            const trace = traceDe(ligneEnDessin);
            if (trace.length >= 300) return;
            trace.push(point);
            ecrireTrace(ligneEnDessin, trace);
            redessiner();
        } else {
            ecrirePosition(point);
        }
    });

    // Position saisie à la main
    for (const champ of [champLat, champLon]) {
        champ.addEventListener('change', () => { placerRepere(positionChantier(), true); listerArretsProches(); redessiner(); });
    }
    champRayon.addEventListener('input', redessiner);

    // Lignes touchées (délégation : les blocs ajoutés fonctionnent aussi)
    zoneLignes.addEventListener('change', redessiner);
    zoneLignes.addEventListener('click', (e) => {
        const bloc = e.target.closest('.ligne-touchee');
        if (!bloc) return;
        if (e.target.closest('.bouton-dessiner')) changerMode(bloc);
        if (e.target.closest('.bouton-retirer')) {
            if (bloc === ligneEnDessin) changerMode(null);
            bloc.remove();
            redessiner();
        }
    });
    $('ajouter-ligne').addEventListener('click', ajouterLigne);

    // Outils de dessin
    $('annuler-point').addEventListener('click', () => {
        if (!ligneEnDessin) return;
        const trace = traceDe(ligneEnDessin);
        trace.pop();
        ecrireTrace(ligneEnDessin, trace);
        redessiner();
    });
    $('effacer-trace').addEventListener('click', () => { if (ligneEnDessin) { ecrireTrace(ligneEnDessin, []); redessiner(); } });
    $('terminer-trace').addEventListener('click', () => changerMode(null));
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && ligneEnDessin) changerMode(null); });
}

demarrer();
