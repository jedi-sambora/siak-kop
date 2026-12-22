const journalNumberFormat = new Intl.NumberFormat('id-ID');

function journalCents(decimal) {
    const text = String(decimal);
    const [whole, fraction = ''] = text.replace(/^-/, '').split('.');
    const value = BigInt(whole + fraction.padEnd(2, '0'));
    return text.startsWith('-') ? -value : value;
}

function journalRupiah(value) {
    const absolute = value < 0n ? -value : value;
    const fraction = absolute % 100n;
    return journalNumberFormat.format(absolute / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
}

function journalDetailSection(lines, showDocument) {
    const section = document.createElement('section');
    section.innerHTML = `
        <h3${showDocument ? '' : ' hidden'}></h3><p data-description></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian jurnal">
            <table class="coa-table journal-detail-table">
                <thead><tr><th scope="col">Unit</th><th scope="col">Akun</th>
                    <th scope="col" class="coa-number">Debit (Rp)</th><th scope="col" class="coa-number">Kredit (Rp)</th></tr></thead>
                <tbody></tbody>
                <tfoot><tr><th scope="row" colspan="2">Jumlah</th>
                    <td class="coa-number" data-total-debit></td><td class="coa-number" data-total-credit></td></tr></tfoot>
            </table>
        </div>`;
    const journal = lines[0];
    section.querySelector('h3').textContent = journal.source_number;
    section.querySelector('[data-description]').textContent = journal.journal_date + ' · ' + journal.description;
    const body = section.querySelector('tbody');
    let debit = 0n;
    let credit = 0n;
    for (const line of lines) {
        const row = body.insertRow();
        const lineDebit = journalCents(line.debit);
        const lineCredit = journalCents(line.credit);
        row.insertCell().textContent = line.unit_code || 'Belum ditentukan';
        row.insertCell().textContent = line.account_code + ' · ' + line.account_name;
        for (const amount of [lineDebit, lineCredit]) {
            const cell = row.insertCell();
            cell.className = 'coa-number';
            cell.textContent = journalRupiah(amount);
        }
        debit += lineDebit;
        credit += lineCredit;
    }
    section.querySelector('[data-total-debit]').textContent = journalRupiah(debit);
    section.querySelector('[data-total-credit]').textContent = journalRupiah(credit);
    return section;
}

function journalPreviewButton(module, documentNumber, selection) {
    const parameters = Array.isArray(selection)
        ? {ids: selection.filter(Boolean).join(',')}
        : selection;
    const button = document.createElement('button');
    button.type = 'button';
    button.className = 'secondary journal-preview-button';
    button.textContent = 'Preview Jurnal';
    button.setAttribute('aria-label', 'Preview Jurnal ' + documentNumber);
    button.setAttribute('aria-haspopup', 'dialog');
    button.setAttribute('aria-controls', 'journal-preview');
    button.disabled = !parameters.ids && !parameters.order_id;
    if (button.disabled) button.title = 'Jurnal belum dibukukan';
    button.addEventListener('click', async () => {
        const dialog = document.querySelector('#journal-preview');
        const content = dialog.querySelector('#journal-preview-content');
        const status = dialog.querySelector('[data-preview-status]');
        const exportLink = dialog.querySelector('[data-preview-export]');
        const query = new URLSearchParams({module, ...parameters});
        const result = document.createElement('div');
        content.replaceChildren(result);
        dialog.querySelector('h2').textContent = 'Preview Jurnal · ' + documentNumber;
        status.textContent = 'Memuat jurnal…';
        exportLink.hidden = true;
        dialog.showModal();
        try {
            const response = await fetch('journal.php?' + query, {cache: 'no-store'});
            if (!dialog.open || !result.isConnected) return;
            if (response.status === 401) location.replace('login.php');
            const data = await response.json();
            if (!dialog.open || !result.isConnected) return;
            if (!response.ok) throw new Error(data.error);
            const groups = new Map();
            for (const line of data.rows) {
                if (!groups.has(line.preview_id)) groups.set(line.preview_id, []);
                groups.get(line.preview_id).push(line);
            }
            result.append(...Array.from(groups.values(), lines => journalDetailSection(lines, true)));
            status.textContent = '';
            query.set('export', 'xlsx');
            exportLink.href = 'journal.php?' + query;
            exportLink.hidden = false;
        } catch (error) {
            if (dialog.open && result.isConnected) status.textContent = error.message;
        }
    });
    return button;
}

function renderJournal(view, initialFilters = new URLSearchParams()) {
    view.innerHTML = `
        <section class="module-panel" data-journal-module>
            <nav class="master-tabs" aria-label="Tampilan jurnal">
                <button type="button" data-view="journal" aria-pressed="true">Jurnal Umum</button>
                <button type="button" data-view="ledger" aria-pressed="false">Buku Besar</button>
            </nav>
            <form class="coa-form journal-filters" data-filters>
                ${kendoDateField('journal', 'date_from', 'Dari tanggal')}
                ${kendoDateField('journal', 'date_to', 'Sampai tanggal')}
                <label>Unit usaha<select name="unit"></select></label>
                <label>Tipe jurnal<select name="source"></select></label>
                <label>No. Bukti<input name="document" maxlength="32"></label>
                <label>Akun COA<select name="account"></select></label>
                <div class="coa-actions">
                    <button class="secondary" type="submit" disabled>Tampilkan</button>
                </div>
            </form>
            <div class="coa-toolbar">
                <button class="primary" type="button" data-new hidden>Jurnal manual baru</button>
                <a class="secondary coa-download" data-export download hidden>Simpan ke Excel</a>
            </div>
            <section class="coa-totals" data-summary aria-label="Saldo Buku Besar" hidden>
                <div><span>Saldo sebelum periode</span><strong data-opening></strong></div>
                <div><span>Mutasi debit</span><strong data-debit></strong></div>
                <div><span>Mutasi kredit</span><strong data-credit></strong></div>
                <div><span>Saldo akhir periode</span><strong data-closing></strong></div>
            </section>
            <p class="muted" data-opening-note hidden>Saldo awal COA mengikuti unit default akun.</p>
            <p class="coa-feedback" data-status role="status"></p>
            <button class="secondary" type="button" data-retry hidden>Coba lagi</button>
            <div class="coa-scroll" data-table tabindex="0" role="region" aria-label="Baris jurnal" hidden>
                <table class="coa-table"><thead></thead><tbody></tbody><tfoot></tfoot></table>
            </div>
            <nav class="coa-toolbar" data-pager aria-label="Halaman daftar jurnal" hidden>
                <button class="secondary" type="button" data-previous>Sebelumnya</button>
                <span data-page></span>
                <button class="secondary" type="button" data-next>Berikutnya</button>
            </nav>
            <dialog class="coa-dialog po-dialog" data-editor aria-labelledby="journal-editor-title">
                <h2 id="journal-editor-title">Jurnal manual baru</h2>
                <form>
                    <div class="coa-form">
                        ${kendoDateField('journal', 'journal_date', 'Tanggal jurnal')}
                        <label>Tipe jurnal<select name="source" required>
                            <option value="JU">Jurnal Umum (JU)</option>
                            <option value="ADJ">Penyesuaian (ADJ)</option>
                        </select></label>
                        <label>Unit usaha<select name="unit" required></select></label>
                        <label>Uraian<input name="description" required maxlength="200"></label>
                    </div>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Baris jurnal manual">
                        <table class="coa-table journal-edit-lines">
                            <thead><tr><th scope="col">Akun COA</th><th scope="col">Debit (Rp)</th>
                                <th scope="col">Kredit (Rp)</th><th scope="col">Aksi</th></tr></thead>
                            <tbody></tbody>
                        </table>
                    </div>
                    <div class="coa-toolbar">
                        <button class="secondary" type="button" data-add-line>Tambah baris</button>
                        <p role="status" data-totals></p>
                    </div>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-cancel>Batal</button>
                        <button class="primary" type="submit">Simpan jurnal</button>
                    </div>
                </form>
            </dialog>
            <dialog class="coa-dialog po-dialog" data-detail aria-labelledby="journal-detail-title">
                <h2 id="journal-detail-title"></h2>
                <div data-detail-lines></div>
                <form method="dialog" class="coa-actions"><button class="secondary">Tutup</button></form>
            </dialog>
        </section>`;

    const root = view.querySelector('[data-journal-module]');
    bindKendoDateFields(root);
    const find = selector => root.querySelector(selector);
    const filters = find('[data-filters]');
    const columns = find('[data-table] thead');
    const rows = find('[data-table] tbody');
    const footer = find('[data-table] tfoot');
    const summary = find('[data-summary]');
    const note = find('[data-opening-note]');
    const status = find('[data-status]');
    const retry = find('[data-retry]');
    const pager = find('[data-pager]');
    const previous = find('[data-previous]');
    const next = find('[data-next]');
    const exportLink = find('[data-export]');
    const create = find('[data-new]');
    const editor = find('[data-editor]');
    const editorForm = editor.querySelector('form');
    const editRows = editor.querySelector('tbody');
    const save = editorForm.querySelector('[type=submit]');
    const cancel = editorForm.querySelector('[data-cancel]');
    const addLine = editorForm.querySelector('[data-add-line]');
    const errorMessage = editorForm.querySelector('[role=alert]');
    const detail = find('[data-detail]');
    const cents = journalCents;
    const rupiah = journalRupiah;
    let metadata;
    let mode = 'journal';
    let page = 1;
    let pending = 0;
    let detailRequest = 0;
    let activeFilters;
    let requestKey;

    function balance(value) {
        const amount = cents(value);
        return rupiah(amount) + (amount === 0n ? '' : amount < 0n ? ' K' : ' D');
    }

    function journalUrl(parameters) {
        return 'journal.php?' + new URLSearchParams(parameters);
    }

    async function api(parameters, body) {
        const response = await fetch(journalUrl(parameters),
            body ? {method: 'POST', body} : {cache: 'no-store'});
        if (response.status === 401) location.replace('login.php');
        const data = await response.json();
        if (!response.ok) throw Error(data.error);
        return data;
    }

    function options(select, values, empty) {
        select.replaceChildren(new Option(empty, ''));
        values.forEach(([value, label]) => select.add(new Option(label, value)));
    }

    function cell(row, text, numeric = false, tag = 'td') {
        const node = document.createElement(tag);
        node.textContent = text;
        if (numeric) node.className = 'coa-number';
        if (tag === 'th') node.scope = 'col';
        row.append(node);
        return node;
    }

    function paint(result) {
        const ledger = result.filters.view === 'ledger';
        const labels = ['Tanggal', 'No. Bukti', 'Unit Usaha', 'Tipe Jurnal', 'Akun COA', 'Debit (Rp)', 'Kredit (Rp)', 'Uraian'];
        if (ledger) labels.push('Saldo (Rp)');
        columns.replaceChildren();
        rows.replaceChildren();
        const header = columns.insertRow();
        labels.forEach(label => cell(header, label, false, 'th'));
        for (const item of result.rows) {
            const row = rows.insertRow();
            cell(row, item.journal_date);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'secondary';
            button.textContent = item.source_number;
            button.addEventListener('click', () => openDetail(item.journal_id));
            cell(row, '').append(button);
            cell(row, item.unit_code || 'Belum ditentukan');
            cell(row, metadata.sources[item.source_type] || item.source_type);
            cell(row, item.account_code + ' · ' + item.account_name);
            cell(row, rupiah(cents(item.debit)), true);
            cell(row, rupiah(cents(item.credit)), true);
            cell(row, item.description);
            if (ledger) cell(row, balance(item.balance), true);
        }
        if (!result.rows.length) cell(rows.insertRow(), 'Belum ada jurnal pada rentang dan filter ini.').colSpan = labels.length;
        footer.replaceChildren();
        const totals = footer.insertRow();
        const totalLabel = cell(totals, 'Total hasil filter', false, 'th');
        totalLabel.scope = 'row';
        totalLabel.colSpan = 5;
        cell(totals, rupiah(cents(result.totals.debit)), true);
        cell(totals, rupiah(cents(result.totals.credit)), true);
        cell(totals, '').colSpan = labels.length - 7;
        find('[data-table]').hidden = false;
        pager.hidden = false;
        previous.disabled = page <= 1;
        next.disabled = !result.has_more;
        find('[data-page]').textContent = 'Halaman ' + page;
        if (ledger) {
            find('[data-opening]').textContent = balance(result.summary.opening);
            find('[data-debit]').textContent = rupiah(cents(result.summary.debit));
            find('[data-credit]').textContent = rupiah(cents(result.summary.credit));
            find('[data-closing]').textContent = balance(result.summary.closing);
            summary.hidden = false;
            note.hidden = !result.filters.unit;
        }
    }

    function clearResult() {
        summary.hidden = true;
        note.hidden = true;
        exportLink.hidden = true;
        find('[data-table]').hidden = true;
        pager.hidden = true;
        retry.hidden = true;
    }

    async function load(message = '') {
        const token = ++pending;
        clearResult();
        status.textContent = message || 'Memuat jurnal…';
        if (activeFilters.view === 'ledger' && !activeFilters.account) {
            status.textContent = 'Pilih akun COA, lalu klik Tampilkan.';
            return;
        }
        try {
            const data = await api({...activeFilters, page});
            if (token !== pending || !root.isConnected) return;
            paint(data);
            exportLink.href = journalUrl({...data.filters, export: 'xlsx'});
            exportLink.hidden = false;
            status.textContent = message;
        } catch (error) {
            if (token !== pending || !root.isConnected) return;
            status.textContent = error.message;
            retry.hidden = false;
        }
    }

    function applyFilters(viewMode, message = '') {
        mode = viewMode;
        page = 1;
        const ledger = mode === 'ledger';
        root.querySelectorAll('[data-view]').forEach(button => button.setAttribute('aria-pressed', String(button.dataset.view === mode)));
        filters.elements.source.disabled = ledger;
        filters.elements.source.parentElement.hidden = ledger;
        filters.elements.document.disabled = ledger;
        filters.elements.document.parentElement.hidden = ledger;
        filters.elements.account.options[0].textContent = ledger ? 'Pilih akun COA' : 'Semua akun';
        filters.elements.account.required = ledger;
        create.hidden = ledger || !metadata.can_post;
        activeFilters = {view: mode, ...Object.fromEntries(new FormData(filters))};
        load(message);
    }

    async function openDetail(id) {
        const token = ++detailRequest;
        try {
            const data = await api({id});
            if (token !== detailRequest || !root.isConnected) return;
            detail.querySelector('h2').textContent = data.rows[0].source_number;
            detail.querySelector('[data-detail-lines]').replaceChildren(journalDetailSection(data.rows, false));
            detail.showModal();
        } catch (error) {
            if (token === detailRequest) status.textContent = error.message;
        }
    }

    function editorTotals() {
        let debit = 0n;
        let credit = 0n;
        for (const row of editRows.rows) {
            for (const side of ['debit', 'credit']) {
                const input = row.querySelector('[data-' + side + ']');
                const amount = parseIdrInput(input.value, 18);
                input.setCustomValidity(!input.value || amount ? '' : 'Gunakan format nominal seperti 12.500,50.');
                if (side === 'debit') debit += cents(amount || '0');
                else credit += cents(amount || '0');
            }
            row.querySelector('button').disabled = editRows.rows.length <= 2;
        }
        addLine.disabled = editRows.rows.length >= 100;
        editorForm.querySelector('[data-totals]').textContent = 'Debit Rp ' + rupiah(debit) + ' · Kredit Rp ' + rupiah(credit)
            + ' · Selisih Rp ' + rupiah(debit - credit);
        return debit > 0n && debit === credit;
    }

    function addEditorLine() {
        const row = editRows.insertRow();
        const account = document.createElement('select');
        account.required = true;
        account.setAttribute('aria-label', 'Akun COA');
        options(account, metadata.accounts.map(item => [item.code, item.code + ' · ' + item.name]), 'Pilih akun');
        cell(row, '').append(account);
        for (const side of ['debit', 'credit']) {
            const field = document.createElement('input');
            field.inputMode = 'decimal';
            field.dataset[side] = '';
            field.setAttribute('aria-label', side === 'debit' ? 'Debit (Rp)' : 'Kredit (Rp)');
            field.addEventListener('input', event => {
                formatIdrInput(event, 18);
                editorTotals();
            });
            cell(row, '').append(field);
        }
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = 'Hapus baris';
        remove.addEventListener('click', () => {
            row.remove();
            editorTotals();
        });
        cell(row, '').append(remove);
        editorTotals();
        return account;
    }

    create.addEventListener('click', () => {
        if (!metadata.can_post) return;
        editorForm.reset();
        editorForm.elements.journal_date.value = [metadata.today, metadata.year + '-12-31'].sort()[0];
        errorMessage.textContent = '';
        requestKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        editRows.replaceChildren();
        addEditorLine();
        addEditorLine();
        editor.showModal();
    });
    addLine.addEventListener('click', () => addEditorLine().focus());
    cancel.addEventListener('click', () => editor.close());
    editor.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    editorForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (save.disabled) return;
        const balanced = editorTotals();
        if (!editorForm.reportValidity()) return;
        if (!balanced) {
            errorMessage.textContent = 'Total debit harus sama dengan total kredit dan lebih dari nol.';
            return;
        }
        const lines = Array.from(editRows.rows, row => ({
            account: row.querySelector('select').value,
            debit: parseIdrInput(row.querySelector('[data-debit]').value, 18) || '0',
            credit: parseIdrInput(row.querySelector('[data-credit]').value, 18) || '0'
        }));
        if (lines.some(line => (cents(line.debit) === 0n) === (cents(line.credit) === 0n))) {
            errorMessage.textContent = 'Isi tepat satu sisi debit atau kredit pada setiap baris.';
            return;
        }
        const body = new FormData(editorForm);
        body.set('lines', JSON.stringify(lines));
        body.set('request_key', requestKey);
        body.set('csrf', metadata.csrf);
        save.disabled = cancel.disabled = true;
        errorMessage.textContent = '';
        try {
            const result = await api({}, body);
            if (!root.isConnected) return;
            editor.close();
            const date = body.get('journal_date');
            filters.elements.document.value = '';
            if (date < activeFilters.date_from || date > activeFilters.date_to) {
                filters.elements.date_from.value = date;
                filters.elements.date_to.value = date;
            }
            applyFilters('journal', result.message);
        } catch (error) {
            errorMessage.textContent = error.message;
        } finally {
            save.disabled = cancel.disabled = false;
        }
    });

    filters.addEventListener('submit', event => {
        event.preventDefault();
        if (metadata) applyFilters(mode);
    });
    root.querySelectorAll('[data-view]').forEach(button => button.addEventListener('click', () => {
        if (metadata) applyFilters(button.dataset.view);
    }));
    previous.addEventListener('click', () => { page -= 1; load(); });
    next.addEventListener('click', () => { page += 1; load(); });
    retry.addEventListener('click', () => { if (metadata) load(); else initialize(); });

    async function initialize() {
        retry.hidden = true;
        status.textContent = 'Memuat jurnal…';
        try {
            metadata = await api({metadata: 1});
            if (!root.isConnected) return;
            const units = metadata.units.map(unit => [unit.code, unit.name]);
            options(filters.elements.unit, units, 'Semua unit');
            options(filters.elements.source, Object.entries(metadata.sources), 'Semua tipe');
            options(filters.elements.account, metadata.accounts.map(account => [account.code, account.code + ' · ' + account.name]), 'Semua akun');
            options(editorForm.elements.unit, units, 'Pilih unit');
            filters.elements.date_from.value = initialFilters.get('date_from') || metadata.defaults.date_from;
            filters.elements.date_to.value = initialFilters.get('date_to') || metadata.defaults.date_to;
            filters.elements.source.value = initialFilters.get('source') || metadata.defaults.source;
            filters.elements.document.value = initialFilters.get('document') || metadata.defaults.document;
            filters.querySelector('[type=submit]').disabled = false;
            applyFilters('journal');
        } catch (error) {
            status.textContent = error.message;
            retry.hidden = false;
        }
    }
    initialize();
}
