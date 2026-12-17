function renderUsp(view) {
    const ruleLabels = {DEPOSIT:'Setoran simpanan', DISBURSE:'Pencairan pinjaman', DISBURSE_ELECTRO:'Pencairan-Pinjaman Elektro',
        REPAYMENT:'Angsuran pinjaman', INTEREST:'Bunga simpanan'};
    const headers = ['Aksi', 'No. Bukti USP', 'Tanggal', 'Kode Anggota', 'Nama Anggota', 'Status Anggota', 'Jenis Transaksi',
        'Metode Bayar', 'Nominal Pokok', 'Jasa/Bunga/Provisi', 'PPh 4(2)', 'Netto Kas/Bank', 'Kd COA Lawan', 'Nama COA Lawan', 'Keterangan', 'Unit Usaha'];
    const dateField = (name, label) => `
        <div class="iso-date-field">
            <label for="usp-${name}">${label}</label>
            <span class="iso-date-control" data-usp-date>
                <input type="text" id="usp-${name}" name="${name}" placeholder="YYYY-MM-DD" title="Format YYYY-MM-DD"
                    pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" autocomplete="off" required>
                <input type="date" class="iso-date-native" tabindex="-1" aria-hidden="true">
                <button class="secondary" type="button" aria-label="Buka kalender ${label}" hidden>
                    <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                </button>
            </span>
        </div>`;
    view.innerHTML = `
        <section data-usp>
            <div class="usp-toolbar">
                <form class="coa-toolbar" aria-label="Filter riwayat USP" data-filter>
                    ${dateField('date_from', 'Tanggal awal')}
                    ${dateField('date_to', 'Tanggal akhir')}
                    <button class="secondary" type="submit">Tampilkan</button>
                </form>
                <div class="coa-actions">
                    <a class="secondary coa-download" data-export download hidden>Simpan ke Excel</a>
                    <button class="secondary" type="button" data-types hidden>Kelola jenis transaksi</button>
                    <button class="secondary" type="button" data-opening hidden>Saldo awal pinjaman</button>
                    <button class="primary" type="button" data-new disabled>Transaksi baru</button>
                </div>
            </div>
            <p class="muted" role="status" data-feedback></p>
            <div class="k-widget k-grid po-grid usp-grid">
                <div class="po-grid-content usp-grid-content" tabindex="0" role="region" aria-label="Riwayat transaksi USP">
                    <table><thead class="k-grid-header"><tr>${headers.map(label => '<th class="k-header" scope="col">' + label + '</th>').join('')}</tr></thead>
                        <tbody data-rows></tbody>
                        <tfoot><tr>
                            <th scope="row" colspan="8">Total rentang tanggal</th>
                            <td data-total-principal>—</td><td data-total-service>—</td>
                            <td data-total-tax>—</td><td data-total-net>—</td>
                            <td colspan="4"></td>
                        </tr></tfoot>
                    </table>
                </div>
                <div class="k-pager-wrap k-grid-pager po-pager">
                    <p class="usp-summary" data-count></p>
                    <nav class="usp-pagination" aria-label="Halaman riwayat USP">
                        <button class="secondary" type="button" data-previous disabled>Sebelumnya</button>
                        <span data-page>Halaman 1 dari 1</span>
                        <button class="secondary" type="button" data-next disabled>Berikutnya</button>
                    </nav>
                    <label>Baris per halaman <select data-size disabled><option>10</option><option>20</option><option>50</option><option>100</option></select></label>
                </div>
            </div>
            <button class="secondary" type="button" data-retry hidden>Coba lagi</button>
            <dialog class="coa-dialog usp-dialog" data-entry aria-labelledby="usp-entry-title">
                <h2 id="usp-entry-title">Transaksi USP baru</h2>
                <form>
                    <div class="coa-form">
                        ${dateField('transaction_date', 'Tanggal transaksi')}
                        <label>Unit usaha<select name="unit" required></select></label>
                        <label>Anggota<select name="member_code" required></select></label>
                        <label>Jenis transaksi<select name="type_code" required></select></label>
                        <label>Metode bayar<select name="payment_method" required></select></label>
                        <label data-principal>Nominal pokok (Rp)<input name="principal" inputmode="decimal" placeholder="Contoh 125.000"></label>
                        <label data-service><span></span><input name="service_amount" inputmode="decimal" placeholder="Contoh 12.500"></label>
                        <label class="usp-description">Keterangan<input name="description" maxlength="200"></label>
                    </div>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-close>Batal</button>
                        <button class="primary" type="submit">Simpan transaksi</button>
                    </div>
                </form>
                <div data-posted hidden>
                    <p class="pos-posted" tabindex="-1">No. bukti USP <strong data-number></strong></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-close>Selesai</button>
                        <button class="primary" type="button" data-again>Entri lagi</button>
                    </div>
                </div>
            </dialog>
            <dialog class="coa-dialog usp-dialog" data-type-dialog aria-labelledby="usp-type-title">
                <h2 id="usp-type-title">Kelola jenis transaksi</h2>
                <form>
                    <div class="coa-form">
                        <label>Jenis transaksi<select data-type-choice></select></label>
                        <label>Kode<input name="code" maxlength="24" required></label>
                        <label>Nama<input name="name" maxlength="80" required></label>
                        <label>Aturan jurnal<select name="posting_rule">${Object.entries(ruleLabels).map(([code, name]) => '<option value="' + code + '">' + name + '</option>').join('')}</select></label>
                        <label data-deposit-account>Akun COA setoran<select name="account_code"></select></label>
                        <label>Status<select name="active"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label>
                    </div>
                    <input type="hidden" name="revision">
                    <p role="status" data-type-message></p><p role="alert"></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-close>Tutup</button>
                        <button class="primary" type="submit">Simpan jenis transaksi</button>
                    </div>
                </form>
            </dialog>
            <dialog class="coa-dialog" data-opening-dialog aria-labelledby="usp-opening-title">
                <h2 id="usp-opening-title">Saldo awal pinjaman per anggota</h2>
                <p class="muted" data-opening-summary></p>
                <form>
                    <div class="coa-form">
                        <label>Anggota<select name="member_code" required></select></label>
                        <label>Saldo awal pokok (Rp)<input name="principal" inputmode="decimal" required></label>
                    </div>
                    <p role="status" data-opening-message></p><p role="alert"></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-close>Tutup</button>
                        <button class="primary" type="submit">Simpan saldo awal</button>
                    </div>
                </form>
            </dialog>
        </section>`;
    const root = view.querySelector('[data-usp]');
    const select = selector => root.querySelector(selector);
    const feedback = select('[data-feedback]');
    const filters = select('[data-filter]');
    const previous = select('[data-previous]');
    const next = select('[data-next]');
    const size = select('[data-size]');
    const exportLink = select('[data-export]');
    const retry = select('[data-retry]');
    const add = select('[data-new]');
    const entry = select('[data-entry]');
    const entryForm = entry.querySelector('form');
    const fields = entryForm.elements;
    const transactionCalendar = entry.querySelector('.iso-date-native');
    const posted = select('[data-posted]');
    const typeDialog = select('[data-type-dialog]');
    const typeForm = typeDialog.querySelector('form');
    const typeChoice = select('[data-type-choice]');
    const openingDialog = select('[data-opening-dialog]');
    const openingForm = openingDialog.querySelector('form');
    const rupiah = new Intl.NumberFormat('id-ID');
    const idrAmount = /^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/;
    let metadata;
    let current;
    let loadId = 0;
    let requestKey;
    let opening;

    function setDate(input, value) {
        input.value = value;
        input.dispatchEvent(new Event('input'));
    }
    root.querySelectorAll('[data-usp-date]').forEach(control => {
        const input = control.querySelector('[type="text"]');
        const calendar = control.querySelector('[type="date"]');
        const button = control.querySelector('button');
        input.addEventListener('input', () => {
            calendar.value = input.value;
            let error = '';
            if (input.value && calendar.value !== input.value) error = 'Masukkan tanggal yang valid dengan format YYYY-MM-DD.';
            else if (!calendar.validity.valid) {
                calendar.value = '';
                error = 'Tanggal harus berada pada tahun buku aktif dan tidak melewati hari ini.';
            }
            input.setCustomValidity(error);
        });
        if (typeof calendar.showPicker !== 'function') return;
        button.hidden = false;
        button.addEventListener('click', () => calendar.showPicker());
        calendar.addEventListener('change', () => setDate(input, calendar.value));
    });

    function money(value) {
        const [whole, fraction = '00'] = String(value).split('.');
        const formatted = whole === '-0' ? '-0' : rupiah.format(BigInt(whole));
        return 'Rp ' + formatted + (Number(fraction) ? ',' + fraction : '');
    }
    function decimal(value) {
        const text = value.trim();
        if (!text) return '0';
        if (!idrAmount.test(text)) {
            throw new Error('Periksa format nominal, misalnya 125.000,50.');
        }
        return text.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
    }
    function groupThousands(digits) {
        return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }
    function formatIdrInput(event) {
        const input = event.currentTarget;
        const value = input.value;
        const pasted = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
        const amount = pasted ? value.trim().replace(/^Rp\s*/i, '') : value;
        if (pasted && !idrAmount.test(amount)) return;
        const digits = amount.replace(/\./g, '');
        if (!/^\d*(?:,\d{0,2})?$/.test(digits)) return;
        const [whole, fraction] = digits.split(',');
        const grouped = groupThousands(whole);
        const formatted = fraction === undefined ? grouped : (grouped || '0') + ',' + fraction;
        if (formatted === value) return;

        const position = input.selectionStart;
        input.value = formatted;
        if (pasted) return;
        let remaining = value.slice(0, position).replace(/\./g, '').length;
        if (!whole && fraction !== undefined) remaining++;
        let caret = 0;
        while (remaining > 0 && caret < formatted.length) {
            if (formatted[caret++] !== '.') remaining--;
        }
        if (event.inputType === 'deleteContentForward' && formatted[caret] === '.') caret++;
        input.setSelectionRange(caret, caret);
    }
    for (const input of [fields.principal, fields.service_amount, openingForm.elements.principal]) {
        input.addEventListener('input', formatIdrInput);
    }
    function populate(control, rows, first) {
        control.replaceChildren(new Option(first, ''));
        rows.forEach(row => control.add(new Option(row.code + ' — ' + row.name, row.code)));
    }
    async function request(query = '', values) {
        const response = await fetch('usp.php' + query, values ? {method:'POST', body:values} : {cache:'no-store'});
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }
    function postForm(form, action, callback) {
        form.addEventListener('submit', async event => {
            event.preventDefault();
            if (form.dataset.saving) return;
            const error = form.querySelector('[role="alert"]');
            const buttons = form.querySelectorAll('button:not(:disabled)');
            error.textContent = '';
            form.dataset.saving = '1';
            buttons.forEach(button => { button.disabled = true; });
            const values = new FormData(form);
            values.set('action', action);
            values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
            try {
                await callback(values);
            } catch (failure) {
                error.textContent = failure.message;
            } finally {
                delete form.dataset.saving;
                buttons.forEach(button => { button.disabled = false; });
                if (form === openingForm && Number(opening?.locked)) form.querySelector('[type="submit"]').disabled = true;
            }
        });
    }
    for (const dialog of [entry, typeDialog, openingDialog]) {
        dialog.querySelectorAll('[data-close]').forEach(button => button.addEventListener('click', () => dialog.close()));
        dialog.addEventListener('cancel', event => {
            const form = dialog.querySelector('form');
            if (!form.hidden && form.dataset.saving) event.preventDefault();
        });
    }

    function activeTypes() { return metadata.types.filter(type => Number(type.active) === 1); }
    function updateAdd() { add.disabled = !metadata.members.length || !activeTypes().length; }
    function renderHistory(result) {
        const rows = select('[data-rows]');
        rows.replaceChildren();
        result.rows.forEach((record, index) => {
            const row = rows.insertRow();
            row.classList.toggle('k-alt', index % 2 === 1);
            row.insertCell().append(journalPreviewButton('usp', record.document_number, [record.journal_id]));
            [record.document_number, record.transaction_date, record.member_code, record.member_name, record.member_status,
                record.type_name, record.payment_method, money(record.principal), money(record.service_amount), money(record.withholding_tax),
                money(record.net_cash), record.account_code, record.account_name, record.description, record.unit_name || '—']
                .forEach(value => { row.insertCell().textContent = value; });
        });
        const first = (result.page - 1) * result.page_size + 1;
        const count = result.total ? first + '–' + (first + result.rows.length - 1) + ' dari ' + result.total : '0';
        select('[data-count]').textContent = count + ' transaksi';
        for (const column of ['principal', 'service', 'tax', 'net']) {
            select('[data-total-' + column + ']').textContent = money(result['total_' + column]);
        }
        select('[data-page]').textContent = 'Halaman ' + result.page + ' dari ' + result.pages;
        exportLink.href = 'usp.php?' + new URLSearchParams({export:'xlsx', date_from:result.date_from, date_to:result.date_to});
        exportLink.hidden = false;
    }
    async function load(range = {}, page = 1, pageSize = size.value, message = '') {
        const id = ++loadId;
        const params = new URLSearchParams({...range, page:String(page), page_size:pageSize});
        if (metadata) params.set('history_only', '1');
        previous.disabled = next.disabled = size.disabled = true;
        retry.hidden = true;
        feedback.textContent = 'Memuat riwayat USP…';
        try {
            const result = await request('?' + params);
            if (!root.isConnected || id !== loadId) return;
            if (!metadata) {
                metadata = result;
                select('[data-types]').hidden = select('[data-opening]').hidden = !metadata.can_manage;
                updateAdd();
            }
            current = result;
            setDate(filters.elements.date_from, result.date_from);
            setDate(filters.elements.date_to, result.date_to);
            renderHistory(result);
            feedback.textContent = message || (result.total ? '' : 'Belum ada transaksi pada rentang ini.');
        } catch (failure) {
            if (!root.isConnected || id !== loadId) return;
            feedback.textContent = [message, failure.message].filter(Boolean).join(' ');
            retry.hidden = false;
            retry.onclick = () => load(range, page, pageSize, message);
        } finally {
            if (id === loadId && current) {
                previous.disabled = current.page <= 1;
                next.disabled = current.page >= current.pages;
                size.value = String(current.page_size);
                size.disabled = false;
            }
        }
    }
    function currentRange() { return {date_from:current.date_from, date_to:current.date_to}; }
    filters.addEventListener('submit', event => {
        event.preventDefault();
        load(Object.fromEntries(new FormData(filters)));
    });
    previous.addEventListener('click', () => load(currentRange(), current.page - 1));
    next.addEventListener('click', () => load(currentRange(), current.page + 1));
    size.addEventListener('change', () => load(currentRange()));

    function updateEntry() {
        const rule = activeTypes().find(type => type.code === fields.type_code.value)?.posting_rule;
        const electro = rule === 'DISBURSE_ELECTRO';
        const principal = select('[data-principal]');
        const service = select('[data-service]');
        principal.hidden = !rule || rule === 'INTEREST';
        service.hidden = !rule || rule === 'DEPOSIT';
        fields.principal.disabled = principal.hidden;
        fields.principal.required = !principal.hidden;
        fields.service_amount.disabled = service.hidden;
        fields.service_amount.required = rule === 'INTEREST' || electro;
        service.querySelector('span').textContent = {DISBURSE:'Provisi (Rp)', DISBURSE_ELECTRO:'Pendapatan elektronik (Rp)',
            REPAYMENT:'Jasa bunga (Rp)', INTEREST:'Bunga bruto (Rp)'}[rule] || '';
        for (const option of fields.unit.options) {
            option.disabled = electro && Boolean(option.value) && !metadata.electro_cash_units.includes(option.value);
        }
        if (fields.unit.selectedOptions[0]?.disabled) fields.unit.value = '';
        for (const option of fields.payment_method.options) {
            option.disabled = electro ? option.value !== 'TUNAI'
                : option.value === 'QRIS' && (rule === 'DISBURSE' || rule === 'INTEREST');
        }
        if (fields.payment_method.selectedOptions[0]?.disabled) fields.payment_method.value = 'TUNAI';
    }
    function startEntry() {
        requestKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        entryForm.reset();
        fields.unit.replaceChildren(new Option('Pilih unit', ''), ...metadata.units.map(unit => new Option(unit.name, unit.code)));
        fields.unit.value = 'UNIT USP';
        populate(fields.member_code, metadata.members, 'Pilih anggota');
        populate(fields.type_code, activeTypes(), 'Pilih jenis transaksi');
        fields.payment_method.replaceChildren(...metadata.payment_methods.map(method => new Option(method, method)));
        transactionCalendar.min = metadata.book_year + '-01-01';
        transactionCalendar.max = [metadata.today, metadata.book_year + '-12-31'].sort()[0];
        setDate(fields.transaction_date, transactionCalendar.max < transactionCalendar.min ? '' : transactionCalendar.max);
        entryForm.querySelector('[role="alert"]').textContent = '';
        select('#usp-entry-title').textContent = 'Transaksi USP baru';
        posted.hidden = true;
        entryForm.hidden = false;
        updateEntry();
        if (!entry.open) entry.showModal();
        fields.transaction_date.focus();
    }
    add.addEventListener('click', startEntry);
    select('[data-again]').addEventListener('click', startEntry);
    fields.type_code.addEventListener('change', updateEntry);
    postForm(entryForm, 'transaction', async values => {
        for (const field of ['principal', 'service_amount']) values.set(field, decimal(values.get(field) || ''));
        values.set('request_key', requestKey);
        const result = await request('', values);
        if (!root.isConnected) return;
        select('#usp-entry-title').textContent = 'Transaksi USP tersimpan';
        select('[data-number]').textContent = result.document_number;
        entryForm.hidden = true;
        posted.hidden = false;
        posted.querySelector('p').focus();
        const date = values.get('transaction_date');
        const range = currentRange();
        load(date >= range.date_from && date <= range.date_to ? range : {date_from:date, date_to:date}, 1, size.value,
            'Bukti ' + result.document_number + ' diposting.');
    });

    function updateTypeRule() {
        const deposit = typeForm.elements.posting_rule.value === 'DEPOSIT';
        select('[data-deposit-account]').hidden = !deposit;
        typeForm.elements.account_code.required = deposit;
    }
    function editType(code, message = '') {
        const type = metadata.types.find(item => item.code === code);
        const fields = typeForm.elements;
        fields.code.value = type?.code || '';
        fields.code.readOnly = Boolean(type);
        fields.name.value = type?.name || '';
        fields.posting_rule.value = type?.posting_rule || 'DEPOSIT';
        fields.account_code.value = type?.account_code || '';
        fields.active.value = type?.active ?? '1';
        fields.revision.value = type?.revision ?? '';
        select('[data-type-message]').textContent = message;
        typeForm.querySelector('[role="alert"]').textContent = '';
        updateTypeRule();
    }
    select('[data-types]').addEventListener('click', () => {
        populate(typeChoice, metadata.types, 'Tambah jenis transaksi');
        populate(typeForm.elements.account_code, metadata.deposit_accounts, 'Pilih akun COA');
        editType('');
        typeDialog.showModal();
    });
    typeChoice.addEventListener('change', () => editType(typeChoice.value));
    typeForm.elements.posting_rule.addEventListener('change', updateTypeRule);
    postForm(typeForm, 'type', async values => {
        const result = await request('', values);
        metadata.types = result.types;
        populate(typeChoice, metadata.types, 'Tambah jenis transaksi');
        typeChoice.value = values.get('code').trim().toUpperCase();
        editType(typeChoice.value, result.message);
        updateAdd();
    });

    function showOpening(result, member = '') {
        opening = result;
        const fields = openingForm.elements;
        populate(fields.member_code, opening.members, 'Pilih anggota');
        fields.member_code.value = member;
        setOpeningAmount(member);
        fields.principal.readOnly = Boolean(Number(opening.locked));
        openingForm.querySelector('[type="submit"]').disabled = Boolean(Number(opening.locked));
        select('[data-opening-summary]').textContent = 'Tahun buku ' + opening.book_year + ' · Rincian ' + money(opening.allocated)
            + ' · Piutang SP di COA ' + money(opening.target) + (Number(opening.ready) ? ' · Cocok' : ' · Belum cocok')
            + (Number(opening.locked) ? ' · Terkunci' : '');
    }
    function setOpeningAmount(member) {
        const amount = opening.members.find(row => row.code === member)?.principal;
        const [whole, fraction] = amount ? amount.split('.') : ['', ''];
        openingForm.elements.principal.value = groupThousands(whole) + (fraction ? ',' + fraction : '');
    }
    const openOpening = select('[data-opening]');
    openOpening.addEventListener('click', async () => {
        openOpening.disabled = true;
        try {
            const result = await request('?opening=1');
            if (!root.isConnected) return;
            showOpening(result);
            select('[data-opening-message]').textContent = '';
            openingForm.querySelector('[role="alert"]').textContent = '';
            openingDialog.showModal();
        } catch (failure) {
            feedback.textContent = failure.message;
        } finally {
            openOpening.disabled = false;
        }
    });
    openingForm.elements.member_code.addEventListener('change', event => {
        setOpeningAmount(event.target.value);
    });
    postForm(openingForm, 'opening', async values => {
        values.set('principal', decimal(values.get('principal')));
        values.set('book_year', opening.book_year);
        const result = await request('', values);
        showOpening(await request('?opening=1'), values.get('member_code'));
        select('[data-opening-message]').textContent = result.message;
    });
    load();
}
