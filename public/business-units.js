function renderBusinessUnits(view) {
    view.innerHTML = `
        <div class="coa-heading"><h2>Unit Usaha</h2><button type="button" class="secondary" data-add disabled>Tambah unit usaha</button></div>
        <p role="status" class="muted"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Daftar unit usaha">
            <table class="coa-table item-table"><thead><tr>
                <th scope="col">Kode</th><th scope="col">Nama unit usaha</th><th scope="col">Aksi</th>
            </tr></thead><tbody></tbody></table>
        </div>
        <dialog class="coa-dialog" aria-labelledby="business-unit-title">
            <h2 id="business-unit-title"></h2>
            <form>
                <div class="coa-form">
                    <label>Kode unit<input name="code" maxlength="24" required></label>
                    <label>Nama unit usaha<input name="name" maxlength="80" required></label>
                </div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-close>Batal</button>
                    <button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>`;
    const add = view.querySelector('[data-add]');
    const status = view.querySelector('[role="status"]');
    const rows = view.querySelector('tbody');
    const dialog = view.querySelector('dialog');
    const form = dialog.querySelector('form');
    const close = form.querySelector('[data-close]');
    const save = form.querySelector('[type="submit"]');
    const alert = form.querySelector('[role="alert"]');
    let editing;

    async function request(values) {
        const response = await fetch('business-units.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function open(unit) {
        editing = unit;
        alert.textContent = '';
        dialog.querySelector('h2').textContent = unit ? 'Edit unit usaha' : 'Tambah unit usaha';
        form.elements.code.value = unit?.code || '';
        form.elements.code.readOnly = Boolean(unit);
        form.elements.name.value = unit?.name || '';
        dialog.showModal();
    }

    async function load(message = '') {
        status.textContent = 'Memuat unit usaha…';
        try {
            const result = await request();
            rows.replaceChildren();
            result.units.forEach(unit => {
                const row = rows.insertRow();
                row.insertCell().textContent = unit.code;
                row.insertCell().textContent = unit.name;
                const edit = document.createElement('button');
                edit.type = 'button';
                edit.className = 'secondary';
                edit.textContent = 'Edit';
                edit.setAttribute('aria-label', 'Edit ' + unit.name);
                edit.addEventListener('click', () => open(unit));
                row.insertCell().append(edit);
            });
            status.textContent = message;
            add.disabled = false;
        } catch (error) {
            status.textContent = error.message;
        }
    }

    add.addEventListener('click', () => open(null));
    close.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (save.disabled) return;
        const values = new FormData(form);
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        save.disabled = close.disabled = true;
        alert.textContent = '';
        try {
            const result = await request(values);
            dialog.close();
            await load(result.message);
        } catch (error) {
            alert.textContent = error.message;
        } finally {
            save.disabled = close.disabled = false;
        }
    });
    load();
}
