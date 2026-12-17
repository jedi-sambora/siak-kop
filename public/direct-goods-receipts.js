function renderDirectGoodsReceipts(view) {
    const panel = document.createElement('section');
    panel.innerHTML = `
        <div class="coa-heading"><h2>Penerimaan Barang Tanpa PO</h2><div class="coa-actions">
            <a class="secondary coa-download" href="#pembelian">Daftar PO</a>
            <button type="button" class="primary" data-create disabled>Buat BAPB</button>
        </div></div>
        <p class="muted" role="status"></p>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <div class="coa-scroll" tabindex="0" role="region" aria-label="Riwayat penerimaan tanpa PO">
            <table class="coa-table po-receipt-lines"><thead><tr>
                <th scope="col">No. BAPB</th><th scope="col">Tanggal</th><th scope="col">Supplier</th>
                <th scope="col">Unit usaha</th><th scope="col">No. surat jalan</th><th scope="col">DPP</th><th scope="col">Aksi</th>
            </tr></thead><tbody data-receipts></tbody></table>
        </div>
        <nav class="master-pager" aria-label="Halaman riwayat penerimaan">
            <button type="button" class="secondary" data-prev disabled>Sebelumnya</button>
            <span data-page></span>
            <button type="button" class="secondary" data-next disabled>Berikutnya</button>
        </nav>
        <dialog class="coa-dialog po-dialog" data-editor aria-labelledby="direct-receipt-editor">
            <h2 id="direct-receipt-editor">Buat BAPB Tanpa PO</h2>
            <form>
                <div class="coa-form">
                    <label>Tanggal penerimaan<input type="date" name="receipt_date" required></label>
                    <label>Supplier<select name="supplier_code" required></select></label>
                    <label>Unit usaha<select name="unit" required></select></label>
                    <label>No. surat jalan (opsional)<input name="delivery_note" maxlength="80"></label>
                </div>
                <button type="button" class="secondary" data-add-line>Tambah baris barang</button>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian barang diterima">
                    <table class="coa-table po-lines"><thead><tr>
                        <th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Qty terima</th>
                        <th scope="col">Harga satuan sebelum PPN</th><th scope="col">DPP</th><th scope="col">Aksi</th>
                    </tr></thead><tbody data-lines></tbody></table>
                </div>
                <p>Total DPP <strong data-total></strong></p>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-close>Tutup</button>
                    <button type="submit" class="primary">Simpan penerimaan</button>
                </div>
            </form>
        </dialog>
        <dialog class="coa-dialog po-dialog" data-detail aria-labelledby="direct-receipt-detail">
            <h2 id="direct-receipt-detail"></h2>
            <p data-summary></p>
            <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian BAPB">
                <table class="coa-table po-receipt-lines"><thead><tr>
                    <th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Qty terima</th>
                    <th scope="col">Harga satuan</th><th scope="col">DPP</th>
                </tr></thead><tbody data-detail-lines></tbody></table>
            </div>
            <h3>Jurnal penerimaan</h3>
            <div class="coa-scroll" tabindex="0" role="region" aria-label="Jurnal penerimaan">
                <table class="coa-table po-receipt-lines"><thead><tr>
                    <th scope="col">Akun</th><th scope="col">Debit</th><th scope="col">Kredit</th>
                </tr></thead><tbody data-journal></tbody></table>
            </div>
            <form class="coa-actions" method="dialog"><button type="submit" class="secondary">Tutup</button></form>
        </dialog>`;
    view.replaceChildren(panel);

    const select = selector => panel.querySelector(selector);
    const feedback = select('[role="status"]');
    const create = select('[data-create]');
    const retry = select('[data-retry]');
    const previous = select('[data-prev]');
    const next = select('[data-next]');
    const receipts = select('[data-receipts]');
    const editor = select('[data-editor]');
    const form = editor.querySelector('form');
    const lines = select('[data-lines]');
    const addLine = select('[data-add-line]');
    const save = form.querySelector('[type="submit"]');
    const close = select('[data-close]');
    const error = form.querySelector('[role="alert"]');
    const detail = select('[data-detail]');
    let data;
    let items;
    let requestedPage = 1;
    let historyRequest = 0;
    let requestKey;
    let pendingValues;

    const money = cents => 'Rp ' + (cents / 100n).toLocaleString('id-ID') + ',' + String(cents % 100n).padStart(2, '0');
    function scaled(value, digits) {
        const [whole, fraction = ''] = String(value || '0').split('.');
        return BigInt(whole + fraction.padEnd(digits, '0'));
    }
    const currency = value => money(scaled(value, 2));
    const quantity = value => /^[0-9]{1,6}(?:,[0-9]{1,3})?$/.test(value) ? value.replace(',', '.') : '';

    async function request(params = {}, values) {
        const query = new URLSearchParams(params);
        const response = await fetch('direct-goods-receipts.php?' + query, values
            ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    function appendCells(body, values) {
        const row = body.insertRow();
        values.forEach(value => { row.insertCell().textContent = value; });
        return row;
    }

    async function openDetail(number, button) {
        button.disabled = true;
        try {
            const receipt = await request({ number });
            if (!panel.isConnected || detail.open || editor.open) return;
            select('#direct-receipt-detail').textContent = receipt.document_number;
            select('[data-summary]').textContent = [
                receipt.receipt_date, receipt.supplier_name, receipt.unit_name || 'Unit belum ditentukan',
                'No. surat jalan ' + (receipt.delivery_note || '—'), 'DPP ' + currency(receipt.dpp)
            ].join(' · ');
            const detailLines = select('[data-detail-lines]');
            detailLines.replaceChildren();
            receipt.lines.forEach(line => appendCells(detailLines, [line.sku + ' — ' + line.item_name, line.unit_code,
                line.quantity.replace('.', ','), currency(line.unit_price), currency(line.dpp)]));
            const journal = select('[data-journal]');
            journal.replaceChildren();
            receipt.journal.forEach(line => appendCells(journal, [line.account_code + ' — ' + line.account_name,
                currency(line.debit), currency(line.credit)]));
            detail.showModal();
        } catch (failure) {
            feedback.textContent = failure.message;
        } finally {
            button.disabled = false;
        }
    }

    async function load(page = 1, message = '') {
        const currentRequest = ++historyRequest;
        requestedPage = page;
        previous.disabled = next.disabled = retry.hidden = true;
        feedback.textContent = message || 'Memuat riwayat penerimaan…';
        try {
            const result = await request(data ? { page, list_only: 1 } : { page });
            if (!panel.isConnected || currentRequest !== historyRequest) return;
            data = { ...data, ...result };
            if (!items) items = new Map(data.items.map(item => [item.sku, item]));
            create.disabled = !data.suppliers.length || !items.size || !data.units.length;
            receipts.replaceChildren();
            data.receipts.forEach(receipt => {
                const row = appendCells(receipts, [receipt.document_number, receipt.receipt_date, receipt.supplier_name,
                    receipt.unit_name || '—', receipt.delivery_note || '—', currency(receipt.dpp)]);
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'secondary';
                button.textContent = 'Lihat BAPB';
                button.setAttribute('aria-label', 'Lihat ' + receipt.document_number);
                button.addEventListener('click', () => openDetail(receipt.document_number, button));
                row.insertCell().append(button, journalPreviewButton('pembelian', receipt.document_number, [receipt.journal_id]));
            });
            select('[data-page]').textContent = 'Halaman ' + data.page + ' dari ' + data.pages;
            previous.disabled = data.page === 1;
            next.disabled = data.page === data.pages;
            const history = data.total ? data.total + ' penerimaan tanpa PO.' : 'Belum ada penerimaan tanpa PO.';
            const missing = [];
            if (!data.suppliers.length) missing.push('supplier');
            if (!items.size) missing.push('barang aktif');
            if (!data.units.length) missing.push('unit usaha');
            const prerequisite = missing.length ? ' Lengkapi Master Data untuk ' + missing.join(', ') + '.' : '';
            feedback.textContent = (message || history) + prerequisite;
        } catch (failure) {
            if (!panel.isConnected || currentRequest !== historyRequest) return;
            feedback.textContent = (message ? message + ' ' : '') + failure.message;
            retry.hidden = false;
        }
    }

    function updateTotals() {
        let total = 0n;
        for (const row of lines.rows) {
            const qty = quantity(row.querySelector('[data-quantity]').value);
            const price = parseIdrInput(row.querySelector('[data-price]').value, 9);
            const subtotal = (scaled(qty, 3) * scaled(price, 2) + 500n) / 1000n;
            row.querySelector('[data-subtotal]').textContent = money(subtotal);
            total += subtotal;
        }
        select('[data-total]').textContent = money(total);
        addLine.disabled = lines.rows.length >= Math.min(100, items.size);
        save.disabled = !lines.rows.length;
    }

    function addItem() {
        const row = lines.insertRow();
        row.innerHTML = `
            <td><select aria-label="Barang" data-sku required></select></td><td data-unit>—</td>
            <td><input aria-label="Qty terima" inputmode="decimal" placeholder="1,250" maxlength="10" data-quantity required></td>
            <td><input aria-label="Harga satuan dalam rupiah" inputmode="decimal" placeholder="12.500,50" data-price required></td>
            <td class="coa-number" data-subtotal></td>
            <td><button type="button" class="secondary">Hapus baris</button></td>`;
        const item = row.querySelector('select');
        item.add(new Option('Pilih barang', ''));
        items.forEach(entry => item.add(new Option(entry.sku + ' — ' + entry.item_name, entry.sku)));
        item.addEventListener('change', () => {
            row.querySelector('[data-unit]').textContent = items.get(item.value)?.unit_code || '—';
        });
        row.querySelector('[data-price]').addEventListener('input', event => formatIdrInput(event, 9));
        row.querySelector('button').addEventListener('click', () => { row.remove(); updateTotals(); });
        updateTotals();
    }

    create.addEventListener('click', () => {
        form.reset();
        form.elements.receipt_date.value = form.elements.receipt_date.max = data.today;
        const supplier = form.elements.supplier_code;
        supplier.replaceChildren(new Option('Pilih supplier', ''),
            ...data.suppliers.map(entry => new Option(entry.code + ' — ' + entry.name, entry.code)));
        form.elements.unit.replaceChildren(new Option('Pilih unit', ''),
            ...data.units.map(unit => new Option(unit.name, unit.code)));
        requestKey = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        pendingValues = null;
        lines.replaceChildren();
        addItem();
        error.textContent = '';
        editor.showModal();
    });
    previous.addEventListener('click', () => load(data.page - 1));
    next.addEventListener('click', () => load(data.page + 1));
    retry.addEventListener('click', () => load(requestedPage));
    addLine.addEventListener('click', addItem);
    form.addEventListener('input', updateTotals);
    close.addEventListener('click', () => editor.close());
    editor.addEventListener('cancel', event => { if (close.disabled) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (close.disabled) return;
        if (!pendingValues) {
            const details = Array.from(lines.rows, row => ({
                sku: row.querySelector('[data-sku]').value,
                quantity: quantity(row.querySelector('[data-quantity]').value),
                unit_price: parseIdrInput(row.querySelector('[data-price]').value, 9)
            }));
            if (!details.length || details.some(line => !Number(line.quantity) || !Number(line.unit_price))) {
                error.textContent = 'Isi jumlah dan harga yang lebih dari nol. Gunakan koma untuk desimal.';
                return;
            }
            if (new Set(details.map(line => line.sku)).size !== details.length) {
                error.textContent = 'Setiap SKU hanya boleh dipilih satu kali.';
                return;
            }
            pendingValues = new FormData(form);
            pendingValues.set('lines', JSON.stringify(details));
            pendingValues.set('request_key', requestKey);
            pendingValues.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        }
        error.textContent = '';
        const fields = form.querySelectorAll('input, select, button');
        fields.forEach(field => { field.disabled = true; });
        try {
            const result = await request({}, pendingValues);
            editor.close();
            pendingValues = null;
            await load(1, result.message);
        } catch (failure) {
            if (failure instanceof TypeError || failure instanceof SyntaxError) {
                error.textContent = 'Status penyimpanan belum diketahui. Klik Simpan penerimaan untuk memeriksa kembali.';
            } else {
                pendingValues = null;
                error.textContent = failure.message;
            }
        } finally {
            if (!pendingValues) {
                fields.forEach(field => { field.disabled = false; });
                updateTotals();
            }
            save.disabled = false;
            close.disabled = false;
        }
    });
    load();
}
