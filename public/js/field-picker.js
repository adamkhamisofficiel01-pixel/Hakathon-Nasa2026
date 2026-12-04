/*
 * Field picker shared by the rotation planner and the land check (markup: resources/views/partials/field-picker).
 * A preset city → GET /api/location; a map pin or "use my location" → POST /api/field (snapped to the NASA grid,
 * data fetched if new). Calls onBusy() when a request starts and onField(data) with {city, soil, fallback}.
 * Plain JS + Leaflet (CDN).
 */
window.FieldPicker = function FieldPicker({ onBusy, onField }) {
    const $ = (id) => document.getElementById(id);
    const mapEl = $('field-map');
    const cfg = JSON.parse(mapEl.dataset.picker);
    const fieldStatus = $('field-status');
    const citySel = $('city');
    const fill = (tpl, params) => Object.entries(params).reduce((s, [k, v]) => s.split(':' + k).join(v), tpl);
    let map = null;
    let pin = null;

    function status(text, busy) {
        fieldStatus.hidden = !text;
        fieldStatus.textContent = text || '';
        fieldStatus.classList.toggle('busy', !!busy);
    }

    function initMap() {
        const b = cfg.bounds;
        map = L.map('field-map', { scrollWheelZoom: false, maxBounds: [[b.lat_min - 2, b.lon_min - 3], [b.lat_max + 2, b.lon_max + 3]] })
            .setView([32.2, -6.8], 6);
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            maxZoom: 13,
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        }).addTo(map);

        // Preset cities as small dots: a click picks the city.
        cfg.cities.forEach((c) => {
            L.circleMarker([c.lat, c.lon], { radius: 5, weight: 1, className: 'city-dot' })
                .bindTooltip(c.name, { direction: 'top' })
                .on('click', (e) => {
                    L.DomEvent.stopPropagation(e);
                    citySel.value = c.id;
                    pickCity();
                })
                .addTo(map);
        });

        map.on('click', (e) => pickPoint(e.latlng.lat, e.latlng.lng));
    }

    function setPin(lat, lon) {
        if (!map) return;
        if (pin) pin.setLatLng([lat, lon]);
        else pin = L.marker([lat, lon], { keyboard: false }).addTo(map);
    }

    async function getJson(url, opts = {}) {
        const res = await fetch(url, { headers: { Accept: 'application/json', ...(opts.headers || {}) }, ...opts });
        let data = {};
        try { data = await res.json(); } catch (e) { /* non-JSON error page */ }
        if (!res.ok) {
            const first = data.errors && Object.values(data.errors)[0];
            throw new Error((first && first[0]) || data.message || cfg.t.generic);
        }
        return data;
    }

    async function pickCity() {
        if (!citySel.value) return;
        const opt = citySel.selectedOptions[0];
        setPin(+opt.dataset.lat, +opt.dataset.lon);
        status(cfg.t.loading, true);
        onBusy();
        try {
            setField(await getJson(cfg.urls.location + '?city_id=' + encodeURIComponent(citySel.value)));
        } catch (err) {
            status(err.message);
        }
    }

    async function pickPoint(lat, lon) {
        setPin(lat, lon);
        status(cfg.t.fieldLoading, true);
        onBusy();
        try {
            const data = await getJson(cfg.urls.field, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content },
                body: JSON.stringify({ lat, lon }),
            });
            setField(data);
        } catch (err) {
            status(err.message);
        }
    }

    function setField(data) {
        // A field (non-preset) gets its own option so the select reflects it.
        let opt = citySel.querySelector(`option[value="${data.city.id}"]`);
        if (!opt) {
            opt = document.createElement('option');
            opt.textContent = data.city.name;
            opt.value = data.city.id;
            opt.dataset.lat = data.city.lat;
            opt.dataset.lon = data.city.lon;
            citySel.insertBefore(opt, citySel.options[1]);
        }
        citySel.value = data.city.id;
        status((data.fallback ? data.fallback.notice + ' ' : '') + fill(cfg.t.fieldReady, { name: data.city.name }));
        $('field-note').hidden = false;
        onField(data);
    }

    citySel.addEventListener('change', pickCity);

    $('locate').addEventListener('click', () => {
        if (!navigator.geolocation) return status(cfg.t.geoError);
        status(cfg.t.locating, true);
        navigator.geolocation.getCurrentPosition(
            (p) => {
                if (map) map.setView([p.coords.latitude, p.coords.longitude], 9);
                pickPoint(p.coords.latitude, p.coords.longitude);
            },
            () => status(cfg.t.geoError),
            { enableHighAccuracy: false, timeout: 15000 },
        );
    });

    initMap();

    return {
        pickCity,
        hasCity: () => !!citySel.value,
        invalidate: () => map && setTimeout(() => map.invalidateSize(), 50),
    };
};
