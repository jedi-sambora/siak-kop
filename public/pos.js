function renderPos(view) {
    view.innerHTML = `
        <section data-pos>
            <p class="muted" role="status"></p>
            <form class="module-panel">
                <div class="coa-heading"><h2>Penjualan baru</h2><span data-date></span></div>
                <div class="coa-form">
                    <label>Customer<select name="customer_code" required></select></label>
                    <label>Jenis penjualan<select name="sale_type">
                        <option value="UMUM">Penjualan Umum</option><option value="NON_OMI">Penjualan Non OMI</option>
                        <option value="OMI">Penjualan OMI</option>
                    </select></label>
                    <label>Metode bayar<select name="payment_method">
                        <option>TUNAI</option><option>BANK</option><option>QRIS</option><option>KREDIT</option>
                    </select></label>
                </div>
                <p class="muted" data-credit hidden></p>
                <button type="button" class="secondary" data-add disabled>Tambah barang</button>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian penjualan">
                    <table class="coa-table po-lines"><thead><tr><th scope="col">Barang</th><th scope="col">Stok</th>
                        <th scope="col">Qty</th><th scope="col">Harga sebelum PPN (Rp)</th><th scope="col">Subtotal</th><th scope="col">Aksi</th>
                    </tr></thead><tbody data-lines></tbody></table>
                </div>
                <div class="coa-totals">
                    <div><span>DPP</span><strong data-dpp></strong></div><div><span>PPN</span><strong data-tax></strong></div>
                    <div><span>Total bayar</span><strong data-total></strong></div>
                </div>
                <p role="alert"></p>
                <div class="coa-actions"><button type="submit" class="primary" disabled>Simpan penjualan</button></div>
            </form>
            <h2 class="section-heading">Penjualan hari ini</h2>
            <div class="coa-scroll" tabindex="0" role="region" aria-label="Daftar penjualan">
                <table class="coa-table"><thead><tr><th scope="col">Nomor POS</th><th scope="col">Customer</th><th scope="col">Bayar</th>
                    <th scope="col">Total</th><th scope="col">Aksi</th></tr></thead><tbody data-sales></tbody></table>
            </div>
            <button type="button" class="secondary" data-retry hidden>Muat ulang</button>
            <dialog class="coa-dialog po-dialog" aria-labelledby="pos-detail-title">
                <h2 id="pos-detail-title"></h2><p class="muted" data-detail></p>
                <div class="coa-scroll" role="region" aria-label="Barang terjual" tabindex="0">
                    <table class="coa-table"><thead><tr><th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Qty</th>
                    <th scope="col">Harga</th><th scope="col">Subtotal</th></tr></thead><tbody data-detail-lines></tbody></table>
                </div>
                <div class="coa-totals">
                    <div><span>DPP</span><strong data-detail-dpp></strong></div><div><span>PPN</span><strong data-detail-tax></strong></div>
                    <div><span>Total bayar</span><strong data-detail-total></strong></div>
                </div>
                <h3>Jurnal penjualan</h3>
                <div class="coa-scroll"><table class="coa-table po-receipt-lines">
                    <thead><tr><th scope="col">Akun</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
                    <tbody data-journal></tbody></table>
                </div>
                <form method="dialog" class="coa-actions"><button class="secondary" type="submit">Tutup</button></form>
            </dialog>
        </section>`;
    const page = view.querySelector('[data-pos]');
    const select = selector => page.querySelector(selector);
    const form = select('form');
    const fields = form.elements;
    const lines = select('[data-lines]');
    const add = select('[data-add]');
    const save = form.querySelector('[type="submit"]');
    const feedback = select('[role="status"]');
    const error = select('[role="alert"]');
    const retry = select('[data-retry]');
    const rupiah = new Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', minimumFractionDigits:0, maximumFractionDigits:0});
    let data;
    let key;
    let saving = false;
    let opening = false;

    function scaled(value, digits) {
        const match = String(value).match(/^(\d+)(?:\.(\d+))?$/);
        if (!match || (match[2] || '').length > digits) return 0n;
        return BigInt(match[1] + (match[2] || '').padEnd(digits, '0'));
    }
    function money(cents) {
        const fraction = cents % 100n;
        return rupiah.format(cents / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
    }
    function priceDecimal(value) {
        if (!/^(?:\d{1,9}|\d{1,3}(?:\.\d{3}){1,2})(?:,\d{0,2})?$/.test(value)) return '';
        return value.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
    }
    async function request(query = '', values) {
        const response = await fetch('pos.php' + query, values ? {method:'POST', body:values} : {cache:'no-store'});
        if (response.status === 401) location.replace('login.php');
        const result = await response.json();
        if (!response.ok) throw new Error(result.error);
        return result;
    }
    function cells(row, values) {
        values.forEach(value => { row.insertCell().textContent = value; });
    }
    function cart() {
        return Array.from(lines.rows, row => ({
            sku: row.querySelector('select').value,
            quantity: row.querySelector('[data-qty]').value,
            unit_price: priceDecimal(row.querySelector('[data-price]').value)
        }));
    }
    function update() {
        let dpp = 0n;
        cart().forEach((line, index) => {
            const amount = (scaled(line.quantity, 3) * scaled(line.unit_price, 2) + 500n) / 1000n;
            lines.rows[index].querySelector('[data-subtotal]').textContent = money(amount);
            dpp += amount;
        });
        const tax = (dpp * scaled(data.rate, 6) + 50000000n) / 100000000n;
        select('[data-dpp]').textContent = money(dpp);
        select('[data-tax]').textContent = money(tax);
        select('[data-total]').textContent = money(dpp + tax);
        const customer = data.customers.find(row => row.code === fields.customer_code.value);
        const allowsCredit = customer && customer.category !== 'UMUM' && Number(customer.credit_allowed);
        fields.payment_method.options[3].disabled = !allowsCredit;
        if (!allowsCredit && fields.payment_method.value === 'KREDIT') fields.payment_method.value = 'TUNAI';
        const credit = select('[data-credit]');
        credit.hidden = fields.payment_method.value !== 'KREDIT';
        if (!credit.hidden) credit.textContent = 'Sisa limit kredit ' + money(scaled(customer.available_credit, 2));
        add.disabled = saving || !data.items.length || lines.rows.length >= 100;
        save.disabled = saving || !lines.rows.length || !data.customers.length;
    }
    function addItem() {
        const row = lines.insertRow();
        const sku = document.createElement('select');
        sku.required = true;
        sku.setAttribute('aria-label', 'Barang');
        sku.add(new Option('Pilih barang', ''));
        data.items.forEach(item => sku.add(new Option(item.sku + ' — ' + item.name, item.sku)));
        row.insertCell().append(sku);
        const stock = row.insertCell();
        stock.textContent = '—';
        const qty = document.createElement('input');
        qty.type = 'number';
        qty.dataset.qty = '';
        qty.setAttribute('aria-label', 'Qty');
        qty.min = qty.step = '0.001';
        qty.value = '1';
        qty.required = true;
        sku.addEventListener('change', () => {
            const item = data.items.find(item => item.sku === sku.value);
            stock.textContent = item ? item.stock + ' ' + item.unit : '—';
            qty.max = item && scaled(item.stock, 3) < 999999999n ? item.stock : '999999.999';
        });
        row.insertCell().append(qty);
        const price = document.createElement('input');
        price.dataset.price = '';
        price.inputMode = 'decimal';
        price.required = true;
        price.setAttribute('aria-label', 'Harga jual sebelum PPN');
        price.addEventListener('input', event => {
            const value = price.value;
            const digits = value.replace(/\./g, '');
            const paste = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
            if ((!paste || priceDecimal(value)) && /^\d{0,9}(?:,\d{0,2})?$/.test(digits)) {
                const [whole, decimals] = digits.split(',');
                price.value = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (decimals === undefined ? '' : ',' + decimals);
            }
            price.setCustomValidity(!price.value || scaled(priceDecimal(price.value), 2) > 0n ? '' :
                'Masukkan harga dalam format rupiah, misalnya 12.500,50.');
        });
        row.insertCell().append(price);
        row.insertCell().dataset.subtotal = '';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = 'Hapus';
        remove.addEventListener('click', () => { row.remove(); update(); });
        row.insertCell().append(remove);
        update();
    }
    function detail(sale) {
        select('#pos-detail-title').textContent = sale.document_number;
        const info = [sale.sale_date, sale.customer_name, sale.payment_method];
        if (sale.due_date) info.push('Jatuh tempo ' + sale.due_date, 'Sisa piutang ' + money(scaled(sale.open_amount, 2)));
        if (sale.qris_status) info.push('QRIS ' + sale.qris_status);
        select('[data-detail]').textContent = info.join(' · ');
        const details = select('[data-detail-lines]');
        details.replaceChildren();
        sale.lines.forEach(line => cells(details.insertRow(), [line.sku + ' — ' + line.item_name, line.unit_code,
            line.quantity, money(scaled(line.unit_price, 2)), money(scaled(line.line_total, 2))]));
        const dpp = scaled(sale.dpp, 2);
        const tax = scaled(sale.ppn, 2);
        select('[data-detail-dpp]').textContent = money(dpp);
        select('[data-detail-tax]').textContent = money(tax);
        select('[data-detail-total]').textContent = money(dpp + tax);
        const journal = select('[data-journal]');
        journal.replaceChildren();
        sale.journal.forEach(line => cells(journal.insertRow(), [line.account_code + ' — ' + line.account_name,
            money(scaled(line.debit, 2)), money(scaled(line.credit, 2))]));
        select('dialog').showModal();
    }
    async function load(message = '') {
        retry.hidden = true;
        add.disabled = save.disabled = true;
        feedback.textContent = 'Memuat POS…';
        try {
            const result = await request();
            if (!page.isConnected) return;
            data = result;
            key = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
            form.reset();
            fields.customer_code.replaceChildren(new Option('Pilih customer', ''));
            data.customers.forEach(customer => fields.customer_code.add(new Option(customer.code + ' — ' + customer.name, customer.code)));
            if (data.customers.some(customer => customer.code === 'CUST-000')) fields.customer_code.value = 'CUST-000';
            lines.replaceChildren();
            select('[data-date]').textContent = data.date;
            if (data.items.length) addItem();
            else update();
            const sales = select('[data-sales]');
            sales.replaceChildren();
            data.sales.forEach(sale => {
                const row = sales.insertRow();
                cells(row, [sale.document_number, sale.customer_name, sale.payment_method + (sale.qris_status ? ' · ' + sale.qris_status : ''),
                    money(scaled(sale.dpp, 2) + scaled(sale.ppn, 2))]);
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'secondary';
                button.textContent = 'Lihat';
                button.addEventListener('click', async () => {
                    if (opening) return;
                    opening = button.disabled = true;
                    try {
                        const record = await request('?id=' + encodeURIComponent(sale.id));
                        if (page.isConnected) detail(record);
                    } catch (failure) {
                        feedback.textContent = failure.message;
                    } finally {
                        opening = button.disabled = false;
                    }
                });
                row.insertCell().append(button);
            });
            feedback.textContent = [message, data.items.length ? '' : 'Belum ada barang aktif dengan saldo stok.',
                data.sales.length ? '' : 'Belum ada penjualan hari ini.'].filter(Boolean).join(' ');
        } catch (failure) {
            feedback.textContent = failure.message;
            retry.hidden = false;
        }
    }
    form.addEventListener('input', () => { if (data) update(); });
    add.addEventListener('click', addItem);
    retry.addEventListener('click', () => load());
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        const entries = cart();
        if (!entries.length || entries.some(line => !line.unit_price) || new Set(entries.map(line => line.sku)).size !== entries.length) {
            error.textContent = 'Periksa harga dan pastikan barang tidak berulang.';
            return;
        }
        const values = new FormData(form);
        values.set('lines', JSON.stringify(entries));
        values.set('request_key', key);
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        error.textContent = '';
        saving = true;
        update();
        try {
            const result = await request('', values);
            lines.replaceChildren();
            await load(result.message);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            saving = false;
            if (data) update();
        }
    });
    load();
}
