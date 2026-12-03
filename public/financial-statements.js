function renderFinancialStatements(view) {
    view.innerHTML = `
        <section class="module-panel" data-financial-statements>
            <form class="coa-form journal-filters">
                ${kendoDateField('statements', 'date_from', 'Awal periode SHU')}
                ${kendoDateField('statements', 'date_to', 'Akhir periode / tanggal Neraca')}
                <div class="coa-actions"><button class="secondary" type="submit" disabled>Tampilkan</button></div>
            </form>
            <div class="coa-toolbar">
                <div class="statement-switch" role="group" aria-label="Pilih laporan">
                    <button class="secondary" type="button" data-statement="shu" aria-pressed="true">Perhitungan SHU</button>
                    <button class="secondary" type="button" data-statement="neraca" aria-pressed="false">Neraca Konsolidasi</button>
                </div>
                <a class="secondary coa-download" data-export download hidden>Simpan ke Excel</a>
            </div>
            <p class="coa-feedback" role="status" data-status></p>
            <button class="secondary" type="button" data-retry hidden>Coba lagi</button>
            <div data-report hidden>
                <div class="coa-toolbar">
                    <p class="muted" data-period></p>
                    <p class="book-year" data-balance hidden></p>
                </div>
                <div class="coa-scroll statement-grid" tabindex="0" role="region" aria-label="Rincian laporan">
                    <table class="coa-table">
                        <thead><tr><th scope="col">Kode COA</th><th scope="col">Pos Laporan</th><th scope="col">Jumlah (Rp)</th></tr></thead>
                    </table>
                </div>
            </div>
        </section>`;

    const root = view.querySelector('[data-financial-statements]');
    const form = root.querySelector('form');
    const submit = form.querySelector('[type="submit"]');
    const switches = root.querySelectorAll('[data-statement]');
    const table = root.querySelector('table');
    const grid = table.parentElement;
    const reportPanel = root.querySelector('[data-report]');
    const status = root.querySelector('[data-status]');
    const period = root.querySelector('[data-period]');
    const badge = root.querySelector('[data-balance]');
    const download = root.querySelector('[data-export]');
    const retry = root.querySelector('[data-retry]');
    const formatter = new Intl.NumberFormat('id-ID');
    let selected = 'shu';
    let report;
    let filters = {};
    let request = 0;

    bindKendoDateFields(form);

    function addRow(group, label, amount, code = '', style = '') {
        const row = group.insertRow();
        if (style) row.className = style;
        if (code) row.insertCell().textContent = code;
        const heading = document.createElement('th');
        heading.scope = amount === undefined ? 'rowgroup' : 'row';
        heading.colSpan = code ? 1 : amount === undefined ? 3 : 2;
        heading.textContent = label;
        row.append(heading);
        if (amount === undefined) return;
        const cell = row.insertCell();
        const [whole, fraction] = amount.replace(/^-/, '').split('.');
        cell.className = 'coa-number';
        cell.textContent = (amount.startsWith('-') ? '−' : '') + formatter.format(BigInt(whole))
            + (Number(fraction) ? ',' + fraction : '');
    }

    function paint() {
        if (!report) return;
        Array.from(table.tBodies).forEach(group => group.remove());
        for (const line of report[selected]) {
            const group = table.createTBody();
            if (line.accounts) {
                addRow(group, line.label, undefined, '', 'statement-section');
                for (const account of line.accounts) addRow(group, account.label, account.amount, account.code);
                addRow(group, 'Total ' + line.label, line.total, '', 'statement-subtotal');
            } else {
                addRow(group, line.label, line.amount, '', 'statement-total');
            }
        }
        const {date_from: start, date_to: end} = report.filters;
        period.textContent = selected === 'shu' ? 'Periode ' + start + ' s.d. ' + end : 'Posisi per ' + end;
        badge.textContent = !report.has_accounts ? 'Belum ada akun COA' : report.balanced ? 'Seimbang' : 'Tidak seimbang';
        badge.classList.toggle('trial-balance-warning', !report.balanced);
        badge.hidden = selected !== 'neraca';
        download.href = 'financial-statements.php?' + new URLSearchParams({...report.filters, export: selected});
        download.hidden = false;
        reportPanel.hidden = false;
        grid.scrollTop = 0;
    }

    async function load() {
        const token = ++request;
        report = null;
        reportPanel.hidden = download.hidden = retry.hidden = true;
        status.textContent = 'Memuat SHU & Neraca…';
        try {
            const response = await fetch('financial-statements.php?' + new URLSearchParams(filters), {cache: 'no-store'});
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
                for (const [key, value] of Object.entries(report.filters)) form.elements[key].value = value;
                submit.disabled = false;
            }
            paint();
            status.textContent = report.has_accounts ? '' : 'Belum ada akun di Master COA.';
        } catch (error) {
            if (token !== request || !root.isConnected) return;
            status.textContent = error instanceof SyntaxError || error instanceof TypeError
                ? 'Laporan gagal dimuat. Coba lagi.' : error.message;
            retry.hidden = false;
        }
    }

    switches.forEach(button => button.addEventListener('click', () => {
        selected = button.dataset.statement;
        switches.forEach(option => option.setAttribute('aria-pressed', String(option === button)));
        paint();
    }));
    form.addEventListener('submit', event => {
        event.preventDefault();
        filters = Object.fromEntries(new FormData(form));
        load();
    });
    retry.addEventListener('click', load);
    load();
}
