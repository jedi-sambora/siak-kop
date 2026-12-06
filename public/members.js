function renderMembers(view) {
    view.innerHTML = `
        <div class="coa-heading">
            <h2>Master Anggota</h2>
            <button type="button" class="secondary" data-switch>Kelola Status Keanggotaan</button>
        </div>
        <div class="coa-toolbar">
            <input type="search" aria-label="Cari data" placeholder="Cari kode, nama, atau departemen">
            <select aria-label="Status keanggotaan"></select>
            <button type="button" class="primary" data-add disabled>Tambah anggota</button>
        </div>
        <p class="muted coa-count" role="status"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Tabel anggota">
            <table class="coa-table"><thead><tr></tr></thead><tbody></tbody></table>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog" aria-labelledby="member-editor-title">
            <h2 id="member-editor-title"></h2>
            <form>
                <div class="coa-form"></div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary">Batal</button>
                    <button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>`;

    const select = selector => view.querySelector(selector);
    const heading = select('.coa-heading h2');
    const switchMode = select('[data-switch]');
    const search = select('input[type="search"]');
    const filter = select('.coa-toolbar select');
    const add = select('[data-add]');
    const retry = select('[data-retry]');
    const feedback = select('[role="status"]');
    const grid = select('.coa-scroll');
    const header = select('thead tr');
    const body = select('tbody');
    const pager = createMasterPager(render);
    grid.after(pager.element);
    const dialog = select('dialog');
    const form = select('form');
    const formFields = select('.coa-form');
    const error = select('[role="alert"]');
    const cancel = form.querySelector('[type="button"]');
    const save = form.querySelector('[type="submit"]');
    const money = new Intl.NumberFormat('id-ID', {
        style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2
    });
    const wholeRupiah = new Intl.NumberFormat('id-ID', {
        style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0
    });
    let statusMode = false;
    let editing = null;
    let data = null;

    async function request(values) {
        const response = await fetch('members.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function formatStoredRupiah(value) {
        const amount = Number(value);
        return Number.isFinite(amount) ? money.format(amount) : '';
    }

    function formatRupiahInput(value) {
        const localized = String(value).replace(/Rp/gi, '').replace(/[\s.]/g, '');
        const comma = localized.indexOf(',');
        const whole = (comma < 0 ? localized : localized.slice(0, comma)).replace(/\D/g, '');
        const fraction = comma < 0 ? '' : localized.slice(comma + 1).replace(/\D/g, '').slice(0, 2);
        if (!whole && comma < 0) return '';
        const formatted = wholeRupiah.format(Number(whole || '0'));
        return comma < 0 ? formatted : formatted + ',' + fraction;
    }

    function rupiahToDecimal(value) {
        return String(value).replace(/Rp/gi, '').replace(/[\s.]/g, '').replace(',', '.');
    }

    function addField(name, label, options) {
        const wrapper = document.createElement('label');
        wrapper.textContent = label;
        const input = document.createElement(options.choices ? 'select' : 'input');
        input.name = name;
        input.required = options.required !== false;
        if (options.choices) {
            input.add(new Option('Pilih status', ''));
            options.choices.forEach(row => input.add(new Option(row.nm_sts, row.kd_sts)));
        } else {
            input.maxLength = options.max;
            input.readOnly = Boolean(options.key && editing);
            if (options.currency) {
                input.inputMode = 'decimal';
                input.addEventListener('input', () => { input.value = formatRupiahInput(input.value); });
                input.addEventListener('blur', () => {
                    if (input.value) input.value = formatStoredRupiah(rupiahToDecimal(input.value));
                });
            }
        }
        input.value = editing
            ? (options.currency ? formatStoredRupiah(editing[name]) : editing[name])
            : (options.currency ? formatStoredRupiah(0) : '');
        wrapper.append(input);
        formFields.append(wrapper);
    }

    function open(row) {
        editing = row;
        error.textContent = '';
        formFields.replaceChildren();
        select('#member-editor-title').textContent = (row ? 'Edit ' : 'Tambah ') +
            (statusMode ? 'status keanggotaan' : 'anggota');
        if (statusMode) {
            addField('kd_sts', 'Kode status', { max: 20, key: true });
            addField('nm_sts', 'Nama status', { max: 80 });
        } else {
            addField('code', 'NIK / ID anggota', { max: 32, key: true });
            addField('name', 'Nama lengkap', { max: 160 });
            addField('department', 'Departemen', { max: 120, required: false });
            addField('kd_sts', 'Status keanggotaan', { choices: data.statuses });
            addField('loan_limit', 'Plafon pinjaman (Rp)', { max: 22, currency: true });
        }
        dialog.showModal();
    }

    function render(message = '') {
        if (!data) return;
        const names = new Map(data.statuses.map(row => [row.kd_sts, row.nm_sts]));
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        const matches = fields => fields.some(field => field.toLocaleLowerCase('id-ID').includes(term));
        const rows = statusMode
            ? data.statuses.filter(row => matches([row.kd_sts, row.nm_sts]))
            : data.members.filter(row => (!filter.value || filter.value === row.kd_sts) &&
                matches([row.code, row.name, row.department]));
        const labels = statusMode ? ['Kode status', 'Nama status'] :
            ['NIK / ID', 'Nama anggota', 'Departemen', 'Status keanggotaan', 'Plafon pinjaman'];
        header.replaceChildren();
        [...labels, 'Aksi'].forEach(label => {
            const cell = document.createElement('th');
            cell.scope = 'col';
            cell.textContent = label;
            header.append(cell);
        });
        body.replaceChildren();
        pager.slice(rows).forEach(row => {
            const tr = body.insertRow();
            const values = statusMode ? [row.kd_sts, row.nm_sts] :
                [row.code, row.name, row.department, names.get(row.kd_sts) || row.kd_sts, money.format(row.loan_limit)];
            values.forEach(value => { tr.insertCell().textContent = value || '—'; });
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'secondary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', 'Edit ' + (statusMode ? row.nm_sts : row.name));
            edit.addEventListener('click', () => open(row));
            tr.insertCell().append(edit);
        });
        const count = statusMode ? data.statuses.length : data.members.length;
        feedback.textContent = (message ? message + ' ' : '') + (rows.length
            ? rows.length + ' dari ' + count + (statusMode ? ' status' : ' anggota')
            : 'Tidak ada data yang cocok.');
    }

    async function load(message) {
        if (!view.isConnected) return;
        data = null;
        pager.element.hidden = true;
        add.disabled = switchMode.disabled = retry.hidden = true;
        body.replaceChildren();
        feedback.textContent = 'Memuat data…';
        try {
            data = await request();
            if (!view.isConnected) return;
            const previous = filter.value;
            filter.replaceChildren(new Option('Semua status', ''));
            data.statuses.forEach(row => filter.add(new Option(row.nm_sts, row.kd_sts)));
            filter.value = data.statuses.some(row => row.kd_sts === previous) ? previous : '';
            add.disabled = switchMode.disabled = false;
            render(message);
        } catch (failure) {
            feedback.textContent = failure.message;
            retry.hidden = false;
        }
    }

    const filterFromStart = () => {
        pager.reset();
        render();
    };
    switchMode.addEventListener('click', () => {
        statusMode = !statusMode;
        heading.textContent = statusMode ? 'Master Status Keanggotaan' : 'Master Anggota';
        switchMode.textContent = statusMode ? 'Kembali ke Anggota' : 'Kelola Status Keanggotaan';
        add.textContent = statusMode ? 'Tambah status' : 'Tambah anggota';
        filter.hidden = statusMode;
        search.value = '';
        search.placeholder = statusMode ? 'Cari kode atau nama status' : 'Cari kode, nama, atau departemen';
        grid.setAttribute('aria-label', statusMode ? 'Tabel status keanggotaan' : 'Tabel anggota');
        filterFromStart();
    });
    search.addEventListener('input', filterFromStart);
    filter.addEventListener('change', filterFromStart);
    add.addEventListener('click', () => open(null));
    retry.addEventListener('click', () => load());
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const values = new FormData(form);
        values.set('resource', statusMode ? 'status' : 'member');
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        if (!statusMode) values.set('loan_limit', rupiahToDecimal(values.get('loan_limit')));
        error.textContent = '';
        save.disabled = cancel.disabled = true;
        try {
            const result = await request(values);
            dialog.close();
            load(result.message);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            save.disabled = cancel.disabled = false;
        }
    });
    load();
}
