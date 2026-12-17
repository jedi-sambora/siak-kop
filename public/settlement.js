function renderSettlement(view) {
    view.innerHTML = `
        <section class="module-panel" data-settlement>
            <div class="coa-toolbar">
                <label>Daftar
                    <select data-list>
                        <option value="PENDING">Antrean QRIS</option>
                        <option value="SETTLED">Riwayat pencairan QRIS</option>
                        <option value="RAK">Riwayat RAK</option>
                    </select>
                </label>
                <button class="primary" type="button" data-transfer disabled>Pemindahan dana</button>
                <button class="secondary" type="button" data-refresh>Muat ulang</button>
                <a class="secondary coa-download" data-export download hidden>Simpan ke Excel</a>
            </div>
            <p class="coa-feedback" role="status" data-status></p>
            <div class="coa-scroll" tabindex="0" role="region" aria-label="Daftar transaksi">
                <table class="coa-table">
                    <thead><tr></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <nav class="coa-toolbar" aria-label="Halaman riwayat">
                <button class="secondary" type="button" data-previous disabled>Sebelumnya</button>
                <span data-page>Halaman 1</span>
                <button class="secondary" type="button" data-next disabled>Berikutnya</button>
            </nav>
            <dialog class="coa-dialog usp-dialog" aria-labelledby="settlement-entry-title">
                <h2 id="settlement-entry-title"></h2>
                <p data-source></p>
                <form>
                    <div class="coa-form" data-fields></div>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button class="secondary" type="button" data-cancel>Batal</button>
                        <button class="primary" type="submit">Simpan</button>
                    </div>
                </form>
            </dialog>
        </section>`;
    const root = view.querySelector('[data-settlement]');
    const select = root.querySelector('[data-list]');
    const status = root.querySelector('[data-status]');
    const head = root.querySelector('thead tr');
    const rows = root.querySelector('tbody');
    const dialog = root.querySelector('dialog');
    const heading = dialog.querySelector('h2');
    const form = dialog.querySelector('form');
    const fields = form.querySelector('[data-fields]');
    const submit = form.querySelector('[type=submit]');
    const cancel = form.querySelector('[data-cancel]');
    const alert = form.querySelector('[role=alert]');
    const transfer = root.querySelector('[data-transfer]');
    const exportLink = root.querySelector('[data-export]');
    const previous = root.querySelector('[data-previous]');
    const next = root.querySelector('[data-next]');
    const formatter = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 2});
    const money = value => value == null ? '–' : formatter.format(value);
    const unit = row => row.unit_name || row.unit_code;
    const accountOptions = list => list.map(account => [account.code, account.code + ' · ' + account.name]);
    let config;
    let page = 1;
    let request = 0;
    let actionFields;
    let drag;

    function dialogOffset() {
        const rect = dialog.getBoundingClientRect();
        return [
            rect.left - (document.documentElement.clientWidth - rect.width) / 2,
            rect.top - (document.documentElement.clientHeight - rect.height) / 2
        ];
    }

    function moveDialog(x, y) {
        dialog.style.setProperty('--transfer-x', x + 'px');
        dialog.style.setProperty('--transfer-y', y + 'px');
    }

    heading.addEventListener('pointerdown', event => {
        if (!dialog.classList.contains('settlement-transfer-dialog') || !event.isPrimary || event.button !== 0) return;
        const [x, y] = dialogOffset();
        drag = {pointer: event.pointerId, x: x - event.clientX, y: y - event.clientY};
        heading.setPointerCapture(event.pointerId);
    });
    heading.addEventListener('pointermove', event => {
        if (drag && event.pointerId === drag.pointer) moveDialog(drag.x + event.clientX, drag.y + event.clientY);
    });
    heading.addEventListener('lostpointercapture', event => {
        if (drag && event.pointerId === drag.pointer) drag = null;
    });
    heading.addEventListener('keydown', event => {
        const directions = {ArrowLeft: [-16, 0], ArrowRight: [16, 0], ArrowUp: [0, -16], ArrowDown: [0, 16]};
        const direction = directions[event.key];
        if (!dialog.classList.contains('settlement-transfer-dialog') || !direction) return;
        event.preventDefault();
        const [x, y] = dialogOffset();
        moveDialog(x + direction[0], y + direction[1]);
    });

    async function api(url = '', options = {}) {
        const response = await fetch('settlement.php' + url, {cache: 'no-store', ...options});
        if (response.status === 401) location.replace('login.php');
        const data = await response.json();
        if (!response.ok) throw new Error(data.error);
        return data;
    }

    function cell(row, tag, value, numeric = false) {
        const item = document.createElement(tag);
        if (tag === 'th') item.scope = 'col';
        if (numeric) item.className = 'coa-number';
        item.textContent = value ?? '–';
        row.append(item);
        return item;
    }

    function paint(data) {
        const current = select.value;
        const rak = current === 'RAK';
        const settled = current === 'SETTLED';
        const labels = rak ? ['Aksi', 'Bukti RAK', 'Tanggal', 'Unit Pengirim', 'Akun Keluar', 'Unit Penerima',
            'Akun Masuk', 'Nominal (Rp)', 'Keterangan', 'Akun Perantara']
            : ['Aksi', 'Bukti Sumber', 'Tanggal Transaksi', 'Unit', 'Customer / Anggota', 'Bruto (Rp)'].concat(settled
                ? ['Bukti Pencairan', 'Tanggal Cair', 'Bank Tujuan', 'MDR (Rp)', 'Netto (Rp)', 'Referensi'] : []);
        head.replaceChildren();
        rows.replaceChildren();
        labels.forEach(label => cell(head, 'th', label));
        data.rows.forEach(item => {
            const row = rows.insertRow();
            const actions = cell(row, 'td', '');
            const documentNumber = settled ? item.settlement_number : item.document_number;
            if (rak) {
                [item.document_number, item.transfer_date, item.from_unit, item.from_account + ' · ' + item.from_name,
                    item.to_unit, item.to_account + ' · ' + item.to_name].forEach(value => cell(row, 'td', value));
                cell(row, 'td', money(item.amount), true);
                cell(row, 'td', item.description);
                cell(row, 'td', item.intermediary_code ? item.intermediary_code + ' · ' + item.intermediary_name : null);
                actions.append(journalPreviewButton('settlement', documentNumber, [item.journal_id]));
                return;
            }
            [item.document_number, item.source_date, unit(item), item.party].forEach(value => cell(row, 'td', value));
            cell(row, 'td', money(item.gross), true);
            if (settled) {
                cell(row, 'td', item.settlement_number);
                cell(row, 'td', item.payment_date);
                const bank = data.banks.find(account => account.code === item.account_code);
                cell(row, 'td', bank ? bank.code + ' · ' + bank.name : item.account_code);
                cell(row, 'td', money(item.fee), true);
                cell(row, 'td', money(item.net), true);
                cell(row, 'td', item.payment_reference || '–');
            } else {
                const button = document.createElement('button');
                button.className = 'secondary';
                button.type = 'button';
                button.textContent = 'Catat pencairan';
                button.setAttribute('aria-label', 'Catat pencairan ' + item.document_number);
                button.disabled = !data.banks.length || !data.qris_intermediary_accounts.length;
                button.addEventListener('click', () => openEntry(item));
                actions.append(button);
            }
            actions.append(journalPreviewButton('settlement', documentNumber, [item.journal_id]));
        });
        if (!data.rows.length) {
            cell(rows.insertRow(), 'td', 'Belum ada transaksi pada daftar ini.').colSpan = labels.length;
        }
    }

    async function load(message = '') {
        const token = ++request;
        exportLink.hidden = true;
        previous.disabled = true;
        next.disabled = true;
        rows.replaceChildren();
        head.replaceChildren();
        status.textContent = message || 'Memuat transaksi…';
        try {
            const data = await api('?view=' + select.value + '&page=' + page);
            if (token !== request) return;
            config = data;
            paint(data);
            exportLink.href = 'settlement.php?' + new URLSearchParams({view: select.value, export: 'xlsx'});
            exportLink.hidden = false;
            transfer.disabled = data.accounts.length < 2 || !data.transfer_intermediary_accounts.length;
            previous.disabled = page <= 1;
            next.disabled = !data.has_more;
            root.querySelector('[data-page]').textContent = 'Halaman ' + page;
            status.textContent = message;
        } catch (error) {
            if (token === request) {
                previous.disabled = page <= 1;
                status.textContent = [message, error.message].filter(Boolean).join(' ');
            }
        }
    }

    function field(label, name, attributes, options) {
        const container = document.createElement('label');
        container.textContent = label;
        const input = document.createElement(options ? 'select' : 'input');
        input.name = name;
        Object.assign(input, attributes);
        if (options) {
            input.append(new Option('Pilih…', ''));
            options.forEach(([value, text]) => input.append(new Option(text, value)));
        }
        container.append(input);
        fields.append(container);
        return input;
    }

    function dateField(name, min, max) {
        const date = document.createElement('div');
        date.className = 'iso-date-field';
        date.innerHTML = `
            <label for="settlement-entry-date">Tanggal</label>
            <span class="iso-date-control">
                <input id="settlement-entry-date" type="text" required
                    placeholder="YYYY-MM-DD" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" autocomplete="off">
                <input type="date" class="iso-date-native" tabindex="-1" aria-hidden="true">
                <button class="secondary" type="button" aria-label="Buka kalender" hidden>
                    <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                </button>
            </span>`;
        const input = date.querySelector('input[type="text"]');
        const calendar = date.querySelector('input[type="date"]');
        const button = date.querySelector('button');
        calendar.min = min;
        calendar.max = max;
        input.name = name;
        input.value = max;

        function validate() {
            calendar.value = input.value;
            let error = '';
            if (input.value && calendar.value !== input.value) {
                error = 'Masukkan tanggal yang valid dengan format YYYY-MM-DD.';
            } else if (!calendar.validity.valid) {
                calendar.value = '';
                error = 'Masukkan tanggal antara ' + min + ' dan ' + max + '.';
            }
            input.setCustomValidity(error);
        }

        input.addEventListener('input', validate);
        if (typeof calendar.showPicker === 'function') {
            button.hidden = false;
            button.addEventListener('click', () => calendar.showPicker());
            calendar.addEventListener('change', () => {
                input.value = calendar.value;
                validate();
            });
        }
        validate();
        fields.append(date);
    }

    function amountField(label, name, allowZero) {
        const input = field(label, name, {
            type: 'text', inputMode: 'decimal', value: allowZero ? '0' : '',
            required: true, placeholder: 'Contoh 12.500,50'
        });
        input.addEventListener('input', event => {
            formatIdrInput(event, 18);
            const amount = parseIdrInput(input.value, 18);
            let error = '';
            if (input.value && !amount) {
                error = 'Masukkan nominal dalam format seperti 12.500,50.';
            } else if (amount && !allowZero && Number(amount) === 0) {
                error = 'Nominal transfer harus lebih dari nol.';
            }
            input.setCustomValidity(error);
        });
    }

    function openEntry(item) {
        fields.replaceChildren();
        alert.textContent = '';
        drag = null;
        dialog.style.removeProperty('--transfer-x');
        dialog.style.removeProperty('--transfer-y');
        dialog.classList.toggle('settlement-transfer-dialog', !item);
        heading.textContent = item ? 'Catat pencairan QRIS' : 'Pemindahan dana';
        if (item) heading.removeAttribute('tabindex');
        else heading.tabIndex = 0;
        const summary = dialog.querySelector('[data-source]');
        summary.hidden = !item;
        summary.textContent = item ? item.document_number + ' · ' + unit(item) + ' · Rp ' + money(item.gross) : '';
        const year = config.book_year;
        const first = year + '-01-01';
        const last = year + '-12-31';
        const min = item && item.source_date > first ? item.source_date : first;
        const max = config.today < last ? config.today : last;
        dateField(item ? 'payment_date' : 'transfer_date', min, max);
        if (item) {
            actionFields = {action: 'settle_qris', source: item.source, id: item.id};
            field('Bank tujuan', 'account_code', {required: true}, accountOptions(config.banks));
            const intermediary = config.qris_intermediary_accounts;
            field('Akun perantara', 'intermediary_account', {required: true}, accountOptions(intermediary)).value = intermediary[0].code;
            amountField('Potongan MDR (Rp)', 'fee', true);
            field('Referensi bank', 'payment_reference', {maxLength: 80});
        } else {
            const key = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            actionFields = {action: 'transfer', request_key: key};
            const units = config.units.map(unit => [unit.code, unit.name]);
            field('Unit pengirim', 'from_unit', {required: true}, units);
            field('Akun keluar', 'from_account', {required: true}, accountOptions(config.accounts));
            field('Unit penerima', 'to_unit', {required: true}, units);
            field('Akun masuk', 'to_account', {required: true}, accountOptions(config.accounts));
            const intermediary = config.transfer_intermediary_accounts;
            field('Akun perantara', 'intermediary_account', {required: true}, accountOptions(intermediary)).value = intermediary[0].code;
            amountField('Nominal transfer (Rp)', 'amount', false);
            field('Keterangan', 'description', {maxLength: 200, required: true});
        }
        dialog.showModal();
        if (!item) form.elements.transfer_date.focus();
    }

    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (submit.disabled) return;
        const body = new FormData(form);
        const amountName = actionFields.action === 'settle_qris' ? 'fee' : 'amount';
        body.set(amountName, parseIdrInput(body.get(amountName), 18));
        Object.entries(actionFields).forEach(([key, value]) => body.set(key, value));
        body.set('csrf', config.csrf);
        submit.disabled = true;
        cancel.disabled = true;
        alert.textContent = '';
        try {
            const data = await api('', {method: 'POST', body});
            if (actionFields.action === 'transfer') select.value = 'RAK';
            page = 1;
            dialog.close();
            load(data.message);
        } catch (error) {
            alert.textContent = error.message;
        } finally {
            submit.disabled = false;
            cancel.disabled = false;
        }
    });
    dialog.addEventListener('cancel', event => {
        if (submit.disabled) event.preventDefault();
    });
    cancel.addEventListener('click', () => dialog.close());
    transfer.addEventListener('click', () => openEntry());
    select.addEventListener('change', () => { page = 1; load(); });
    root.querySelector('[data-refresh]').addEventListener('click', () => load());
    previous.addEventListener('click', () => { page -= 1; load(); });
    next.addEventListener('click', () => { page += 1; load(); });
    load();
}
