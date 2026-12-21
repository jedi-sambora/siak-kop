(() => {
    const parentOrigin = new URL(location.href).origin;
    window.addEventListener('message', function connect(event) {
        if (event.source !== window.parent || event.origin !== parentOrigin
            || event.data?.type !== 'pos-coa-grid' || !event.ports[0]) return;
        window.removeEventListener('message', connect);
        const port = event.ports[0];
        try {
            createGrid(event.data.journal, event.data.accounts, port);
            port.postMessage({type: 'ready'});
        } catch (error) {
            console.error(error);
            port.postMessage({type: 'load-error'});
        }
    });

    function createGrid(journal, accounts, port) {
        const form = document.querySelector('[data-coa-editor]');
        const add = form.querySelector('[data-coa-add]');
        const close = form.querySelector('[data-coa-close]');
        const save = form.querySelector('[data-coa-save]');
        const error = form.querySelector('[role="alert"]');
        const rupiah = new Intl.NumberFormat('id-ID', {style: 'currency', currency: 'IDR', maximumFractionDigits: 0});
        const placeholder = () => '';
        let saving = false;

        function cents(decimal) {
            const [whole, fraction = ''] = (decimal || '0').split('.');
            return BigInt(whole + fraction.padEnd(2, '0'));
        }

        function money(total) {
            const fraction = total % 100n;
            return rupiah.format(total / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
        }

        function amount(row, side) {
            return row.lineNumber ? row[side] : parseIdrInput(row[side], 18);
        }

        function updateTotals(grid) {
            let debit = 0n;
            let credit = 0n;
            let edits = 0;
            let additions = 0;
            let deletions = 0;
            for (const row of grid.dataSource.data()) {
                if (row.removed) {
                    deletions++;
                    continue;
                }
                debit += cents(amount(row, 'debit'));
                credit += cents(amount(row, 'credit'));
                if (!row.lineNumber) additions++;
                else if (row.account !== row.original) edits++;
            }
            const footer = grid.wrapper[0].querySelector('.k-grid-footer');
            footer.querySelector('[data-total-debit]').textContent = money(debit);
            footer.querySelector('[data-total-credit]').textContent = money(credit);
            save.disabled = saving || edits + additions + deletions === 0;
            add.disabled = saving || edits + additions + deletions >= 100;
        }

        function drawRows(grid) {
            grid.items().each(function () {
                const row = grid.dataItem(this);
                const cells = this.cells;
                const select = document.createElement('select');
                select.setAttribute('aria-label', row.lineNumber ? 'Akun COA baris ' + row.lineNumber : 'Akun COA baru');
                select.required = true;
                select.add(new Option('Pilih akun', ''));
                accounts.forEach(account => select.add(new Option(account.code + ' — ' + account.name, account.code)));
                select.value = row.account;
                select.disabled = Boolean(row.removed);
                this.classList.toggle('pos-coa-removed', Boolean(row.removed));
                select.addEventListener('change', () => {
                    row.account = select.value;
                    updateTotals(grid);
                });
                cells[0].replaceChildren(select);
                for (const [index, side, label] of [[1, 'debit', 'Debit'], [2, 'credit', 'Kredit']]) {
                    if (row.lineNumber) {
                        cells[index].textContent = money(cents(row[side]));
                        continue;
                    }
                    const input = document.createElement('input');
                    input.inputMode = 'decimal';
                    input.value = row[side];
                    input.setAttribute('aria-label', label + ' tambahan (Rp)');
                    const checkAmount = () => input.setCustomValidity(!input.value || parseIdrInput(input.value, 18)
                        ? '' : 'Gunakan format nominal seperti 12.500,50.');
                    input.addEventListener('input', event => {
                        formatIdrInput(event, 18);
                        row[side] = input.value;
                        checkAmount();
                        updateTotals(grid);
                    });
                    checkAmount();
                    cells[index].replaceChildren(input);
                }
                if (row.lineNumber && !row.manualAddition) return;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'secondary';
                const updateRemoveButton = () => {
                    const label = row.removed ? 'Urungkan hapus' : 'Hapus';
                    remove.textContent = label;
                    remove.setAttribute('aria-label', label + ' baris COA ' + (row.lineNumber || 'baru'));
                };
                updateRemoveButton();
                remove.addEventListener('click', () => {
                    if (!row.lineNumber) {
                        grid.dataSource.remove(row);
                        add.focus();
                        return;
                    }
                    row.removed = !row.removed;
                    select.disabled = row.removed;
                    this.classList.toggle('pos-coa-removed', row.removed);
                    updateRemoveButton();
                    updateTotals(grid);
                });
                cells[3].replaceChildren(remove);
            });
            updateTotals(grid);
        }

        const host = window.jQuery('[data-coa-grid]');
        host.kendoGrid({
            height: 250,
            scrollable: true,
            dataSource: {
                data: journal.map(line => ({
                    lineNumber: Number(line.line_number), account: line.account_code, original: line.account_code,
                    debit: line.debit, credit: line.credit, manualAddition: Number(line.is_manual_addition) === 1,
                })),
            },
            columns: [
                {field: 'account', title: 'Akun COA', template: placeholder, footerTemplate: () => 'Jumlah'},
                {field: 'debit', title: 'Debit', width: 150, template: placeholder,
                    attributes: {class: 'pos-coa-amount'}, footerAttributes: {class: 'pos-coa-amount'},
                    footerTemplate: () => '<span data-total-debit aria-live="polite"></span>'},
                {field: 'credit', title: 'Kredit', width: 150, template: placeholder,
                    attributes: {class: 'pos-coa-amount'}, footerAttributes: {class: 'pos-coa-amount'},
                    footerTemplate: () => '<span data-total-credit aria-live="polite"></span>'},
                {title: 'Aksi', width: 124, template: placeholder},
            ],
            dataBound: event => drawRows(event.sender),
        });
        const grid = host.data('kendoGrid');
        function resizeGrid() {
            const controls = form.querySelector('.coa-actions');
            const available = document.documentElement.clientHeight - controls.offsetHeight - error.offsetHeight - 24;
            grid.wrapper.height(Math.max(150, available));
            grid.resize();
        }
        window.addEventListener('resize', resizeGrid);

        add.addEventListener('click', () => {
            const row = grid.dataSource.add({account: '', debit: '', credit: ''});
            grid.items().filter(function () { return grid.dataItem(this) === row; }).find('select').trigger('focus');
        });
        close.addEventListener('click', () => port.postMessage({type: 'close'}));
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && !saving) port.postMessage({type: 'close'});
            if (event.key === 'Enter' && event.target instanceof HTMLInputElement) {
                event.preventDefault();
                save.click();
            }
        });

        function setBusy(busy) {
            saving = busy;
            form.querySelectorAll('select, input, button').forEach(field => {
                field.disabled = busy || (field.matches('select') && field.closest('tr').classList.contains('pos-coa-removed'));
            });
            updateTotals(grid);
        }

        save.addEventListener('click', () => {
            if (save.disabled) return;
            const invalid = form.querySelector(':invalid');
            if (invalid) {
                invalid.reportValidity();
                return;
            }
            const rows = Array.from(grid.dataSource.data());
            const active = rows.filter(row => !row.removed);
            const changes = active.filter(row => row.lineNumber && row.account !== row.original).map(row => ({
                line_number: row.lineNumber, from: row.original, to: row.account,
            }));
            const additions = active.filter(row => !row.lineNumber).map(row => ({
                account: row.account, debit: amount(row, 'debit') || '0', credit: amount(row, 'credit') || '0',
            }));
            const deletions = rows.filter(row => row.removed).map(row => ({
                line_number: row.lineNumber, account: row.original, debit: row.debit, credit: row.credit,
            }));
            if (active.length < 2) {
                error.textContent = 'Jurnal penjualan harus memiliki minimal dua baris.';
            } else if (additions.some(row => (cents(row.debit) > 0n) === (cents(row.credit) > 0n))) {
                error.textContent = 'Isi salah satu nominal debit atau kredit pada setiap baris baru.';
            } else if (active.reduce((sum, row) => sum + cents(amount(row, 'debit')) - cents(amount(row, 'credit')), 0n) !== 0n) {
                error.textContent = 'Total debit jurnal harus sama dengan total kredit.';
            } else if (changes.length + additions.length + deletions.length > 100) {
                error.textContent = 'Maksimal 100 perubahan per penyimpanan.';
            } else {
                error.textContent = '';
                setBusy(true);
                port.postMessage({type: 'save', changes, additions, deletions});
            }
            resizeGrid();
        });
        port.onmessage = event => {
            if (event.data.type === 'save-error') {
                error.textContent = event.data.message;
                setBusy(false);
            }
            resizeGrid();
        };
    }
})();
