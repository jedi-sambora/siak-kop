function renderTrialBalance(view) {
    view.innerHTML = `
        <section class="module-panel" data-trial-balance>
            <form class="coa-form journal-filters">
                ${kendoDateField('tb', 'date_from', 'Dari tanggal')}
                ${kendoDateField('tb', 'date_to', 'Sampai tanggal')}
                <label>Unit usaha<select name="unit"><option value="">Semua unit</option></select></label>
                <div class="coa-actions"><button class="secondary" type="submit" disabled>Tampilkan</button></div>
            </form>
            <div class="coa-toolbar">
                <p class="book-year" data-balance hidden></p>
                <a class="secondary coa-download" data-export download hidden>Simpan ke Excel</a>
            </div>
            <p class="muted" data-unit-note hidden>Saldo awal COA mengikuti unit default akun.</p>
            <p class="coa-feedback" role="status" data-status></p>
            <button class="secondary" type="button" data-retry hidden>Coba lagi</button>
            <div class="coa-scroll trial-balance-grid" tabindex="0" role="region" aria-label="Neraca Saldo enam kolom" hidden>
                <table class="coa-table">
                    <colgroup span="3"></colgroup><colgroup span="2"></colgroup><colgroup span="2"></colgroup><colgroup span="2"></colgroup>
                    <thead>
                        <tr>
                            <th scope="col" rowspan="2">Kode COA</th>
                            <th scope="col" rowspan="2">Nama Akun</th>
                            <th scope="col" rowspan="2">Unit Default</th>
                            <th scope="colgroup" colspan="2">Saldo Awal</th>
                            <th scope="colgroup" colspan="2">Mutasi</th>
                            <th scope="colgroup" colspan="2">Saldo Akhir</th>
                        </tr>
                        <tr>${'<th scope="col">Debit (Rp)</th><th scope="col">Kredit (Rp)</th>'.repeat(3)}</tr>
                    </thead>
                    <tbody></tbody>
                    <tfoot></tfoot>
                </table>
            </div>
        </section>`;
    const root = view.querySelector('[data-trial-balance]');
    const form = root.querySelector('form');
    bindKendoDateFields(form);
    const submit = form.querySelector('button[type="submit"]');
    const grid = root.querySelector('[role=region]');
    const rows = grid.querySelector('tbody');
    const foot = grid.querySelector('tfoot');
    const badge = root.querySelector('[data-balance]');
    const status = root.querySelector('[data-status]');
    const unitNote = root.querySelector('[data-unit-note]');
    const download = root.querySelector('[data-export]');
    const retry = root.querySelector('[data-retry]');
    const amountFields = ['opening_debit', 'opening_credit', 'movement_debit', 'movement_credit', 'closing_debit', 'closing_credit'];
    const formatter = new Intl.NumberFormat('id-ID');
    let request = 0;
    let ready = false;
    let filters = {};

    function rupiah(value) {
        const [whole, fraction = ''] = value.replace(/^-/, '').split('.');
        const sign = value.startsWith('-') ? '−' : '';
        return sign + formatter.format(BigInt(whole)) + (Number(fraction) ? ',' + fraction : '');
    }

    function label(row, text, span) {
        const cell = document.createElement('th');
        cell.scope = 'row';
        cell.colSpan = span;
        cell.textContent = text;
        row.append(cell);
    }

    function amount(row, value, span = 1) {
        const cell = row.insertCell();
        cell.className = 'coa-number';
        cell.colSpan = span;
        cell.textContent = rupiah(value);
    }

    function paint(report) {
        rows.replaceChildren();
        foot.replaceChildren();
        for (const account of report.rows) {
            const row = rows.insertRow();
            [account.code, account.name, account.default_unit].forEach(value => { row.insertCell().textContent = value; });
            amountFields.forEach(field => amount(row, account[field]));
        }
        if (!report.rows.length) {
            const message = rows.insertRow().insertCell();
            message.colSpan = 9;
            message.textContent = 'Belum ada akun di Master COA.';
        }
        const totals = foot.insertRow();
        label(totals, 'Total', 3);
        amountFields.forEach(field => amount(totals, report.totals[field]));
        const differences = foot.insertRow();
        label(differences, 'Selisih (D − K)', 3);
        ['opening', 'movement', 'closing'].forEach(field => amount(differences, report.differences[field], 2));
        badge.textContent = report.rows.length ? (report.balanced ? 'BALANCED' : 'Tidak seimbang') : 'Belum ada akun COA';
        badge.classList.toggle('trial-balance-warning', !report.balanced);
        badge.hidden = false;
        unitNote.hidden = !report.filters.unit;
        grid.hidden = false;
        download.href = 'trial-balance.php?' + new URLSearchParams({...report.filters, export: 'xlsx'});
        download.hidden = false;
        status.textContent = report.rows.length + ' akun COA';
    }

    async function load() {
        const token = ++request;
        retry.hidden = badge.hidden = download.hidden = grid.hidden = unitNote.hidden = true;
        status.textContent = 'Memuat Neraca Saldo…';
        try {
            const response = await fetch('trial-balance.php?' + new URLSearchParams(filters), {cache: 'no-store'});
            if (token !== request || !root.isConnected) return;
            if (response.status === 401) {
                location.replace('login.php');
                return;
            }
            const report = await response.json();
            if (token !== request || !root.isConnected) return;
            if (!response.ok) throw Error(report.error);
            if (!ready) {
                report.units.forEach(unit => form.elements.unit.add(new Option(unit.name, unit.code)));
                Object.entries(report.filters).forEach(([key, value]) => { form.elements[key].value = value; });
                ready = true;
                submit.disabled = false;
            }
            paint(report);
        } catch (error) {
            if (token !== request || !root.isConnected) return;
            status.textContent = error.message;
            retry.hidden = false;
        }
    }

    form.addEventListener('submit', event => {
        event.preventDefault();
        filters = Object.fromEntries(new FormData(form));
        load();
    });
    retry.addEventListener('click', load);
    load();
}
