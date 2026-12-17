const renderMasterData = (() => {
    const categories = ['ASET', 'KEWAJIBAN', 'EKUITAS', 'PENDAPATAN', 'BEBAN'];
    const labels = {
        code: 'Kode COA', name: 'Nama akun', category: 'Kategori', subcategory: 'Subkategori',
        default_unit: 'Unit default', normal_side: 'Saldo normal', debit: 'Saldo awal D', credit: 'Saldo awal K'
    };
    const format = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });

    function node(tag, text = '', className = '') {
        const item = document.createElement(tag);
        item.textContent = text;
        item.className = className;
        return item;
    }

    function select(name, values, placeholder) {
        const control = node('select');
        control.name = name;
        if (placeholder) control.add(new Option(placeholder, ''));
        values.forEach(value => control.add(typeof value === 'string' ? new Option(value, value) : new Option(value.name, value.code)));
        return control;
    }

    async function coaRequest(form) {
        const response = await fetch('coa.php', form ? { method: 'POST', body: form } : { cache: 'no-store' });
        if (response.status === 401) {
            location.replace('login.php');
            throw new Error('Sesi berakhir.');
        }
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function editor(container, dataset, row, saved) {
        const dialog = node('dialog', '', 'coa-dialog');
        const heading = node('h2', row ? 'Edit akun COA' : 'Tambah akun COA');
        heading.id = 'coa-dialog-title';
        dialog.setAttribute('aria-labelledby', heading.id);
        const form = node('form');
        const fields = node('div', '', 'coa-form');
        const error = node('p');
        error.setAttribute('role', 'alert');
        Object.entries(labels).forEach(([key, label]) => {
            const wrapper = node('label', label);
            const choices = { category: categories, default_unit: dataset.units, normal_side: ['D', 'K'] }[key];
            const input = choices ? select(key, choices) : node('input');
            input.name = key;
            input.required = true;
            if (key === 'code') {
                input.pattern = '[0-9]{6}';
                input.inputMode = 'numeric';
                input.maxLength = 6;
                input.readOnly = Boolean(row);
            }
            if (key === 'name' || key === 'subcategory') input.maxLength = key === 'name' ? 160 : 120;
            const monetary = key === 'debit' || key === 'credit';
            if (monetary) {
                input.inputMode = 'decimal';
                input.maxLength = 15;
            }
            if (row || monetary) input.value = row ? row[key] : '0';
            wrapper.append(input);
            fields.append(wrapper);
        });
        const footer = node('div', '', 'coa-actions');
        const cancel = node('button', 'Batal', 'secondary');
        cancel.type = 'button';
        cancel.addEventListener('click', () => dialog.close());
        const save = node('button', 'Simpan', 'primary');
        save.type = 'submit';
        footer.append(cancel, save);
        form.append(fields, error, footer);
        dialog.append(heading, form);
        dialog.addEventListener('close', () => dialog.remove());
        form.addEventListener('submit', async event => {
            event.preventDefault();
            error.textContent = '';
            save.disabled = cancel.disabled = true;
            const values = new FormData(form);
            ['debit', 'credit'].forEach(key => values.set(key, values.get(key).trim().replace(',', '.')));
            values.set('year', String(dataset.year));
            values.set('version', row ? row.version : '');
            values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
            try {
                const result = await coaRequest(values);
                dialog.close();
                saved(result.message);
            } catch (failure) {
                error.textContent = failure.message;
            } finally {
                save.disabled = cancel.disabled = false;
            }
        });
        dialog.addEventListener('cancel', event => {
            if (save.disabled) event.preventDefault();
        });
        container.append(dialog);
        dialog.showModal();
    }

    function renderCoa(panel) {
        const status = node('p', '', 'coa-feedback');
        status.setAttribute('role', 'status');
        const content = node('div');
        let applyFilters;
        const pager = createMasterPager(() => applyFilters());
        panel.append(status, content, pager.element);
        let searchValue = '', categoryValue = '', unitValue = '';

        async function load(message) {
            if (!panel.isConnected) return;
            pager.element.hidden = true;
            status.textContent = 'Memuat COA…';
            try {
                const data = await coaRequest();
                if (!panel.isConnected) return;
                content.replaceChildren();
                status.textContent = message || '';
                const balanced = Number(data.totals.difference) === 0;
                const heading = node('div', '', 'coa-heading');
                heading.append(node('h2', 'COA dan Saldo Awal'), node('span', 'Draf ' + data.year, 'book-year'));
                const totals = node('div', '', 'coa-totals');
                [
                    ['Total debit', data.totals.debit], ['Total kredit', data.totals.credit],
                    [balanced ? 'Saldo seimbang' : 'Belum seimbang · Debit − Kredit', data.totals.difference]
                ].forEach(([label, amount], index) => {
                    const card = node('div', '', index === 2 && !balanced ? 'coa-imbalance' : '');
                    card.append(node('span', label), node('strong', 'Rp ' + format.format(amount)));
                    totals.append(card);
                });
                const controls = node('div', '', 'coa-toolbar');
                const search = node('input');
                search.type = 'search';
                search.placeholder = 'Cari kode atau nama akun';
                search.setAttribute('aria-label', search.placeholder);
                search.value = searchValue;
                const category = select('category', categories, 'Semua kategori');
                category.setAttribute('aria-label', 'Kategori');
                category.value = categoryValue;
                const unit = select('unit', data.units, 'Semua unit');
                unit.setAttribute('aria-label', 'Unit');
                unit.value = unitValue;
                const add = node('button', 'Tambah akun', 'primary');
                add.type = 'button';
                add.addEventListener('click', () => editor(panel, data, null, load));
                const download = node('a', 'Simpan ke Excel', 'secondary coa-download');
                download.href = 'coa.php?export=xlsx';
                download.setAttribute('download', '');
                download.title = 'Unduh seluruh akun dan saldo awal tahun buku aktif';
                controls.append(search, category, unit, download, add);
                const resultCount = node('p', '', 'muted coa-count');
                resultCount.setAttribute('role', 'status');
                const scroll = node('div', '', 'coa-scroll');
                scroll.tabIndex = 0;
                scroll.setAttribute('role', 'region');
                scroll.setAttribute('aria-label', 'Tabel COA');
                const table = node('table', '', 'coa-table');
                const header = table.createTHead().insertRow();
                [...Object.values(labels), 'Aksi'].forEach(label => {
                    const cell = node('th', label);
                    cell.scope = 'col';
                    header.append(cell);
                });
                const rows = table.createTBody();
                scroll.append(table);
                content.append(heading, totals, controls, resultCount, scroll);

                applyFilters = () => {
                    searchValue = search.value;
                    categoryValue = category.value;
                    unitValue = unit.value;
                    const term = searchValue.trim().toLocaleLowerCase('id-ID');
                    const visible = data.rows.filter(row =>
                        (!categoryValue || row.category === categoryValue) &&
                        (!unitValue || row.default_unit === unitValue) &&
                        (row.code.includes(term) || row.name.toLocaleLowerCase('id-ID').includes(term)));
                    rows.replaceChildren();
                    pager.slice(visible).forEach(row => {
                        const tr = rows.insertRow();
                        Object.keys(labels).forEach(key => {
                            const monetary = key === 'debit' || key === 'credit';
                            const value = monetary ? format.format(row[key]) : row[key];
                            tr.append(node('td', value, monetary ? 'coa-number' : ''));
                        });
                        const edit = node('button', 'Edit', 'secondary');
                        edit.type = 'button';
                        edit.setAttribute('aria-label', 'Edit akun ' + row.code);
                        edit.addEventListener('click', () => editor(panel, data, row, load));
                        tr.insertCell().append(edit);
                    });
                    resultCount.textContent = visible.length ? visible.length + ' dari ' + data.rows.length + ' akun' : 'Tidak ada akun yang cocok.';
                };

                const filterFromStart = () => {
                    pager.reset();
                    applyFilters();
                };
                search.addEventListener('input', filterFromStart);
                category.addEventListener('change', filterFromStart);
                unit.addEventListener('change', filterFromStart);
                applyFilters();
            } catch (failure) {
                if (!panel.isConnected) return;
                status.textContent = failure.message;
                const retry = node('button', 'Coba lagi', 'secondary');
                retry.addEventListener('click', () => load());
                content.replaceChildren(retry);
            }
        }
        load();
    }

    return (container, sections) => {
        const nav = node('nav', '', 'master-tabs');
        nav.setAttribute('aria-label', 'Bagian Master Data');
        const panel = node('section', '', 'module-panel');
        container.append(nav, panel);
        sections.forEach((section, index) => {
            const tab = node('button', section);
            tab.type = 'button';
            nav.append(tab);
            tab.addEventListener('click', () => {
                Array.from(nav.children).forEach(button => button.setAttribute('aria-pressed', String(button === tab)));
                panel.replaceChildren();
                if (['COA', 'Supplier', 'Anggota', 'Customer', 'Barang', 'Unit Usaha'].includes(section)) {
                    const view = node('div');
                    panel.append(view);
                    if (section === 'COA') renderCoa(view);
                    else if (section === 'Supplier') renderSuppliers(view);
                    else if (section === 'Anggota') renderMembers(view);
                    else if (section === 'Customer') renderCustomers(view);
                    else if (section === 'Unit Usaha') renderBusinessUnits(view);
                    else renderItems(view);
                } else {
                    panel.append(node('p', section + ' belum tersedia.', 'muted'));
                }
            });
            if (index === 0) tab.click();
        });
    };
})();
