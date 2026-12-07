/*
 * Saját HTML-es landing hídja (a befoglaló oldalon fut, a platform saját kódja).
 *
 * A landing HTML-je lezárt keretben fut, hálózatra nem küldhet. Adatot csak
 * postMessage-dzsel ad át (window.mbh.submit / track a keretben). Ez a modul:
 *  - csak a saját keretétől fogad üzenetet,
 *  - a beküldésből csak az engedélyezett mezőket továbbítja, méretkorláttal,
 *  - hozzáteszi a nyelvet, az UTM-paramétereket és (előnézetben) a tesztjelzőt,
 *  - a szerver válaszát (siker vagy mezőpontos hibák) visszaküldi a keretnek,
 *  - a mérési eseményeket engedélylista alapján a dataLayer-be teszi.
 */

const FIELDS = [
    'first_name', 'email', 'phone', 'party_size', 'arrival_date', 'message',
    'callback', 'consent_privacy', 'consent_marketing',
    'answers', 'segment', 'score', 'result_key', 'result_summary', 'plan',
];
const UTM = ['utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term'];
const MAX_BYTES = 64000;

const frame = document.querySelector('[data-mbh-frame]');
const config = JSON.parse(document.getElementById('mbh-config')?.textContent || '{}');
let busy = false;

function reply(id, body) {
    // A keret eredete átlátszatlan („null”), ezért '*' – a válasz nem tartalmaz titkot.
    frame.contentWindow?.postMessage({ mbh: 1, id, ...body }, '*');
}

function payloadFrom(input) {
    const payload = {};
    if (input && typeof input === 'object') {
        for (const key of FIELDS) {
            if (input[key] !== undefined) payload[key] = input[key];
        }
    }
    const params = new URLSearchParams(location.search);
    for (const key of UTM) {
        const value = params.get(key);
        if (value) payload[key] = value.slice(0, 100);
    }
    payload.locale = config.locale;
    if (config.test_token) payload.test_token = config.test_token;

    return payload;
}

async function submit(id, input) {
    if (busy) {
        reply(id, { ok: false, message: 'Az előző küldés még folyamatban van.', errors: {} });
        return;
    }

    const body = JSON.stringify(payloadFrom(input));
    if (body.length > MAX_BYTES) {
        reply(id, { ok: false, message: 'Túl sok adat egyszerre.', errors: {} });
        return;
    }

    busy = true;
    try {
        const response = await fetch(config.action, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body,
        });
        const data = await response.json().catch(() => ({}));

        if (response.ok) {
            track('lead');
            reply(id, { ok: true, result: data.result ?? null });
        } else if (response.status === 422) {
            reply(id, { ok: false, message: data.message || 'Ellenőrizd a megadott adatokat.', errors: data.errors || {} });
        } else if (response.status === 429) {
            reply(id, { ok: false, message: 'Túl sok próbálkozás. Kérjük, próbáld újra pár perc múlva.', errors: {} });
        } else {
            reply(id, { ok: false, message: 'Most nem sikerült elküldeni. Kérjük, próbáld újra.', errors: {} });
        }
    } catch {
        reply(id, { ok: false, message: 'Nincs internetkapcsolat, vagy a szerver nem érhető el.', errors: {} });
    } finally {
        busy = false;
    }
}

function track(event, value = null) {
    if (!(config.events || []).includes(event)) return;
    (window.dataLayer = window.dataLayer || []).push({ event, value: typeof value === 'string' ? value.slice(0, 100) : null });
}

if (frame) {
    window.addEventListener('message', (event) => {
        if (event.source !== frame.contentWindow) return;
        const data = event.data;
        if (!data || data.mbh !== 1) return;

        if (data.type === 'submit' && Number.isInteger(data.id)) {
            submit(data.id, data.payload);
        } else if (data.type === 'track' && typeof data.event === 'string') {
            if (data.event !== 'lead') track(data.event, data.value);
        }
    });
}
