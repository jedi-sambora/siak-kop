function renderCustomers(view) {
    view.innerHTML = `
        <div class="coa-heading"><h2>Master Customer</h2></div>
        <div class="coa-toolbar">
            <input type="search" aria-label="Cari customer" placeholder="Cari kode, nama, atau NPWP/NIK">
            <select aria-label="Kategori customer">
                <option value="">Semua kategori</option>
                <option value="UMUM">Umum</option><option value="KARYAWAN">Karyawan</option>
                <option value="KORPORASI">Korporasi</option>
            </select>
            <button type="button" class="primary" data-add disabled>Tambah customer</button>
        </div>
        <p class="muted coa-count" role="status"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Tabel customer">
            <table class="coa-table">
                <thead><tr><th scope="col">Kode</th><th scope="col">Nama customer</th><th scope="col">Kategori</th>
                    <th scope="col">Status PKP</th><th scope="col">NPWP/NIK</th><th scope="col">Limit kredit</th>
                    <th scope="col">Termin TOP</th><th scope="col">Kredit diizinkan</th>
                    <th scope="col">Piutang terbuka</th><th scope="col">Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog" aria-labelledby="customer-editor-title">
            <h2 id="customer-editor-title"></h2>
            <form>
                <div class="coa-form">
                    <label data-member>Kaitkan anggota <select name="member_code"></select></label>
                    <label>Kode customer<input name="code" maxlength="32" required></label>
                    <label>Nama customer<input name="name" maxlength="160" required></label>
                    <label>Kategori<select name="category">
                        <option value="UMUM">Umum</option><option value="KARYAWAN">Karyawan</option>
                        <option value="KORPORASI">Korporasi</option>
                    </select></label>
                    <label>Status PKP<select name="pkp_status"><option>NON-PKP</option><option>PKP</option></select></label>
                    <label>NPWP/NIK<input name="npwp" maxlength="32"></label>
                    <label>Limit kredit toko (Rp)<input name="credit_limit" inputmode="decimal" maxlength="22" required></label>
                    <label>Termin TOP (hari)<input type="number" name="payment_days" min="0" max="3650" required></label>
                    <label>Kredit diizinkan<select name="credit_allowed"><option value="0">Tidak</option><option value="1">Ya</option></select></label>
                </div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary">Batal</button><button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>`;

    const select = selector => view.querySelector(selector);
    const search = select('input[type="search"]');
    const filter = select('.coa-toolbar select');
    const add = select('[data-add]');
    const retry = select('[data-retry]');
    const status = select('[role="status"]');
    const body = select('tbody');
    const pager = createMasterPager(render);
    select('.coa-scroll').after(pager.element);
    const dialog = select('dialog');
    const form = select('form');
    const fields = form.elements;
    const error = select('[role="alert"]');
    const save = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[type="button"]');
    const categories = { UMUM: 'Umum', KARYAWAN: 'Karyawan', KORPORASI: 'Korporasi' };
    const money = new Intl.NumberFormat('id-ID', {
        style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2
    });
    let data;
    let editing;

    function creditDecimal(value) {
        const amount = value.trim().replace(/^Rp\s*/i, '');
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{1,2})?$/.test(amount)) return null;
        const decimal = amount.replace(/\./g, '').replace(',', '.').replace(/^0+(?=\d)/, '');
        return /^\d{1,12}(?:\.\d{1,2})?$/.test(decimal) ? decimal : null;
    }

    async function request(values) {
        const response = await fetch('customers.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function updateRules() {
        const general = fields.category.value === 'UMUM';
        fields.npwp.required = fields.pkp_status.value === 'PKP';
        fields.category.disabled = Boolean(fields.member_code.value || (editing &&
            (editing.code === 'CUST-000' || Number(editing.linked_member))));
        fields.credit_limit.readOnly = fields.credit_allowed.disabled = general;
        if (general) {
            fields.credit_limit.value = money.format(0);
            fields.credit_allowed.value = '0';
        }
    }

    function open(row) {
        editing = row;
        form.reset();
        error.textContent = '';
        select('#customer-editor-title').textContent = row ? 'Edit customer' : 'Tambah customer';
        fields.member_code.replaceChildren(new Option('Tanpa tautan anggota', ''));
        const showMembers = !row && data.members.length > 0;
        select('[data-member]').hidden = !showMembers;
        fields.member_code.disabled = !showMembers;
        if (showMembers) {
            data.members.forEach(member => fields.member_code.add(new Option(member.code + ' · ' + member.name, member.code)));
        }
        fields.code.readOnly = Boolean(row);
        if (row) {
            ['code', 'name', 'category', 'pkp_status', 'npwp', 'payment_days', 'credit_allowed'].forEach(key => {
                fields[key].value = row[key];
            });
        } else {
            fields.category.value = 'KARYAWAN';
            fields.payment_days.value = '0';
        }
        fields.credit_limit.value = money.format(row ? row.credit_limit : 0);
        updateRules();
        dialog.showModal();
    }

    function render(message = '') {
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        const rows = data.rows.filter(row => (!filter.value || filter.value === row.category) &&
            [row.code, row.name, row.npwp].some(value => value.toLocaleLowerCase('id-ID').includes(term)));
        body.replaceChildren();
        pager.slice(rows).forEach(row => {
            const tr = body.insertRow();
            const values = [row.code, row.name, categories[row.category], row.pkp_status, row.npwp,
                money.format(row.credit_limit), row.payment_days + ' hari', Number(row.credit_allowed) ? 'Ya' : 'Tidak',
                money.format(row.receivable_open)];
            values.forEach(value => { tr.insertCell().textContent = value || '—'; });
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'secondary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', 'Edit customer ' + row.code);
            edit.addEventListener('click', () => open(row));
            tr.insertCell().append(edit);
        });
        status.textContent = (message ? message + ' ' : '') + (rows.length
            ? rows.length + ' dari ' + data.rows.length + ' customer' : 'Tidak ada customer yang cocok.');
    }

    async function load(message) {
        if (!view.isConnected) return;
        data = null;
        pager.element.hidden = true;
        add.disabled = retry.hidden = true;
        body.replaceChildren();
        status.textContent = 'Memuat customer…';
        try {
            data = await request();
            if (!view.isConnected) return;
            add.disabled = false;
            render(message);
        } catch (failure) {
            status.textContent = failure.message;
            retry.hidden = false;
        }
    }

    const filterFromStart = () => {
        pager.reset();
        if (data) render();
    };
    search.addEventListener('input', filterFromStart);
    filter.addEventListener('change', filterFromStart);
    add.addEventListener('click', () => open(null));
    retry.addEventListener('click', () => load());
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    fields.category.addEventListener('change', updateRules);
    fields.pkp_status.addEventListener('change', updateRules);
    fields.member_code.addEventListener('change', () => {
        const member = data.members.find(row => row.code === fields.member_code.value);
        if (member) {
            fields.code.value = member.code;
            fields.name.value = member.name;
            fields.category.value = 'KARYAWAN';
        }
        updateRules();
    });
    fields.credit_limit.addEventListener('blur', () => {
        const amount = creditDecimal(fields.credit_limit.value);
        if (amount !== null) fields.credit_limit.value = money.format(amount);
    });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const credit = creditDecimal(fields.credit_limit.value);
        if (credit === null) {
            error.textContent = 'Masukkan limit kredit seperti Rp 1.000.000,50 (maksimal 12 digit dan dua desimal).';
            fields.credit_limit.focus();
            return;
        }
        const values = new FormData(form);
        values.set('category', fields.category.value);
        values.set('credit_allowed', fields.credit_allowed.value);
        values.set('credit_limit', credit);
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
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
