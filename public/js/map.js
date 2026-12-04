/*
 * Trend map: one circle per city, coloured by its trend per decade (GET /api/trends/map, database only).
 * Temperature uses a sequential scale (yellow → dark red), rainfall a diverging one (brown = drier, green = wetter).
 * Trends that are not significant (p ≥ 0.05) are drawn pale with a dashed outline, so the map stays honest.
 * Clicking a city opens a popup: its trend view, or "plan a rotation here" (/planner?city=id).
 */
(() => {
    const $ = (id) => document.getElementById(id);
    const nf = (opts) => new Intl.NumberFormat(NM.locale + '-u-nu-latn', opts);
    const signed = (v, d) => nf({ signDisplay: 'exceptZero', minimumFractionDigits: d, maximumFractionDigits: d }).format(v);

    // Colours come from the CSS tokens in app.css (no hex values here).
    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue('--' + name).trim();
    const UI = { ink: token('ink'), muted: token('muted'), line: token('line') };

    // Colour scales: list of stops evenly spread over [min, max]; values outside are clamped.
    // Temperature: warm half of the reserved data scale (sequential). Rainfall: brown (drier) → green (wetter).
    const SCALES = {
        temperature: { min: 0, max: 0.4, stops: [6, 7, 8, 9, 10].map((i) => token('div-' + i)), unit: '°C', digits: 2, key: 'slope_per_decade' },
        precipitation: { min: -10, max: 10, stops: [1, 2, 3, 4, 5].map((i) => token('wet-' + i)), unit: '%', digits: 1, key: 'pct_per_decade' },
    };

    const hex = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
    function colour(value, s) {
        const t = Math.max(0, Math.min(1, (value - s.min) / (s.max - s.min))) * (s.stops.length - 1);
        const i = Math.min(Math.floor(t), s.stops.length - 2);
        const a = hex(s.stops[i]);
        const b = hex(s.stops[i + 1]);
        return 'rgb(' + a.map((v, k) => Math.round(v + (b[k] - v) * (t - i))).join(',') + ')';
    }

    const map = L.map('map', { scrollWheelZoom: false }).setView([31.5, -7.5], 5);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 10,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
    }).addTo(map);

    const layer = L.layerGroup().addTo(map);
    let cities = [];
    let metric = 'temperature';

    // Legend: gradient bar with min / max labels.
    const legend = L.control({ position: 'bottomright' });
    legend.onAdd = () => {
        const div = L.DomUtil.create('div', 'legend');
        div.dir = NM.rtl ? 'rtl' : 'ltr';
        return div;
    };
    legend.addTo(map);

    function drawLegend() {
        const s = SCALES[metric];
        const div = document.querySelector('.legend');
        div.innerHTML = '';
        const title = document.createElement('strong');
        title.textContent = metric === 'temperature' ? NM.t.temp : NM.t.rain;
        const bar = document.createElement('div');
        bar.className = 'legend-bar';
        bar.style.background = `linear-gradient(to right, ${s.stops.join(',')})`;
        const ticks = document.createElement('div');
        ticks.className = 'legend-ticks';
        ticks.dir = 'ltr';
        // End ticks are "or beyond" because values outside the range are clamped to the end colours.
        [s.min, (s.min + s.max) / 2, s.max].forEach((v, i) => {
            const span = document.createElement('span');
            const text = signed(v, metric === 'temperature' ? 1 : 0);
            span.textContent = i === 2 ? '≥ ' + text : i === 0 && s.min < 0 ? '≤ ' + text : text;
            ticks.appendChild(span);
        });
        div.append(title, bar, ticks);
    }

    function label(c) {
        const d = c[metric];
        if (!d) return `${c.name} — ${NM.t.noData}`;
        const s = SCALES[metric];
        return `${c.name}: ${signed(d[s.key], s.digits)} ${s.unit} — ${NM.t.badges[d.confidence]} (${NM.t.pLabel} = ${nf({ maximumSignificantDigits: 2 }).format(d.p_value)})`;
    }

    // Popup: the city's trend and a door to the planner for that location.
    function popup(c) {
        const div = document.createElement('div');
        div.className = 'map-popup';
        div.dir = NM.rtl ? 'rtl' : 'ltr';
        const title = document.createElement('strong');
        title.textContent = c.name;
        const trend = document.createElement('a');
        trend.href = `${NM.cityUrl}?city=${c.id}`;
        trend.textContent = NM.t.open;
        const plan = document.createElement('a');
        plan.href = `${NM.plannerUrl}?city=${c.id}`;
        plan.className = 'btn btn-accent';
        plan.textContent = NM.t.plan;
        div.append(title, trend, plan);
        return div;
    }

    function draw() {
        const s = SCALES[metric];
        layer.clearLayers();

        cities.forEach((c) => {
            const d = c[metric];
            const significant = d && d.confidence !== 'none';
            const marker = L.circleMarker([c.lat, c.lon], {
                radius: 11,
                fillColor: d && d[s.key] !== null ? colour(d[s.key], s) : UI.line,
                fillOpacity: significant ? 0.9 : 0.35,
                color: significant ? UI.ink : UI.muted,
                weight: significant ? 1.5 : 2,
                dashArray: significant ? null : '3 4',
            });
            marker.bindTooltip(label(c), { direction: 'top' });
            marker.bindPopup(() => popup(c));
            marker.addTo(layer);
        });

        // Accessible ranking under the map, fastest change first.
        const ranked = cities.filter((c) => c[metric]).sort((a, b) =>
            metric === 'temperature' ? b[metric][s.key] - a[metric][s.key] : Math.abs(b[metric][s.key]) - Math.abs(a[metric][s.key]));
        const list = $('ranking');
        list.innerHTML = '';
        ranked.forEach((c) => {
            const d = c[metric];
            const li = document.createElement('li');
            li.dataset.conf = d.confidence;
            const a = document.createElement('a');
            a.href = `${NM.cityUrl}?city=${c.id}`;
            a.textContent = c.name;
            const val = document.createElement('bdi');
            val.dir = 'ltr';
            val.textContent = `${signed(d[s.key], s.digits)} ${s.unit}`;
            const badge = document.createElement('span');
            badge.className = 'badge';
            badge.dataset.conf = d.confidence;
            badge.textContent = NM.t.badges[d.confidence];
            li.append(a, ' ', val, ' ', badge);
            list.appendChild(li);
        });
        $('rank-title').textContent = metric === 'temperature' ? NM.t.temp : NM.t.rain;
        drawLegend();
    }

    document.querySelectorAll('.tab').forEach((btn) => {
        btn.addEventListener('click', () => {
            metric = btn.dataset.metric;
            document.querySelectorAll('.tab').forEach((b) => {
                const on = b === btn;
                b.classList.toggle('on', on);
                b.setAttribute('aria-selected', on ? 'true' : 'false');
            });
            draw();
        });
    });

    fetch(NM.url, { headers: { Accept: 'application/json' } })
        .then((r) => (r.ok ? r.json() : Promise.reject(new Error(NM.generic))))
        .then((data) => {
            cities = data.cities;
            const withData = cities.filter((c) => c.period);
            if (withData.length) {
                $('map-period').textContent = `${withData[0].period.from}–${withData[0].period.to}`;
                map.fitBounds(L.latLngBounds(cities.map((c) => [c.lat, c.lon])).pad(0.15));
            }
            $('map-status').hidden = true;
            draw();
        })
        .catch((err) => ($('map-status').textContent = err.message || NM.generic));
})();
