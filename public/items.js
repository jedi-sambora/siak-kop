function renderItems(view) {
    view.innerHTML = `
        <div class="coa-heading">
            <h2>Master Barang</h2>
            <button type="button" class="secondary" data-mode>Kelola Satuan</button>
        </div>
        <div class="coa-toolbar">
            <input type="search" aria-label="Cari barang" placeholder="Cari SKU atau nama barang">
            <select aria-label="Status barang">
                <option value="">Semua status</option><option value="1">Aktif</option><option value="0">Nonaktif</option>
            </select>
            <button type="button" class="primary" data-add disabled>Tambah barang</button>
        </div>
        <p class="muted coa-count" role="status"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Daftar barang">
            <table class="coa-table item-table">
                <thead><tr></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog" aria-labelledby="item-editor-title">
            <h2 id="item-editor-title"></h2>
            <form>
                <div class="coa-form"></div>
                <p data-hpp-option hidden><label><input type="checkbox" name="update_sales_hpp" value="1">
                    Terapkan juga ke HPP penjualan tahun buku aktif</label></p>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary">Batal</button><button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>`;
    const select = selector => view.querySelector(selector);
    const search = select('input[type="search"]');
    const filter = select('.coa-toolbar select');
    const mode = select('[data-mode]');
    const add = select('[data-add]');
    const retry = select('[data-retry]');
    const status = select('[role="status"]');
    const header = select('thead tr');
    const grid = select('.coa-scroll');
    const body = select('tbody');
    const pager = createMasterPager(render);
    grid.after(pager.element);
    const dialog = select('dialog');
    const form = dialog.querySelector('form');
    const fields = form.elements;
    const save = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[type="button"]');
    const error = select('[role="alert"]');
    const priceFields = ['sale_price', 'unit_cost'];
    const priceFormat = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 2});
    const hppFormat = new Intl.NumberFormat('id-ID', {maximumFractionDigits: 0});
    let data;
    let editing;
    let unitMode = false;

    async function request(values) {
        const response = await fetch('items.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function open(item) {
        editing = item;
        error.textContent = '';
        const updateSales = !unitMode && Boolean(item) && data.can_update_sales_hpp;
        select('[data-hpp-option]').hidden = !updateSales;
        fields.update_sales_hpp.disabled = !updateSales;
        fields.update_sales_hpp.checked = false;
        select('.coa-form').innerHTML = unitMode ? `
            <label>Kode satuan<input name="code" maxlength="32" required></label>
            <label>Nama satuan<input name="name" maxlength="80" required></label>` : `
            <label>Kode / SKU<input name="sku" maxlength="40" required></label>
            <label>Nama barang<input name="name" maxlength="160" required></label>
            <label>Kode satuan<select name="unit" required><option value="">Pilih satuan</option></select></label>
            <label>Harga jual sebelum PPN (Rp)<input name="sale_price" inputmode="decimal" placeholder="Contoh 12.500,50"></label>
            <label>HPP per satuan (Rp)<input name="unit_cost" inputmode="decimal" placeholder="Contoh 10.000"></label>
            <label>Status<select name="active"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label>`;
        const keys = unitMode ? ['code', 'name'] : ['sku', 'name', 'unit', 'active'];
        if (!unitMode) data.units.forEach(unit => fields.unit.add(new Option(unit.code + ' — ' + unit.name, unit.code)));
        fields[keys[0]].readOnly = Boolean(item);
        if (item) keys.forEach(key => { fields[key].value = item[key]; });
        if (!unitMode) priceFields.forEach(key => {
            const input = fields[key];
            input.value = item?.[key] == null ? '' : (key === 'unit_cost' ? hppFormat : priceFormat).format(item[key]);
            input.addEventListener('input', event => formatIdrInput(event, 9));
        });
        select('#item-editor-title').textContent = (item ? 'Edit ' : 'Tambah ') + (unitMode ? 'satuan' : 'barang');
        dialog.showModal();
    }

    function render(message = '') {
        if (!data) return;
        const rows = unitMode ? data.units : data.rows;
        const noun = unitMode ? 'satuan' : 'barang';
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        const visible = rows.filter(item => (unitMode || filter.value === '' || String(item.active) === filter.value)
            && [unitMode ? item.code : item.sku, item.name].some(value => value.toLocaleLowerCase('id-ID').includes(term)));
        const labels = unitMode ? ['Kode satuan', 'Nama satuan', 'Aksi']
            : ['Kode / SKU', 'Nama barang', 'Satuan', 'Harga jual (Rp)', 'HPP (Rp)', 'Status', 'Aksi'];
        header.replaceChildren();
        labels.forEach(label => {
            const cell = document.createElement('th');
            cell.scope = 'col';
            cell.textContent = label;
            header.append(cell);
        });
        body.replaceChildren();
        pager.slice(visible).forEach(item => {
            const row = body.insertRow();
            const values = unitMode ? [item.code, item.name] :
                [item.sku, item.name, item.unit + ' — ' + item.unit_name,
                    ...priceFields.map(key => item[key] == null ? '—' : (key === 'unit_cost' ? hppFormat : priceFormat).format(item[key])), Number(item.active) ? 'Aktif' : 'Nonaktif'];
            values.forEach(value => { row.insertCell().textContent = value; });
            const edit = document.createElement('button');
            edit.type = 'button';
            edit.className = 'secondary';
            edit.textContent = 'Edit';
            edit.setAttribute('aria-label', 'Edit ' + noun + ' ' + (unitMode ? item.code : item.sku));
            edit.addEventListener('click', () => open(item));
            const actions = row.insertCell();
            actions.append(edit);
            if (!unitMode && Number(item.can_delete)) {
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'secondary';
                remove.textContent = 'Hapus';
                remove.setAttribute('aria-label', 'Hapus barang ' + item.sku);
                remove.addEventListener('click', async () => {
                    if (!window.confirm('Hapus barang ' + item.sku + ' — ' + item.name + '?')) return;
                    remove.disabled = edit.disabled = true;
                    const values = new FormData();
                    values.set('action', 'delete');
                    values.set('sku', item.sku);
                    values.set('revision', String(item.revision));
                    values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
                    try {
                        const result = await request(values);
                        await load(result.message);
                    } catch (failure) {
                        await load(failure.message);
                    }
                });
                actions.append(' ', remove);
            }
        });
        const count = visible.length ? visible.length + ' dari ' + rows.length + ' ' + noun :
            (rows.length ? 'Tidak ada ' + noun + ' yang cocok.' : 'Belum ada ' + noun + '.');
        status.textContent = (message ? message + ' ' : '') + count;
    }

    async function load(message) {
        if (!view.isConnected) return;
        data = null;
        pager.element.hidden = true;
        mode.disabled = add.disabled = retry.hidden = true;
        body.replaceChildren();
        status.textContent = unitMode ? 'Memuat satuan…' : 'Memuat barang…';
        try {
            const result = await request();
            if (!view.isConnected) return;
            data = result;
            mode.disabled = add.disabled = false;
            render(message);
        } catch (failure) {
            if (!view.isConnected) return;
            status.textContent = failure.message;
            retry.hidden = false;
        }
    }

    const filterFromStart = () => {
        pager.reset();
        render();
    };
    mode.addEventListener('click', () => {
        unitMode = !unitMode;
        select('.coa-heading h2').textContent = unitMode ? 'Master Satuan' : 'Master Barang';
        mode.textContent = unitMode ? 'Kembali ke Barang' : 'Kelola Satuan';
        add.textContent = unitMode ? 'Tambah satuan' : 'Tambah barang';
        search.value = '';
        search.placeholder = unitMode ? 'Cari kode atau nama satuan' : 'Cari SKU atau nama barang';
        search.setAttribute('aria-label', unitMode ? 'Cari satuan' : 'Cari barang');
        grid.setAttribute('aria-label', unitMode ? 'Daftar satuan' : 'Daftar barang');
        filter.hidden = unitMode;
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
        values.set('resource', unitMode ? 'unit' : 'item');
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        error.textContent = '';
        if (!unitMode) {
            for (const key of priceFields) {
                const raw = fields[key].value.trim();
                const decimal = parseIdrInput(raw, 9);
                if (raw && (!decimal || (key === 'sale_price' && Number(decimal) <= 0))) {
                    error.textContent = key === 'sale_price' ? 'Isi harga jual lebih dari nol dengan format rupiah.' : 'Isi HPP dengan format rupiah.';
                    fields[key].focus();
                    return;
                }
                values.set(key, decimal);
            }
        }
        save.disabled = cancel.disabled = true;
        try {
            const result = await request(values);
            dialog.close();
            await load(result.message);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            save.disabled = cancel.disabled = false;
        }
    });
    load();
}
