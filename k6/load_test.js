import http from 'k6/http';
import { check, sleep } from 'k6';
import { Trend } from 'k6/metrics';

const base = __ENV.BASE_URL || 'http://tpmongo-php';
const listeDuree = new Trend('liste_duree', true);

function manuscriptId(response) {
    const match = (response.body || '').match(/get\.php\?id=([a-f0-9]{24})/i);
    return match ? match[1] : null;
}

export default function () {
    const liste = http.get(`${base}/app.php`);
    listeDuree.add(liste.timings.duration);
    check(liste, { 'liste affichée': (r) => r.status === 200 });

    const page2 = http.get(`${base}/app.php?page=2`);
    listeDuree.add(page2.timings.duration);
    check(page2, { 'page 2 affichée': (r) => r.status === 200 });

    const id = manuscriptId(liste);
    if (check(id, { 'fiche disponible dans la liste': (value) => value !== null })) {
        const fiche = http.get(`${base}/get.php?id=${id}`);
        check(fiche, { 'fiche affichée': (r) => r.status === 200 });
    }

    if (__ITER % 5 === 0) {
        const titre = `k6-${Date.now()}-${__VU}-${__ITER}`;
        const ajout = http.post(`${base}/create.php`, { titre }, { redirects: 0 });

        if (check(ajout, { 'ajout accepté': (r) => r.status === 302 })) {
            const recherche = http.get(`${base}/app.php?q=${encodeURIComponent(titre)}`);
            const testId = manuscriptId(recherche);
            const trouve = recherche.status === 200 &&
                (recherche.body || '').includes(titre) &&
                testId !== null;

            if (check(trouve, { 'manuscrit de test retrouvé': (value) => value })) {
                const suppression = http.get(`${base}/delete.php?id=${testId}`, {
                    redirects: 0,
                });
                check(suppression, { 'suppression acceptée': (r) => r.status === 302 });
            }
        }
    }

    sleep(1);
}