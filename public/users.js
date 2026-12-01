function renderUsers(view) {
    view.innerHTML = `
        <div class="coa-toolbar">
            <input type="search" placeholder="Cari nama atau username" aria-label="Cari pengguna">
            <button type="button" class="primary" data-add disabled>Tambah pengguna</button>
        </div>
        <p class="muted coa-count" role="status"></p>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Daftar pengguna">
            <table class="coa-table">
                <thead><tr><th scope="col">Username</th><th scope="col">Nama lengkap</th><th scope="col">Status</th>
                    <th scope="col">Hak akses</th><th scope="col">Aksi</th></tr></thead>
                <tbody></tbody>
            </table>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog user-dialog" aria-labelledby="user-editor-title">
            <h2 id="user-editor-title"></h2>
            <form autocomplete="off">
                <div class="user-dialog-content">
                    <div class="coa-form">
                        <label>Username<input name="username" maxlength="64" minlength="3" required></label>
                        <label>Nama lengkap<input name="name" maxlength="120" required></label>
                        <label>Kata sandi baru
                            <input type="password" name="password" minlength="6" maxlength="72"
                                pattern="(?=.*[A-Za-z])(?=.*[0-9]).{6,}" autocomplete="new-password"
                                aria-describedby="user-password-rules">
                            <small id="user-password-rules" class="muted">Minimal 6 karakter, dengan huruf dan angka.</small>
                        </label>
                        <label>Status akun<select name="active"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></label>
                    </div>
                    <fieldset class="user-access">
                        <legend>Hak akses per fitur</legend>
                        <p class="muted" data-self hidden>Status dan hak akses akun sendiri hanya bisa diubah oleh pengelola lain.</p>
                        <div class="user-access-grid" data-features></div>
                    </fieldset>
                </div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary">Batal</button>
                    <button type="submit" class="primary">Simpan</button>
                </div>
            </form>
        </dialog>
        <dialog class="k-widget k-window k-dialog kendo-confirm user-delete-confirm" role="alertdialog"
            aria-labelledby="user-delete-title" aria-describedby="user-delete-message">
            <form method="dialog">
                <div class="k-window-titlebar k-dialog-titlebar">
                    <h2 class="k-window-title k-dialog-title" id="user-delete-title">Hapus akun pengguna</h2>
                </div>
                <p class="k-window-content k-dialog-content" id="user-delete-message"></p>
                <div class="k-dialog-buttongroup k-actions k-hstack k-justify-content-end">
                    <button class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base"
                        type="submit" value="cancel" autofocus>Batal</button>
                    <button class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-primary"
                        type="submit" value="delete">Hapus</button>
                </div>
            </form>
        </dialog>`;
    const select = selector => view.querySelector(selector);
    const search = select('input[type="search"]');
    const add = select('[data-add]');
    const retry = select('[data-retry]');
    const status = select('[role="status"]');
    const body = select('tbody');
    const features = select('[data-features]');
    const dialog = select('.user-dialog');
    const form = dialog.querySelector('form');
    const confirmation = select('.user-delete-confirm');
    const fields = form.elements;
    const save = form.querySelector('[type="submit"]');
    const cancel = form.querySelector('[type="button"]');
    const error = select('[role="alert"]');
    let data;
    let editing;
    let pendingRemoval;

    async function request(values) {
        const response = await fetch('users.php', values ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    async function remove(user, button) {
        const values = new FormData();
        values.set('action', 'delete');
        values.set('id', String(user.id));
        values.set('revision', String(user.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        button.disabled = true;
        try {
            const result = await request(values);
            await load(result.message);
        } catch (failure) {
            status.textContent = failure.message;
        } finally {
            button.disabled = false;
        }
    }

    function confirmRemoval(user, button) {
        select('#user-delete-message').textContent = 'Hapus akun ' + user.username + '? Pengguna tidak akan bisa masuk lagi.';
        pendingRemoval = { user, button };
        confirmation.showModal();
    }

    confirmation.addEventListener('cancel', () => { pendingRemoval = null; });
    confirmation.addEventListener('submit', event => {
        event.preventDefault();
        const removal = pendingRemoval;
        pendingRemoval = null;
        confirmation.close();
        if (removal && event.submitter?.value === 'delete') remove(removal.user, removal.button);
    });

    function open(user) {
        editing = user;
        form.reset();
        error.textContent = '';
        select('#user-editor-title').textContent = user ? 'Edit pengguna' : 'Tambah pengguna';
        const self = Boolean(user && String(user.id) === String(data.actor));
        select('[data-self]').hidden = !self;
        fields.username.value = user ? user.username : '';
        fields.name.value = user ? user.name : '';
        fields.active.value = user ? String(user.active) : '1';
        fields.active.disabled = self;
        fields.password.required = !user;
        fields.password.placeholder = user ? 'Kosongkan jika tidak diganti' : '';
        features.replaceChildren();
        data.features.forEach(feature => {
            const label = document.createElement('label');
            const checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.name = 'features[]';
            checkbox.value = feature.code;
            checkbox.checked = Boolean(user && user.access[feature.code]);
            checkbox.disabled = self;
            label.append(checkbox, feature.label);
            features.append(label);
        });
        dialog.showModal();
    }

    function render(message = '') {
        if (!data) return;
        const term = search.value.trim().toLocaleLowerCase('id-ID');
        const users = data.users.filter(user => [user.username, user.name].some(value =>
            value.toLocaleLowerCase('id-ID').includes(term)));
        body.replaceChildren();
        users.forEach(user => {
            const row = body.insertRow();
            const rights = data.features.filter(feature => user.access[feature.code]).map(feature => feature.label);
            [user.username, user.name, Number(user.active) ? 'Aktif' : 'Nonaktif', rights.join(', ') || '—']
                .forEach(value => { row.insertCell().textContent = value; });
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'secondary';
            button.textContent = 'Edit';
            button.setAttribute('aria-label', 'Edit pengguna ' + user.username);
            button.addEventListener('click', () => open(user));
            const actions = row.insertCell();
            const actionGroup = document.createElement('div');
            actionGroup.className = 'user-row-actions';
            actionGroup.append(button);
            if (String(user.id) !== String(data.actor)) {
                const removeButton = document.createElement('button');
                removeButton.type = 'button';
                removeButton.className = 'secondary user-delete';
                removeButton.textContent = 'Hapus';
                removeButton.setAttribute('aria-label', 'Hapus pengguna ' + user.username);
                removeButton.addEventListener('click', () => confirmRemoval(user, removeButton));
                actionGroup.append(removeButton);
            }
            actions.append(actionGroup);
        });
        status.textContent = (message ? message + ' ' : '') + (users.length
            ? users.length + ' dari ' + data.users.length + ' pengguna' : 'Tidak ada pengguna yang cocok.');
    }

    async function load(message) {
        if (!view.isConnected) return;
        data = null;
        add.disabled = retry.hidden = true;
        body.replaceChildren();
        status.textContent = 'Memuat pengguna…';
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

    search.addEventListener('input', () => render());
    add.addEventListener('click', () => open(null));
    retry.addEventListener('click', () => load());
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        const values = new FormData(form);
        values.set('id', editing ? String(editing.id) : '');
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('active', fields.active.value);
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
