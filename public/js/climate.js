/*
 * "My zone's climate" page (/climate-detective): the evidence the rotation planner uses.
 * Trend view: GET /api/trend → headline cards, farmer cards, anomaly stripes, annual series + Sen's slope line.
 * Plain JS + Chart.js (CDN). RTL: x axis reversed and y axis on the right for ar / ary.
 */
(() => {
    const $ = (id) => document.getElementById(id);
    const citySel = $('city');
    const nf = (opts) => new Intl.NumberFormat(NM.locale + '-u-nu-latn', opts);

    // ---------- Colours: read from the CSS tokens in app.css (no hex values here) ----------
    const css = getComputedStyle(document.documentElement);
    const token = (name) => css.getPropertyValue('--' + name).trim();
    const C = {
        ink: token('ink'), muted: token('muted'), line: token('line'),
        majorelle: token('majorelle'), terracotta: token('terracotta'), oasis: token('oasis'),
    };
    Chart.defaults.color = C.muted;       // axis ticks and legend text
    Chart.defaults.borderColor = C.line;  // grid lines

    // Data scales (diverging, centred on 0): reserved for climate data.
    const WARM = Array.from({ length: 10 }, (_, i) => token('div-' + (i + 1))); // blue → red
    const WET = Array.from({ length: 5 }, (_, i) => token('wet-' + (i + 1)));   // brown (dry) → green (wet)
    const DRY = [...WET].reverse();                                              // more dry days = brown

    // One entry per metric shown in the charts (keys match the API).
    const METRICS = {
        temperature: { scale: WARM, unit: '°C', digits: 2, title: NM.t.unitTemp, note: NM.t.noteTemp, color: C.majorelle },
        precipitation: { scale: WET, unit: 'mm', digits: 0, title: NM.t.unitRain, note: NM.t.noteRain, color: C.oasis },
        hot_days: { scale: WARM, unit: NM.t.days, digits: 0, title: NM.t.unitHot, note: NM.t.noteHot, color: C.terracotta },
        dry_days: { scale: DRY, unit: NM.t.days, digits: 0, title: NM.t.unitDry, note: NM.t.noteDry, color: WET[0] },
        max_dry_spell: { scale: DRY, unit: NM.t.days, digits: 0, title: NM.t.unitSpell, note: NM.t.noteSpell, color: WET[0] },
    };

    // Colour of a value on a multi-stop diverging scale: −maxAbs → first stop, 0 → middle, +maxAbs → last stop.
    const rgb = (h) => [1, 3, 5].map((i) => parseInt(h.slice(i, i + 2), 16));
    function diverging(value, maxAbs, stops) {
        const t = maxAbs ? Math.max(-1, Math.min(1, value / maxAbs)) : 0;
        const pos = ((t + 1) / 2) * (stops.length - 1);
        const i = Math.min(Math.floor(pos), stops.length - 2);
        const a = rgb(stops[i]);
        const b = rgb(stops[i + 1]);
        return 'rgb(' + a.map((v, k) => Math.round(v + (b[k] - v) * (pos - i))).join(',') + ')';
    }

    // ---------- Shared Chart.js options (RTL aware) ----------
    const baseOptions = (yTitle) => ({
        responsive: true,
        maintainAspectRatio: false,
        animation: { duration: 300 },
        plugins: { legend: { rtl: NM.rtl, labels: { font: { family: 'Cairo' } } } },
        scales: {
            x: { reverse: NM.rtl, ticks: { maxRotation: 0, autoSkipPadding: 12 } },
            y: { position: NM.rtl ? 'right' : 'left', title: { display: !!yTitle, text: yTitle } },
        },
    });

    // ======================= TREND VIEW =======================
    let trend = null;
    let metric = 'temperature';
    let anomChart, seriesChart;
    const tStatus = $('trend-status');
    const metricData = (m) => trend[m] || (trend.indicators && trend.indicators[m]) || null;

    async function loadTrend() {
        $('trend').hidden = true;
        tStatus.hidden = false;
        tStatus.textContent = NM.loading;
        try {
            const res = await fetch(NM.trendUrl + '?city_id=' + encodeURIComponent(citySel.value), {
                headers: { Accept: 'application/json' },
            });
            const data = await res.json();
            if (!res.ok) throw new Error(data.message || NM.generic);
            trend = data;
            tStatus.hidden = true;
            $('trend').hidden = false; // visible before drawing so Chart.js can size the canvases
            renderCards();
            updateTabs();
            renderCharts();
            $('period-range').textContent = `${data.period.from}–${data.period.to}`;
            $('period').hidden = false;
            $('upd').textContent = data.updated || '–';
            $('src').textContent = data.source;
        } catch (err) {
            tStatus.textContent = err.message || NM.generic;
        }
    }

    const signed = (v, digits) => (v === null || v === undefined)
        ? '–'
        : nf({ signDisplay: 'exceptZero', maximumFractionDigits: digits, minimumFractionDigits: digits }).format(v);

    function fillCard(card, d, value, digits) {
        card.querySelector('.num').textContent = signed(value, digits);
        const badge = card.querySelector('.badge');
        badge.textContent = d.confidence_label;
        badge.dataset.conf = d.confidence;
        card.dataset.conf = d.confidence;
        card.querySelector('.sentence').textContent = d.sentence;
        card.querySelector('.pval').textContent = d.p_value === null ? '' : `${NM.t.pLabel} = ${nf({ maximumSignificantDigits: 2 }).format(d.p_value)}`;
    }

    function renderCards() {
        fillCard($('card-temp'), trend.temperature, trend.temperature.slope_per_decade, 2);
        fillCard($('card-rain'), trend.precipitation, trend.precipitation.pct_per_decade, 1);

        const ind = trend.indicators || {};
        let any = false;
        ['hot_days', 'dry_days', 'max_dry_spell'].forEach((name) => {
            const card = $('card-' + name);
            const d = ind[name];
            card.hidden = !d;
            if (!d) return;
            any = true;
            fillCard(card, d, d.slope_per_decade, Math.abs(d.slope_per_decade) < 10 ? 1 : 0);
            card.querySelector('.recent').textContent = NM.t.recentMean
                .replace(':from', d.recent_from).replace(':to', d.recent_to).replace(':value', nf({ maximumFractionDigits: 0 }).format(d.recent_mean));
        });
        $('farm').hidden = !any;
        $('caveat').textContent = trend.caveat;
    }

    function updateTabs() {
        document.querySelectorAll('.tab').forEach((b) => (b.hidden = !metricData(b.dataset.metric)));
        if (!metricData(metric)) selectMetric('temperature');
    }

    function selectMetric(m) {
        metric = m;
        document.querySelectorAll('.tab').forEach((b) => {
            const on = b.dataset.metric === m;
            b.classList.toggle('on', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
    }

    function renderCharts() {
        const d = metricData(metric);
        const cfg = METRICS[metric];
        const years = d.series.map((p) => p.year);

        // Anomaly stripes: one bar per year, colour by anomaly on a diverging scale centred on 0.
        const anomalies = d.anomalies.map((p) => p.value);
        const maxAbs = Math.max(...anomalies.map(Math.abs));
        const colours = anomalies.map((v) => diverging(v, maxAbs, cfg.scale));
        if (anomChart) anomChart.destroy();
        const anomOpts = baseOptions(cfg.unit);
        anomOpts.plugins.legend.display = false;
        anomOpts.plugins.tooltip = { callbacks: { label: (c) => `${signed(c.raw, cfg.digits)} ${cfg.unit}` } };
        anomChart = new Chart($('chart-anom'), {
            type: 'bar',
            data: {
                labels: d.anomalies.map((p) => p.year),
                datasets: [{ data: anomalies, backgroundColor: colours, borderColor: colours, barPercentage: 1, categoryPercentage: 1 }],
            },
            options: anomOpts,
        });
        $('anom-note').textContent = cfg.note;

        // Annual series with the Sen's slope line (y = intercept + slope·year) and the 1991–2020 normal.
        const trendLine = years.map((y) => d.intercept + d.slope_per_year * y);
        if (seriesChart) seriesChart.destroy();
        seriesChart = new Chart($('chart-series'), {
            type: 'line',
            data: {
                labels: years,
                datasets: [
                    { label: NM.t.annual, data: d.series.map((p) => p.value), borderColor: cfg.color, backgroundColor: cfg.color, pointRadius: 2.5, borderWidth: 1.5, tension: 0.2 },
                    { label: NM.t.trend, data: trendLine, borderColor: C.ink, borderWidth: 3, pointRadius: 0 },
                    { label: NM.t.baseline, data: years.map(() => d.baseline_mean), borderColor: C.muted, borderDash: [6, 5], borderWidth: 1.5, pointRadius: 0 },
                ],
            },
            options: baseOptions(cfg.title),
        });
        $('series-unit').textContent = cfg.title;
    }

    document.querySelectorAll('.tab').forEach((btn) => {
        btn.addEventListener('click', () => {
            selectMetric(btn.dataset.metric);
            if (trend) renderCharts();
        });
    });

    // ======================= CITY CHANGE =======================
    async function loadCity() {
        const url = new URL(location.href);
        url.searchParams.set('city', citySel.value);
        history.replaceState(null, '', url);
        // Keep the "plan a rotation" link on the selected city.
        const plan = $('to-planner');
        if (plan) {
            const p = new URL(plan.href);
            p.searchParams.set('city', citySel.value);
            plan.href = p;
        }
        await loadTrend();
    }

    citySel.addEventListener('change', loadCity);
    loadCity();
})();
