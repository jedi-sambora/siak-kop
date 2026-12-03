function renderAging(view) {
    view.innerHTML = `
        <section class="module-panel" data-aging>
            <form class="coa-form journal-filters aging-filters">
                ${kendoDateField('aging', 'cutoff', 'Tanggal cut-off')}
                <div class="coa-actions"><button class="secondary" type="submit" disabled>Tampilkan</button></div>
            </form>
            <p class="coa-feedback" role="status" data-status></p>
            <button class="secondary" type="button" data-retry hidden>Coba lagi</button>
            <div data-report hidden>
                <div class="coa-toolbar aging-summary-heading">
                    <h2>Ringkasan Saldo Terbuka</h2>
                    <a class="secondary coa-download" data-export download>Simpan semua ke Excel</a>
                </div>
                <div class="coa-scroll aging-grid" tabindex="0" role="region" aria-label="Ringkasan umur piutang dan utang">
                    <table class="coa-table" data-summary>
                        <thead><tr></tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <p class="muted aging-note">Selisih dihitung dari saldo Buku Besar dikurangi total rincian terbuka. Sisa pokok USP per anggota masuk ke kolom Tanpa Jatuh Tempo.</p>
                <h2>Rincian Saldo Terbuka</h2>
                <div class="coa-form journal-filters aging-filters">
                    <label>Jenis<select data-kind><option value="">Semua jenis</option></select></label>
                    <label>Kelompok umur<select data-bucket><option value="">Semua kelompok</option></select></label>
                </div>
                <div class="coa-scroll aging-grid" tabindex="0" role="region" aria-label="Rincian umur piutang dan utang">
                    <table class="coa-table" data-detail>
                        <thead><tr>
                            <th scope="col">Jenis</th><th scope="col">Dokumen / Ref.</th><th scope="col">Debitur / Kreditur</th>
                            <th scope="col">Tanggal Dokumen</th><th scope="col">Jatuh Tempo</th><th scope="col">Selisih Hari</th>
                            <th scope="col">Kelompok Umur</th><th scope="col">Saldo Terbuka (Rp)</th>
                        </tr></thead>
                        <tbody></tbody>
                    </table>
                </div>
                <p class="muted aging-note" role="status" data-count></p>
            </div>
        </section>`;

    const root = view.querySelector('[data-aging]');
    const form = root.querySelector('form');
    const submit = form.querySelector('[type="submit"]');
    const status = root.querySelector('[data-status]');
    const retry = root.querySelector('[data-retry]');
    const reportPanel = root.querySelector('[data-report]');
    const download = root.querySelector('[data-export]');
    const summary = root.querySelector('[data-summary]');
    const detail = root.querySelector('[data-detail]');
    const kind = root.querySelector('[data-kind]');
    const bucket = root.querySelector('[data-bucket]');
    const count = root.querySelector('[data-count]');
    const formatter = new Intl.NumberFormat('id-ID');
    let cutoff = '';
    let report;
    let request = 0;

    bindKendoDateFields(form);

    function money(value) {
        const [whole, fraction] = value.replace(/^-/, '').split('.');
        return (value.startsWith('-') ? '−' : '') + formatter.format(BigInt(whole))
            + (Number(fraction) ? ',' + fraction : '');
    }

    function paintSummary() {
        const columns = {...report.columns, book_amount: 'Buku Besar', difference: 'Selisih'};
        const headings = summary.tHead.rows[0];
        const body = summary.tBodies[0];
        headings.replaceChildren();
        body.replaceChildren();
        for (const title of ['Jenis (Rp)', ...Object.values(columns)]) {
            const heading = document.createElement('th');
            heading.scope = 'col';
            heading.textContent = title;
            headings.append(heading);
        }
        for (const item of report.summary) {
            const row = body.insertRow();
            row.classList.toggle('aging-total', item.kind === 'ar' || item.kind === 'ap');
            const heading = document.createElement('th');
            heading.scope = 'row';
            heading.textContent = item.label;
            row.append(heading);
            for (const key of Object.keys(columns)) {
                const cell = row.insertCell();
                cell.className = 'coa-number';
                cell.textContent = money(item[key]);
                if (key === 'difference' && item[key] !== '0.00') cell.classList.add('aging-difference');
            }
        }
    }

    function paintDetail() {
        if (!report) return;
        const body = detail.tBodies[0];
        body.replaceChildren();
        const items = report.items.filter(item => (!kind.value || item.kind === kind.value)
            && (!bucket.value || item.bucket === bucket.value));
        for (const item of items) {
            const row = body.insertRow();
            const values = [item.label, item.reference, item.entity_name, item.document_date,
                item.due_date, item.overdue_days, report.columns[item.bucket]];
            for (const value of values) row.insertCell().textContent = value ?? '—';
            const amount = row.insertCell();
            amount.textContent = money(item.item_amount);
            amount.className = 'coa-number';
        }
        count.textContent = items.length ? items.length + ' rincian per ' + report.cutoff
            : 'Tidak ada saldo terbuka yang cocok dengan pilihan ini.';
    }

    async function load() {
        const token = ++request;
        report = null;
        reportPanel.hidden = retry.hidden = true;
        status.textContent = 'Memuat Aging AR & AP…';
        try {
            const params = new URLSearchParams(cutoff ? {cutoff} : {});
            const response = await fetch('aging.php?' + params, {cache: 'no-store'});
            if (token !== request || !root.isConnected) return;
            if (response.status === 401) {
                location.replace('login.php');
                return;
            }
            const data = await response.json();
            if (token !== request || !root.isConnected) return;
            if (!response.ok) throw new Error(data.error);
            report = data;
            if (submit.disabled) {
                form.elements.cutoff.value = report.cutoff;
                for (const item of report.summary) {
                    if (item.kind !== 'ar') kind.add(new Option(item.label, item.kind));
                }
                for (const [key, title] of Object.entries(report.columns)) {
                    if (key !== 'open_amount') bucket.add(new Option(title, key));
                }
                submit.disabled = false;
            }
            paintSummary();
            paintDetail();
            download.href = 'aging.php?' + new URLSearchParams({cutoff: report.cutoff, export: 'xlsx'});
            reportPanel.hidden = false;
            status.textContent = '';
        } catch (error) {
            if (token !== request || !root.isConnected) return;
            status.textContent = error instanceof SyntaxError || error instanceof TypeError
                ? 'Laporan gagal dimuat. Coba lagi.' : error.message;
            retry.hidden = false;
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        cutoff = form.elements.cutoff.value;
        load();
    });
    kind.addEventListener('change', paintDetail);
    bucket.addEventListener('change', paintDetail);
    retry.addEventListener('click', load);
    load();
}
