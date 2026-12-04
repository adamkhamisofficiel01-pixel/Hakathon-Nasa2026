/*
 * Rotation planner page.
 * Step 1: field (preset city → GET /api/location, or a map pin / "use my location" → POST /api/field).
 * Step 2: soil, pre-filled from SoilGrids and editable (each value shows its source: SoilGrids or "you").
 * Step 3: last crops, rainfed / irrigated, three priority sliders → GET /api/plan → results.
 * The plan inputs live in the URL query string, so a plan can be shared (WhatsApp) and reopened as is.
 * Plain JS + Leaflet (CDN). Colours come from the CSS tokens in app.css.
 */
(() => {
    const $ = (id) => document.getElementById(id);
    const form = $('plan-form');
    const nf = (opts) => new Intl.NumberFormat(NM.locale + '-u-nu-latn', opts);
    const el = (tag, cls, text) => {
        const e = document.createElement(tag);
        if (cls) e.className = cls;
        if (text !== undefined && text !== null) e.textContent = text;
        return e;
    };
    const fill = (tpl, params) => Object.entries(params).reduce((s, [k, v]) => s.split(':' + k).join(v), tpl);

    const state = {
        city: null,        // {id, name, lat, lon, is_preset}
        soil: null,        // SoilGrids profile from the server (or null)
        edited: {},        // soil fields changed by the farmer
        plan: null,
    };

    // ======================= STEPS =======================
    function go(step) {
        document.querySelectorAll('.step').forEach((f) => (f.hidden = f.dataset.step !== String(step)));
        document.querySelectorAll('.stepper li').forEach((li) => li.classList.toggle('on', +li.dataset.step <= step));
        if (step === 1 && picker) picker.invalidate();
        form.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }
    document.querySelectorAll('[data-go]').forEach((b) => b.addEventListener('click', () => go(+b.dataset.go)));

    // ======================= STEP 1: FIELD (shared picker: public/js/field-picker.js) =======================
    async function getJson(url, opts = {}) {
        const res = await fetch(url, { headers: { Accept: 'application/json', ...(opts.headers || {}) }, ...opts });
        let data = {};
        try { data = await res.json(); } catch (e) { /* non-JSON error page */ }
        if (!res.ok) {
            const first = data.errors && Object.values(data.errors)[0];
            throw new Error((first && first[0]) || data.message || NM.t.generic);
        }
        return data;
    }

    let picker = null;
    function setField(data) {
        state.city = data.city;
        state.soil = data.soil;
        state.edited = {};
        $('to-step-2').disabled = false;
        prefillSoil();
    }

    // ======================= STEP 2: SOIL =======================
    const tex = $('texture');
    const ph = $('ph');
    const phOut = $('ph-out');
    const phUnknown = $('ph-unknown');
    const fmtPh = (v) => nf({ minimumFractionDigits: 1, maximumFractionDigits: 1 }).format(v);

    function badge(field) {
        const span = document.querySelector(`.src[data-for="${field}"]`);
        const fromGrid = state.soil && !state.edited[field];
        const hasValue = field === 'texture' ? !!tex.value : field === 'ph' ? !phUnknown.checked : !!form.querySelector('input[name=om]:checked');
        span.textContent = hasValue ? `${NM.t.sourceOf} : ${fromGrid ? NM.t.fromGrid : NM.t.fromYou}` : '';
        span.dataset.src = fromGrid ? 'grid' : 'you';
    }

    function setPh(v, unknown) {
        phUnknown.checked = !!unknown;
        ph.disabled = !!unknown;
        if (!unknown && v !== null && v !== undefined) ph.value = v;
        phOut.textContent = unknown ? '–' : fmtPh(+ph.value);
    }

    function prefillSoil() {
        const s = state.soil;
        $('soil-none').hidden = !!s;
        $('soil-help').hidden = !s;
        $('soil-credit').hidden = !s;
        if (s) {
            tex.value = s.texture || '';
            setPh(s.ph, s.ph === null);
            const om = form.querySelector(`input[name=om][value="${s.organic_matter}"]`);
            if (om) om.checked = true;
            $('soil-sample').textContent = s.sample && s.sample.lat !== null
                ? fill(NM.t.sample, { lat: nf({ maximumFractionDigits: 2 }).format(s.sample.lat), lon: nf({ maximumFractionDigits: 2 }).format(s.sample.lon) })
                : '';
        } else {
            tex.value = '';
            setPh(null, true);
            form.querySelectorAll('input[name=om]').forEach((r) => (r.checked = false));
        }
        ['texture', 'ph', 'om'].forEach(badge);
    }

    const edited = (field) => () => {
        state.edited[field] = true;
        badge(field);
    };
    tex.addEventListener('change', edited('texture'));
    ph.addEventListener('input', () => {
        phOut.textContent = fmtPh(+ph.value);
        edited('ph')();
    });
    phUnknown.addEventListener('change', () => {
        setPh(null, phUnknown.checked);
        edited('ph')();
    });
    form.querySelectorAll('input[name=om]').forEach((r) => r.addEventListener('change', edited('om')));
    $('lab-ph').addEventListener('input', (e) => {
        if (e.target.value === '') return;
        setPh(Math.min(9.5, Math.max(4.5, +e.target.value)), false);
        edited('ph')();
    });

    function soilSource() {
        const any = tex.value || !phUnknown.checked;
        if (!any) return 'none';
        if (!state.soil) return 'farmer';
        return Object.keys(state.edited).length || $('lab-om').value !== '' ? 'mixed' : 'soilgrids';
    }

    // ======================= STEP 3 + PLAN =======================
    function params() {
        const p = new URLSearchParams();
        p.set('city_id', state.city.id);
        if (tex.value) p.set('texture', tex.value);
        const labPh = $('lab-ph').value;
        if (labPh !== '') p.set('ph', labPh);
        else if (!phUnknown.checked) p.set('ph', ph.value);
        const om = form.querySelector('input[name=om]:checked');
        if (om) p.set('om', om.value);
        if ($('lab-om').value !== '') p.set('om_pct', $('lab-om').value);
        p.set('soil_source', soilSource());
        ['last', 'before'].forEach((k) => $(k).value && p.set(k, $(k).value));
        p.set('irrigated', form.querySelector('input[name=irrigated]:checked').value);
        ['w_soil', 'w_water', 'w_stability'].forEach((k) => p.set(k, $(k).value));
        return p;
    }

    const planStatus = $('plan-status');

    async function runPlan(p) {
        planStatus.hidden = false;
        planStatus.textContent = NM.t.planning;
        $('results').hidden = true;
        try {
            const data = await getJson(NM.urls.plan + '?' + p.toString());
            state.plan = data;
            // The URL is the shareable plan: ?city=…&…&plan=1
            const url = new URL(location.href);
            url.search = '';
            p.forEach((v, k) => url.searchParams.set(k === 'city_id' ? 'city' : k, v));
            url.searchParams.set('plan', '1');
            history.replaceState(null, '', url);
            planStatus.hidden = true;
            form.hidden = true;
            render(data);
        } catch (err) {
            planStatus.textContent = err.message;
        }
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        if (!state.city) return go(1);
        runPlan(params());
    });

    // ======================= RESULTS =======================
    const cropName = (k) => (state.plan.crops[k] ? state.plan.crops[k].name : NM.t.unknown);

    // Years and scores stay left-to-right inside Arabic text ("2026–2027", "71/100").
    const ltr = (text) => {
        const b = el('bdi', null, text);
        b.dir = 'ltr';
        return b;
    };

    function chip(key, i, waterText) {
        const c = state.plan.crops[key];
        const li = el('li', 'chip');
        li.style.setProperty('--chip', `var(--${c.color})`);
        const season = el('span', 'chip-season', fill(NM.t.seasonLabel, { season: i + 1 }) + ' · ');
        season.append(ltr(state.plan.seasons[i]));
        li.append(season, el('strong', 'chip-crop', c.name), el('span', 'chip-family', c.family_name));
        if (c.calendar) li.append(el('span', 'chip-meta', c.calendar));
        if (waterText) li.append(el('span', 'chip-meta', waterText));
        return li;
    }

    function bars(criteria) {
        const dl = el('dl', 'bars');
        Object.entries(NM.t.crit).forEach(([k, label]) => {
            const v = criteria[k];
            const row = el('div', 'bar-row');
            const dd = el('dd');
            const bar = el('span', 'bar');
            bar.style.setProperty('--v', v);
            bar.dataset.level = v >= 75 ? 'good' : v >= 50 ? 'mid' : 'low';
            dd.append(bar, el('bdi', 'bar-val', String(v)));
            row.append(el('dt', null, label), dd);
            dl.append(row);
        });
        return dl;
    }

    function card(r) {
        const art = el('article', 'rcard');
        art.id = 'rotation-' + r.rank;

        const head = el('header', 'rcard-head');
        const title = el('div');
        title.append(el('span', 'rank', fill(NM.t.rank, { n: r.rank })), el('h2', null, r.sequence.map(cropName).join(' → ')));
        const score = el('div', 'score');
        const of = el('small', null, '/100');
        of.dir = 'ltr';
        score.append(el('strong', null, String(r.score)), of);
        score.setAttribute('aria-label', `${NM.t.score} ${r.score}/100`);
        head.append(title, score);

        const chips = el('ol', 'chips');
        r.sequence.forEach((k, i) => chips.append(chip(k, i, r.water[i])));

        const grid = el('div', 'rcard-grid');
        const left = el('div');
        left.append(bars(r.criteria));
        const scn = el('div', 'scenarios');
        scn.append(el('span', 'label', NM.t.scnTitle));
        const ul = el('ul');
        Object.entries(NM.t.scn).forEach(([k, label]) => {
            const li = el('li');
            li.dataset.k = k;
            li.append(el('span', null, label), el('bdi', null, String(r.scenarios[k])));
            ul.append(li);
        });
        scn.append(ul, el('p', 'meta', NM.t.scnHelp));
        left.append(scn);

        const right = el('div');
        const expl = el('ul', 'explain');
        r.explanation.forEach((t) => expl.append(el('li', null, t)));
        right.append(expl);
        if (r.carryover.length) {
            const p = el('p', 'carry');
            p.append(el('strong', null, NM.t.carryover + ' : '), r.carryover.join(' '));
            right.append(p);
        }
        const conf = el('p', 'conf');
        const b = el('span', 'badge-conf', `${NM.t.confidence} : ${r.confidence.label}`);
        b.dataset.level = r.confidence.level;
        conf.append(b, ' ', el('span', 'meta', r.confidence.text));
        right.append(conf);

        // "Why not X?" links to the explanation of crops that are not in this rotation.
        const others = Object.keys(state.plan.why_not).filter((k) => !r.sequence.includes(k));
        if (others.length) {
            const why = el('p', 'why-links no-print');
            why.append(el('span', null, NM.t.whyNot + ' '));
            others.forEach((k, i) => {
                const a = el('a', null, state.plan.why_not[k].name);
                a.href = '#why-' + k;
                why.append(a, i < others.length - 1 ? ' · ' : '');
            });
            right.append(why);
        }

        grid.append(left, right);
        art.append(head, chips, grid);
        return art;
    }

    function shiftCards(climate) {
        const wrap = $('shift-cards');
        wrap.innerHTML = '';
        Object.entries(climate).forEach(([k, c]) => {
            const art = el('article', 'tcard tcard-farm');
            art.dataset.conf = c.confidence;
            const val = el('p', 'tvalue');
            const bdi = el('bdi', null, c.trend);
            bdi.dir = 'auto';
            val.append(bdi);
            const badgeEl = el('span', 'badge', c.confidence_label);
            badgeEl.dataset.conf = c.confidence;
            art.append(el('h3', null, c.title), val, badgeEl, el('p', 'meta', c.recent), el('p', 'meta', c.baseline || ''));
            wrap.append(art);
        });
    }

    function whyList(why) {
        const dl = $('why-list');
        dl.innerHTML = '';
        Object.entries(why).forEach(([k, w]) => {
            const dt = el('dt', null, w.name);
            dt.id = 'why-' + k;
            dl.append(dt, el('dd', null, w.text));
        });
    }

    // Rejected sequences: compact list, filterable by crop, shown 40 at a time.
    let rejShown = 40;
    function rejected() {
        const rej = state.plan.rejected;
        const filter = $('rejected-filter').value;
        const items = rej.items.filter((it) => !filter || it.s.includes(filter));
        const list = $('rejected-list');
        list.innerHTML = '';
        items.slice(0, rejShown).forEach((it) => {
            const li = el('li');
            li.append(el('strong', null, it.s.map(cropName).join(' → ')), el('span', null, it.r.map((i) => rej.reasons[i]).join(' ')));
            list.append(li);
        });
        $('rejected-more').hidden = items.length <= rejShown;
    }
    $('rejected-filter').addEventListener('change', () => { rejShown = 40; rejected(); });
    $('rejected-more').addEventListener('click', () => { rejShown += 40; rejected(); });

    function render(data) {
        const inp = data.inputs;
        $('results-for').textContent = fill(NM.t.resultsFor, {
            name: data.city.name,
            mode: inp.irrigated ? NM.t.irrigated : NM.t.rainfed,
            last: inp.history[0] ? cropName(inp.history[0]) : NM.t.unknown,
        });
        const rot = $('rotations');
        rot.innerHTML = '';
        data.rotations.forEach((r) => rot.append(card(r)));
        shiftCards(data.climate);
        whyList(data.why_not);

        $('rejected-title').textContent = fill(NM.t.rejectedTitle, { count: data.rejected.count });
        const sel = $('rejected-filter');
        sel.length = 1;
        Object.entries(data.crops).forEach(([k, c]) => {
            const o = el('option', null, c.name);
            o.value = k;
            sel.append(o);
        });
        rejShown = 40;
        rejected();

        $('climate-link').href = NM.urls.climate + '?city=' + data.city.id;
        $('whatsapp').href = 'https://wa.me/?text=' + encodeURIComponent(NM.t.shareText + ' — ' + location.href);
        $('results').hidden = false;
        $('results').scrollIntoView({ block: 'start' });
    }

    // ======================= SHARE / PRINT / EDIT =======================
    $('print').addEventListener('click', () => window.print());
    $('share').addEventListener('click', async () => {
        const url = location.href;
        try {
            if (navigator.share) {
                await navigator.share({ title: NM.t.shareText, url });
                return;
            }
            await navigator.clipboard.writeText(url);
            $('share-status').textContent = NM.t.copied;
        } catch (e) {
            $('share-status').textContent = url;
        }
    });
    $('edit').addEventListener('click', () => {
        $('results').hidden = true;
        form.hidden = false;
        go(3);
    });

    // ======================= START (incl. a shared plan URL) =======================
    async function start() {
        picker = FieldPicker({ onBusy: () => ($('to-step-2').disabled = true), onField: setField });
        const q = new URLSearchParams(location.search);
        if (!picker.hasCity()) return;
        await picker.pickCity();
        if (!state.city) return;
        if (q.get('plan') !== '1') return;

        // Restore a shared plan exactly as it was sent, then run it.
        if (q.has('texture')) tex.value = q.get('texture');
        if (q.has('ph')) setPh(q.get('ph'), false);
        else if (q.get('soil_source')) setPh(null, true);
        if (q.has('om')) {
            const r = form.querySelector(`input[name=om][value="${q.get('om')}"]`);
            if (r) r.checked = true;
        }
        if (q.has('om_pct')) $('lab-om').value = q.get('om_pct');
        ['last', 'before'].forEach((k) => ($(k).value = q.get(k) || ''));
        const irr = form.querySelector(`input[name=irrigated][value="${q.get('irrigated') === '1' ? 1 : 0}"]`);
        if (irr) irr.checked = true;
        ['w_soil', 'w_water', 'w_stability'].forEach((k) => q.has(k) && ($(k).value = q.get(k)));

        const p = new URLSearchParams(q);
        p.delete('plan');
        p.delete('city');
        p.set('city_id', state.city.id);
        runPlan(p);
    }

    start();
})();
