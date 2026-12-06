function renderSuppliers(view) {
    view.innerHTML = `
        <div class="coa-heading"><h2>Master Supplier</h2></div>
        <p class="muted">Data pemasok dan termin pembayaran Unit Toko.</p>
        <div class="coa-toolbar">
            <input type="search" placeholder="Cari kode, nama, atau NPWP" aria-label="Cari supplier">
            <select aria-label="Status PKP"><option value="">Semua status PKP</option><option>PKP</option><option>NON-PKP</option></select>
            <button type="button" class="primary" data-add disabled>Tambah supplier</button>
        </div>
        <p class="muted coa-count" role="status"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Tabel supplier">
            <table class="coa-table">
                <thead><tr><th scope="col">Kode</th><th scope="col">Nama supplier</th><th scope="col">NPWP</th>
                    <th scope="col">Status PKP</th><th scope="col">Tarif PPN</th><th scope="col">Termin</th>
                    <th scope="col">Alamat / kota</th><th scope="col">PIC / kontak</th><th scope="col">Hutang terbuka</th><th scope="col">Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog" aria-labelledby="supplier-dialog-title">
            <h2 id="supplier-dialog-title"></h2>
            <form>
                <div class="coa-form">
                    <label>Kode supplier<input name="code" maxlength="24" required></label>
                    <label>Nama supplier<input name="name" maxlength="160" required></label>
                    <label>Status PKP<select name="pkp_status"><option>NON-PKP</option><option>PKP</option></select></label>
                    <label>Tarif PPN<input name="ppn_preview" readonly></label>
                    <label>NPWP<input name="npwp" maxlength="32"></label>
                    <label>Termin (hari)<input type="number" name="payment_days" min="0" max="3650" step="1" required></label>
                    <label>Alamat / kota<input name="address" maxlength="240"></label>
                    <label>PIC / kontak<input name="contact" maxlength="160"></label>
                </div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary">Batal</button><button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>`;
    const search = view.querySelector('input[type="search"]');
    const filter = view.querySelector('.coa-toolbar select');
    const add = view.querySelector('[data-add]');
    const retry = view.querySelector('[data-retry]');
    const status = view.querySelector('[role="status"]');
    const tbody = view.querySelector('tbody');
    const pager = createMasterPager(render);
    view.querySelector('.coa-scroll').after(pager.element);
    const dialog = view.querySelector('dialog');
    const form = dialog.querySelector('form');
    const error = form.querySelector('[role="alert"]');
    const save = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[type="button"]');
    const fields = ['code', 'name', 'npwp', 'pkp_status', 'payment_days', 'address', 'contact'];
    const percent = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 6 });
    const currency = new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 2 });
    let data;
    let editing;

    async function request(values) {
        const response = await fetch('suppliers.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function showRate() {
        const pkp = form.elements.pkp_status.value === 'PKP';
        form.elements.ppn_preview.value = percent.format(pkp ? data.ppn_percent : 0) + '%';
        form.elements.npwp.required = pkp;
    }

    function open(row) {
        editing = row;
        form.reset();
        error.textContent = '';
        dialog.querySelector('h2').textContent = row ? 'Edit supplier' : 'Tambah supplier';
        form.elements.code.readOnly = Boolean(row);
        if (row) fields.forEach(field => { form.elements[field].value = row[field]; });
        else form.elements.payment_days.value = 0;
        showRate();
        dialog.showModal();
    }

    function render(message) {
        if (!data) return;
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        const rows = data.rows.filter(row => (!filter.value || row.pkp_status === filter.value) &&
            [row.code, row.name, row.npwp].some(value => value.toLocaleLowerCase('id-ID').includes(term)));
        tbody.replaceChildren();
        pager.slice(rows).forEach(row => {
            const tr = tbody.insertRow();
            const values = [row.code, row.name, row.npwp, row.pkp_status, percent.format(row.ppn_percent) + '%',
                row.payment_days + ' hari', row.address, row.contact, currency.format(row.payable_open)];
            values.forEach(value => { tr.insertCell().textContent = value || '—'; });
            const edit = document.createElement('button');
            edit.className = 'secondary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', 'Edit supplier ' + row.code);
            edit.addEventListener('click', () => open(row));
            tr.insertCell().append(edit);
        });
        status.textContent = (message ? message + ' ' : '') + (rows.length
            ? rows.length + ' dari ' + data.rows.length + ' supplier'
            : 'Tidak ada supplier yang cocok.');
    }

    async function load(message) {
        if (!view.isConnected) return;
        data = null;
        pager.element.hidden = true;
        status.textContent = 'Memuat supplier…';
        tbody.replaceChildren();
        add.disabled = retry.hidden = true;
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
        render();
    };
    search.addEventListener('input', filterFromStart);
    filter.addEventListener('change', filterFromStart);
    retry.addEventListener('click', () => load());
    add.addEventListener('click', () => open(null));
    cancel.addEventListener('click', () => dialog.close());
    form.elements.pkp_status.addEventListener('change', showRate);
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const values = new FormData(form);
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        values.set('revision', editing ? String(editing.revision) : '');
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
