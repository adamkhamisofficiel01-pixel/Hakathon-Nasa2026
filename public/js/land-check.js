/*
 * Land check page. Step 1 uses the shared field picker (public/js/field-picker.js); the form is a plain GET to
 * /land-check, so the report URL is also the shareable URL. On the report: share (copy link) and print.
 */
(() => {
    const $ = (id) => document.getElementById(id);
    const form = $('lc-form');
    const btn = $('lc-btn');

    if (form && !form.hidden) {
        const picker = FieldPicker({
            onBusy: () => (btn.disabled = true),
            onField: () => (btn.disabled = false),
        });
        if (picker.hasCity()) picker.pickCity();

        form.addEventListener('submit', () => {
            const s = $('lc-status');
            s.hidden = false;
            s.textContent = LC.t.preparing;
            s.classList.add('busy');
            btn.disabled = true;
        });
    }

    const share = $('lc-share');
    if (share) {
        share.addEventListener('click', async () => {
            const url = share.dataset.url;
            try {
                if (navigator.share) await navigator.share({ title: document.title, url });
                else {
                    await navigator.clipboard.writeText(url);
                    $('lc-share-status').textContent = LC.t.copied;
                }
            } catch (e) {
                $('lc-share-status').textContent = url;
            }
        });
        $('lc-print').addEventListener('click', () => window.print());
    }
})();
