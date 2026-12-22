function renderPos(view) {
    view.innerHTML = `
        <section data-pos>
            <div class="pos-history-toolbar">
                <h2>Riwayat penjualan</h2>
                <form class="coa-toolbar po-filters" data-history>
                    ${kendoDateField('pos', 'date_from', 'Tanggal awal')}
                    ${kendoDateField('pos', 'date_to', 'Tanggal akhir')}
                    <button type="submit" class="secondary">Tampilkan</button>
                </form>
                <a class="secondary coa-download" data-export download hidden title="Unduh riwayat, rincian barang, dan jurnal penjualan pada rentang tanggal yang dipilih">Simpan ke Excel</a>
                <button type="button" class="secondary" data-manage-stock hidden>Saldo &amp; Closing Stok</button>
                <button type="button" class="secondary" data-sync-amounts hidden>Sinkronkan HPP &amp; PPN</button>
                <button type="button" class="primary" data-new-sale disabled>Penjualan baru</button>
            </div>
            <p class="muted" role="status"></p>
            <dialog class="coa-dialog pos-sale-dialog" data-sale-dialog aria-labelledby="pos-sale-title">
                <h2 id="pos-sale-title">Penjualan baru</h2>
                <form data-sale-form>
                    <div class="coa-form">
                        ${kendoDateField('pos', 'sale_date', 'Tanggal penjualan')}
                        <label>Unit usaha<select name="unit" required></select></label>
                        <label>Customer<select name="customer_code" required></select></label>
                        <label>Jenis penjualan<select name="sale_type">
                            <option value="UMUM">Penjualan Umum</option><option value="NON_OMI">Penjualan Non OMI</option>
                            <option value="OMI">Penjualan OMI</option>
                        </select></label>
                        <label>Metode bayar<select name="payment_method">
                            <option>TUNAI</option><option>BANK</option><option>QRIS</option><option>KREDIT</option>
                        </select></label>
                        <label>Status Tagihan<select name="bill_status" required>
                            <option>PAID</option><option>OPEN</option><option>PENDING</option>
                        </select></label>
                        <label>Keterangan transaksi<input name="transaction_description" maxlength="240" required></label>
                    </div>
                    <div class="coa-toolbar">
                        <button type="button" class="secondary" data-add-line>Tambah barang</button>
                        <button type="button" class="secondary" data-refresh-items>Muat ulang daftar barang</button>
                    </div>
                    <p class="muted" data-item-readiness role="status"></p>
                    <p class="muted" data-stock-readiness role="status"></p>
                    <div class="coa-scroll" data-sale-items tabindex="0" role="region" aria-label="Barang yang dijual">
                        <table class="coa-table po-lines"><thead><tr>
                            <th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Stok tersedia</th><th scope="col">Jumlah</th>
                            <th scope="col">Harga jual</th><th scope="col">HPP per satuan</th><th scope="col">Subtotal</th><th scope="col">Aksi</th>
                        </tr></thead><tbody data-sale-lines></tbody></table>
                    </div>
                    <p class="muted" data-credit hidden></p>
                    <div class="coa-totals">
                        <div><span>DPP</span><strong data-dpp></strong></div><div><span>PPN</span><strong data-tax></strong></div>
                        <div><span>Total bruto</span><strong data-total></strong></div>
                        <div><span>HPP</span><strong data-hpp></strong></div>
                    </div>
                    <div data-edit-options hidden>
                        <p class="muted" data-edit-payment></p>
                        <p data-remove-payment hidden><label><input type="checkbox" name="remove_payment" value="1">
                            Batalkan pembayaran terkait dan buka kembali tagihan sesuai metode bayar</label></p>
                        <p><label><input type="checkbox" name="reset_coa" value="1">
                            Susun ulang jurnal dengan COA standar</label></p>
                    </div>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button type="button" class="secondary" data-sale-cancel>Batal</button>
                        <button type="submit" class="primary" disabled>Simpan penjualan</button>
                    </div>
                </form>
                <div data-sale-success hidden>
                    <p class="pos-posted" tabindex="-1">No. dokumen posting <strong data-sale-number></strong></p>
                    <div class="coa-actions">
                        <button type="button" class="secondary" data-sale-done>Selesai</button>
                        <button type="button" class="primary" data-sale-again>Entri lagi</button>
                    </div>
                </div>
            </dialog>
            <dialog class="coa-dialog po-dialog" data-stock-dialog aria-labelledby="pos-stock-title">
                <h2 id="pos-stock-title">Saldo &amp; Closing Stok</h2>
                <form>
                    <div class="coa-form">
                        <label>Unit usaha<select name="unit" required></select></label>
                        <label><span data-stock-date-label>Tanggal</span><input type="date" name="stock_date" required></label>
                        <label>Cari barang<input type="search" name="search" placeholder="SKU atau nama barang"></label>
                    </div>
                    <p class="muted" data-stock-note role="status"></p>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Saldo stok per barang">
                        <table class="coa-table po-receipt-lines"><thead><tr>
                            <th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col" data-stock-qty-title>Jumlah</th>
                        </tr></thead><tbody></tbody></table>
                    </div>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button type="button" class="secondary" data-close-stock>Tutup</button>
                        <button type="submit" class="primary" disabled>Simpan</button>
                    </div>
                </form>
            </dialog>
            <div class="k-widget k-grid po-grid">
                <div class="po-grid-content pos-grid-content" tabindex="0" role="region" aria-label="Daftar penjualan">
                    <table><thead class="k-grid-header"><tr>
                        <th class="k-header" scope="col">Aksi</th>
                        <th class="k-header" scope="col">No. POS</th><th class="k-header" scope="col">Tanggal</th>
                        <th class="k-header" scope="col">Jenis Penjualan</th><th class="k-header" scope="col">Nama Customer</th>
                        <th class="k-header" scope="col">Kategori</th><th class="k-header" scope="col">Status PKP Lawan</th>
                        <th class="k-header" scope="col">Kd COA Penjualan</th><th class="k-header" scope="col">Metode Bayar</th>
                        <th class="k-header" scope="col">Ket. Transaksi</th><th class="k-header" scope="col">Nilai DPP Penjualan</th>
                        <th class="k-header" scope="col">Unsur PPN</th><th class="k-header" scope="col">Total Bruto</th>
                        <th class="k-header" scope="col">HPP</th><th class="k-header" scope="col">Akun COA Debit</th>
                        <th class="k-header" scope="col">Status Tagihan</th><th class="k-header" scope="col">Jatuh Tempo AR</th>
                        <th class="k-header" scope="col">Unit usaha</th>
                    </tr></thead><tbody data-sales></tbody></table>
                </div>
                <nav class="k-pager-wrap k-grid-pager po-pager" aria-label="Halaman riwayat POS">
                    <button type="button" class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base" data-history-previous disabled>Sebelumnya</button>
                    <span data-history-page>Halaman 1 dari 1</span>
                    <button type="button" class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base" data-history-next disabled>Berikutnya</button>
                    <span data-history-count aria-live="polite"></span>
                    <label>Baris per halaman
                        <select data-history-size disabled><option>10</option><option>20</option><option>50</option><option>100</option></select>
                    </label>
                </nav>
            </div>
            <button type="button" class="secondary" data-retry hidden>Muat ulang</button>
            <dialog class="coa-dialog po-dialog" data-sale-detail aria-labelledby="pos-detail-title">
                <h2 id="pos-detail-title"></h2><p class="muted" data-detail></p><p data-detail-description></p>
                <div class="coa-scroll" data-lines-detail role="region" aria-label="Rincian barang penjualan" tabindex="0" hidden>
                    <table class="coa-table"><thead><tr><th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Qty</th>
                    <th scope="col">Harga jual</th><th scope="col">Subtotal</th><th scope="col">HPP per satuan</th>
                    <th scope="col">Total HPP</th></tr></thead><tbody data-detail-lines></tbody></table>
                </div>
                <div class="coa-totals">
                    <div><span>DPP</span><strong data-detail-dpp></strong></div><div><span>PPN</span><strong data-detail-tax></strong></div>
                    <div><span>Total bruto</span><strong data-detail-total></strong></div><div><span>HPP</span><strong data-detail-hpp></strong></div>
                </div>
                <h3>Jurnal penjualan</h3>
                <div class="coa-scroll"><table class="coa-table po-receipt-lines">
                    <thead><tr><th scope="col">Akun</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
                    <tbody data-journal></tbody></table>
                </div>
                <form method="dialog" class="coa-actions"><button class="secondary" type="submit">Tutup</button></form>
            </dialog>
            <dialog class="coa-dialog po-dialog" data-coa-dialog aria-labelledby="pos-coa-title">
                <h2 id="pos-coa-title">Edit COA penjualan</h2>
                <p class="muted" data-coa-document></p>
                <div data-coa-frame></div>
                <div data-coa-loading>
                    <p class="muted" role="status"></p>
                    <button type="button" class="secondary" data-coa-close>Tutup</button>
                </div>
            </dialog>
            <dialog class="coa-dialog po-dialog" data-bill-dialog aria-labelledby="pos-bill-title">
                <h2 id="pos-bill-title"></h2>
                <p class="muted" data-bill-sale></p>
                <form>
                    <div class="coa-form">
                        ${kendoDateField('pos', 'payment_date', 'Tanggal pencatatan')}
                        <label>Akun penerima<select name="account_code" required></select></label>
                        <label data-bill-intermediary hidden>Akun perantara<select name="intermediary_account"></select></label>
                        <label data-bill-fee>Potongan MDR (Rp)<input name="fee" inputmode="decimal"></label>
                        <label>Referensi (opsional)<input name="payment_reference" maxlength="80"></label>
                    </div>
                    <div class="coa-totals">
                        <div><span>Nilai tagihan</span><strong data-bill-gross></strong></div>
                        <div><span>Dana diterima</span><strong data-bill-net></strong></div>
                    </div>
                    <section data-bill-journal hidden>
                        <h3>Jurnal</h3>
                        <div class="coa-scroll"><table class="coa-table po-receipt-lines">
                            <thead><tr><th scope="col">Akun</th><th scope="col">Debit</th><th scope="col">Kredit</th></tr></thead>
                            <tbody></tbody></table>
                        </div>
                    </section>
                    <p role="alert"></p>
                    <div class="coa-actions">
                        <button type="button" class="secondary" data-bill-close>Tutup</button>
                        <button type="submit" class="primary">Simpan</button>
                    </div>
                </form>
            </dialog>
        </section>`;
    const page = view.querySelector('[data-pos]');
    const select = selector => page.querySelector(selector);
    const saleDialog = select('[data-sale-dialog]');
    const saleTitle = select('#pos-sale-title');
    const form = select('[data-sale-form]');
    const fields = form.elements;
    const lines = select('[data-sale-lines]');
    const addLine = select('[data-add-line]');
    const refreshItems = select('[data-refresh-items]');
    const itemReadiness = select('[data-item-readiness]');
    const stockReadiness = select('[data-stock-readiness]');
    const itemGrid = select('[data-sale-items]');
    const newSale = select('[data-new-sale]');
    const cancelSale = select('[data-sale-cancel]');
    const success = select('[data-sale-success]');
    const saleNumber = select('[data-sale-number]');
    const done = select('[data-sale-done]');
    const again = select('[data-sale-again]');
    const history = select('[data-history]');
    const dateFrom = history.elements.date_from;
    const dateTo = history.elements.date_to;
    const previous = select('[data-history-previous]');
    const next = select('[data-history-next]');
    const pageSize = select('[data-history-size]');
    const exportLink = select('[data-export]');
    const save = form.querySelector('[type="submit"]');
    const feedback = select('[role="status"]');
    const error = form.querySelector('[role="alert"]');
    const retry = select('[data-retry]');
    const billDialog = select('[data-bill-dialog]');
    const billForm = billDialog.querySelector('form');
    const billFields = billForm.elements;
    const billError = billForm.querySelector('[role="alert"]');
    const billSave = billForm.querySelector('[type="submit"]');
    const billClose = billForm.querySelector('[data-bill-close]');
    const coaDialog = select('[data-coa-dialog]');
    const coaFrame = select('[data-coa-frame]');
    const coaLoading = select('[data-coa-loading]');
    const coaClose = select('[data-coa-close]');
    const manageStock = select('[data-manage-stock]');
    const syncAmounts = select('[data-sync-amounts]');
    const stockDialog = select('[data-stock-dialog]');
    const stockForm = stockDialog.querySelector('form');
    const stockFields = stockForm.elements;
    const stockRows = stockDialog.querySelector('tbody');
    const stockSave = stockForm.querySelector('[type="submit"]');
    const stockClose = stockForm.querySelector('[data-close-stock]');
    const stockNote = stockForm.querySelector('[data-stock-note]');
    const stockError = stockForm.querySelector('[role="alert"]');
    const rupiah = new Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', minimumFractionDigits:0, maximumFractionDigits:0});
    const typeLabels = { UMUM: 'Penjualan Umum', NON_OMI: 'Penjualan Non OMI', OMI: 'Penjualan OMI' };
    const categoryLabels = { UMUM: 'Umum', KARYAWAN: 'Karyawan', KORPORASI: 'Korporasi' };
    const missingItemPrices = 'Belum ada barang siap dijual. Isi harga jual di Master Data → Barang, lalu muat ulang daftar barang.';
    let data;
    let items = new Map();
    let refreshingItems = false;
    let key;
    let editingSale;
    let saving = false;
    let opening = false;
    let listRequest = 0;
    let historyRange;
    let historyPage = 1;
    let historyPages = 1;
    let historySize = pageSize.value;
    let bill;
    let coaChannel;
    let savingCoa = false;
    let saleStock;
    let saleBeforeOpening = false;
    let saleStockKey = '';
    let saleStockRequest = 0;
    let stockRequest = 0;
    let stockPeriod;
    let savingStock = false;

    bindKendoDateFields(page);

    function scaled(value, digits) {
        const match = String(value).match(/^(\d+)(?:\.(\d+))?$/);
        if (!match || (match[2] || '').length > digits) return 0n;
        return BigInt(match[1] + (match[2] || '').padEnd(digits, '0'));
    }
    function money(cents) {
        const fraction = cents % 100n;
        return rupiah.format(cents / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
    }
    const wholeRupiah = cents => ((cents + 50n) / 100n) * 100n;
    const lineHpp = (unitCost, quantity) => ((scaled(unitCost, 2) * quantity + 50000n) / 100000n) * 100n;

    function editCost(row) {
        const input = row.querySelector('[data-cost] input');
        return input.value.trim() === input.dataset.initial ? null : parseIdrInput(input.value.trim(), 9);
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
    const decimalQuantity = value => /^[0-9]{1,6}(?:[.,][0-9]{1,3})?$/.test(value) ? value.replace(',', '.') : '';
    const stockItemKey = (sku, unit) => sku + '\0' + unit;

    function formatStockQuantity(value) {
        const [whole, fraction = ''] = String(value).split('.');
        const decimals = fraction.replace(/0+$/, '');
        return whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.') + (decimals ? ',' + decimals : '');
    }

    async function loadSaleStock(force = false) {
        const unit = fields.unit.value;
        const date = fields.sale_date.value;
        const valid = unit && fields.sale_date.validity.valid && date <= data.today;
        const currentKey = valid ? unit + '\0' + date : '';
        if (!force && currentKey === saleStockKey) return;
        saleStockKey = currentKey;
        const token = ++saleStockRequest;
        saleStock = null;
        saleBeforeOpening = false;
        stockReadiness.textContent = valid ? 'Memuat stok…' : 'Pilih unit usaha dan tanggal penjualan untuk melihat stok.';
        update();
        if (!valid) return;
        try {
            const params = new URLSearchParams({stock: '1', posting: '1', unit, date});
            if (editingSale) params.set('exclude_sale', editingSale.id);
            const result = await request('?' + params);
            if (token !== saleStockRequest || !page.isConnected) return;
            if (!result.period) {
                stockReadiness.textContent = editingSale ? 'Perubahan mutasi memerlukan saldo awal stok.'
                    : 'Saldo awal stok unit ini belum diisi oleh Accounting.';
            } else if (!result.available) {
                saleBeforeOpening = true;
                stockReadiness.textContent = 'Penjualan dicatat sebagai riwayat sebelum saldo awal stok.';
            } else {
                saleStock = new Map(result.rows.map(row => [stockItemKey(row.sku, row.unit_code), row.quantity]));
                stockReadiness.textContent = '';
            }
        } catch (failure) {
            if (token !== saleStockRequest || !page.isConnected) return;
            saleStockKey = '';
            stockReadiness.textContent = failure.message;
        }
        update();
    }

    function populateItemOptions(control, selected = '', original = null) {
        control.replaceChildren(new Option('Pilih barang', ''));
        if (original) control.add(new Option(original.item_name, original.sku));
        items.forEach(item => {
            if (item.sku !== original?.sku) control.add(new Option(item.name, item.sku));
        });
        control.value = selected;
    }

    function saleItem(row) {
        const sku = row.querySelector('[data-sku]').value;
        const original = row.originalLine;
        return original?.sku === sku ? {...original, unit: original.unit_code, sale_price: original.unit_price} : items.get(sku);
    }

    function addItem(original = null) {
        const row = lines.insertRow();
        row.originalLine = original;
        row.innerHTML = `
            <td><select aria-label="Barang" data-sku required></select></td><td data-unit></td>
            <td class="coa-number" data-stock-available></td>
            <td><input aria-label="Jumlah" inputmode="decimal" value="1" maxlength="10" data-quantity required></td>
            <td class="coa-number" data-price></td><td class="coa-number" data-cost></td><td class="coa-number" data-subtotal></td>
            <td><button type="button" class="secondary">Hapus baris</button></td>`;
        const control = row.querySelector('select');
        populateItemOptions(control, original?.sku, original);
        if (original) row.querySelector('[data-quantity]').value = String(original.quantity).replace('.', ',');
        if (editingSale) {
            const priceInput = document.createElement('input');
            const costInput = document.createElement('input');
            priceInput.required = true;
            for (const [input, target, label] of [[priceInput, 'price', 'Harga jual'], [costInput, 'cost', 'HPP per satuan']]) {
                input.inputMode = 'decimal';
                input.setAttribute('aria-label', label);
                input.addEventListener('input', event => formatIdrInput(event, 9));
                row.querySelector('[data-' + target + ']').append(input);
            }
            const fillPrices = () => {
                const item = saleItem(row);
                priceInput.value = item?.sale_price == null ? '' : String(item.sale_price).replace('.', ',');
                costInput.value = item?.unit_cost == null ? '' : String(wholeRupiah(scaled(item.unit_cost, 2)) / 100n);
                costInput.dataset.initial = costInput.value;
                update();
            };
            control.addEventListener('change', fillPrices);
            fillPrices();
        }
        row.querySelector('button').addEventListener('click', () => { row.remove(); update(); });
        update();
        return control;
    }

    function update() {
        let dpp = 0n;
        let hpp = 0n;
        let insufficientStock = false;
        for (const row of lines.rows) {
            const item = saleItem(row);
            const quantity = scaled(decimalQuantity(row.querySelector('[data-quantity]').value), 3);
            const stock = item && saleStock ? saleStock.get(stockItemKey(item.sku, item.unit)) || '0.000' : null;
            const short = stock !== null && quantity > scaled(stock, 3);
            row.querySelector('[data-stock-available]').textContent = stock === null ? '—' : formatStockQuantity(stock) + (short ? ' · Kurang' : '');
            insufficientStock ||= short;
            const price = editingSale ? parseIdrInput(row.querySelector('[data-price] input').value, 9) : item?.sale_price;
            const enteredCost = editingSale ? editCost(row) : null;
            const unitCost = enteredCost === null ? item?.unit_cost : String(wholeRupiah(scaled(enteredCost, 2)) / 100n);
            const subtotal = (quantity * scaled(price, 2) + 500n) / 1000n;
            const cost = lineHpp(unitCost, quantity);
            row.querySelector('[data-unit]').textContent = item?.unit || '—';
            if (!editingSale) {
                row.querySelector('[data-price]').textContent = item ? money(scaled(price, 2)) : '—';
                row.querySelector('[data-cost]').textContent = unitCost == null ? '—' : money(scaled(unitCost, 2));
            }
            row.querySelector('[data-subtotal]').textContent = item ? money(subtotal) : '—';
            dpp += subtotal;
            hpp += cost;
        }
        if (editingSale && !editingSale.lines.length && !lines.rows.length) {
            dpp = scaled(editingSale.dpp, 2);
            hpp = wholeRupiah(scaled(editingSale.hpp, 2));
        }
        const tax = editingSale && dpp === scaled(editingSale.dpp, 2) ? wholeRupiah(scaled(editingSale.ppn, 2))
            : ((dpp * scaled(data.rate, 6) + 5000000000n) / 10000000000n) * 100n;
        select('[data-dpp]').textContent = money(dpp);
        select('[data-tax]').textContent = money(tax);
        select('[data-total]').textContent = money(dpp + tax);
        select('[data-hpp]').textContent = money(hpp);
        const customer = data.customers.find(row => row.code === fields.customer_code.value);
        const existingCredit = editingSale?.payment_method === 'KREDIT' && editingSale.customer_code === customer?.code;
        const allowsCredit = existingCredit || (customer && customer.category !== 'UMUM' && Number(customer.credit_allowed));
        fields.payment_method.options[3].disabled = !allowsCredit;
        if (!allowsCredit && fields.payment_method.value === 'KREDIT') fields.payment_method.value = 'TUNAI';
        const status = data.bill_statuses[fields.payment_method.value];
        Array.from(fields.bill_status.options).forEach(option => { option.disabled = option.value !== status; });
        fields.bill_status.value = status;
        const credit = select('[data-credit]');
        credit.hidden = fields.payment_method.value !== 'KREDIT';
        if (!credit.hidden) {
            const open = existingCredit ? scaled(editingSale.open_amount, 2) : 0n;
            credit.textContent = 'Sisa limit kredit ' + money(scaled(customer.available_credit, 2) + open);
        }
        const busy = saving || refreshingItems;
        const noLines = !lines.rows.length && (!editingSale || editingSale.lines.length);
        save.disabled = busy || noLines || (!editingSale && ((!saleStock && !saleBeforeOpening) || insufficientStock || !items.size));
        addLine.disabled = busy || !items.size || lines.rows.length >= (editingSale ? 100 : Math.min(100, items.size));
        refreshItems.disabled = busy;
        itemGrid.hidden = !items.size && !lines.rows.length;
        itemReadiness.textContent = items.size ? '' : missingItemPrices;
        itemReadiness.hidden = Boolean(items.size);
    }
    function startSale(record = null) {
        editingSale = record;
        key = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        form.reset();
        lines.replaceChildren();
        fields.sale_date.value = data.today;
        fields.unit.value = data.units.some(unit => unit.code === 'UNIT TOKO') ? 'UNIT TOKO' : data.units[0]?.code || '';
        fields.customer_code.value = data.customers.some(customer => customer.code === 'CUST-000') ? 'CUST-000' : '';
        error.textContent = '';
        const payment = record?.bill_payment;
        select('[data-edit-options]').hidden = !record;
        select('[data-remove-payment]').hidden = !payment;
        select('[data-edit-payment]').textContent = payment ? 'Pembayaran tercatat ' + payment.document_number + ' · ' + payment.payment_date : '';
        saleTitle.textContent = record ? 'Edit penjualan ' + record.document_number : 'Penjualan baru';
        save.textContent = record ? 'Simpan perubahan' : 'Simpan penjualan';
        success.hidden = true;
        form.hidden = false;
        if (record) {
            for (const field of ['sale_date', 'customer_code', 'sale_type', 'payment_method', 'transaction_description']) {
                fields[field].value = record[field] ?? '';
            }
            fields.unit.value = record.unit_code;
            record.lines.forEach(line => addItem(line));
        } else if (items.size) addItem();
        update();
        if (!saleDialog.open) saleDialog.showModal();
        loadSaleStock(true);
        fields.sale_date.focus();
    }

    function filterStockItems() {
        const search = stockFields.search.value.trim().toLowerCase();
        for (const row of stockRows.rows) row.hidden = !row.cells[0].textContent.toLowerCase().includes(search);
    }

    async function loadStockManagement(message = '', defaultOpeningDate = false) {
        const token = ++stockRequest;
        const unit = stockFields.unit.value;
        const date = stockFields.stock_date.value;
        stockSave.disabled = true;
        stockRows.replaceChildren();
        stockNote.textContent = 'Memuat saldo stok…';
        stockError.textContent = '';
        try {
            const previewDate = date && date <= data.today ? date : data.today;
            const stock = await request('?' + new URLSearchParams({stock: '1', manage: '1', unit, date: previewDate}));
            if (token !== stockRequest || !stockDialog.open) return;
            stockPeriod = stock.period;
            const opening = !stockPeriod;
            if (opening && defaultOpeningDate) stockFields.stock_date.value = data.today.slice(0, 7) + '-01';
            const tomorrow = new Date(data.today + 'T00:00:00Z');
            tomorrow.setUTCDate(tomorrow.getUTCDate() + 1);
            stockFields.stock_date.max = opening ? tomorrow.toISOString().slice(0, 10) : data.today;
            select('[data-stock-date-label]').textContent = opening ? 'Tanggal mulai saldo awal' : 'Tanggal closing';
            select('[data-stock-qty-title]').textContent = opening ? 'Qty opname' : 'Saldo akhir';
            stockSave.textContent = opening ? 'Simpan saldo awal' : 'Closing stok';
            const note = opening
                ? 'Masukkan saldo closing hari sebelum tanggal mulai. Kuantitas yang kosong dianggap nol.'
                : 'Closing terakhir sampai ' + stockPeriod.closed_through + '. Penjualan bertanggal mundur memperbarui saldo closing.';
            stockNote.textContent = [message, note].filter(Boolean).join(' ');
            if (opening) {
                for (const item of stock.items) {
                    const row = stockRows.insertRow();
                    cells(row, [item.sku + ' — ' + item.name, item.unit]);
                    const input = document.createElement('input');
                    input.inputMode = 'decimal';
                    input.placeholder = '0';
                    input.dataset.stockSku = item.sku;
                    input.setAttribute('aria-label', 'Qty opname ' + item.sku);
                    row.insertCell().append(input);
                }
            } else {
                const names = new Map(stock.items.map(item => [item.sku, item.name]));
                for (const item of stock.rows) {
                    cells(stockRows.insertRow(), [item.sku + ' — ' + (names.get(item.sku) || item.sku), item.unit_code, formatStockQuantity(item.quantity)]);
                }
            }
            if (!stockRows.rows.length) {
                const cell = stockRows.insertRow().insertCell();
                cell.colSpan = 3;
                cell.textContent = opening ? 'Belum ada barang.' : 'Belum ada saldo untuk tanggal ini.';
            }
            filterStockItems();
            stockSave.disabled = !opening && (!date || date > data.today || date <= stockPeriod.closed_through);
        } catch (failure) {
            if (token !== stockRequest || !stockDialog.open) return;
            stockNote.textContent = '';
            stockError.textContent = failure.message;
        }
    }

    manageStock.addEventListener('click', () => {
        stockForm.reset();
        stockFields.unit.replaceChildren(...data.units.map(unit => new Option(unit.name, unit.code)));
        stockFields.unit.value = data.units.some(unit => unit.code === 'UNIT TOKO') ? 'UNIT TOKO' : data.units[0]?.code || '';
        stockFields.stock_date.value = data.today;
        stockPeriod = null;
        stockDialog.showModal();
        loadStockManagement('', true);
    });
    stockFields.unit.addEventListener('change', () => {
        stockFields.stock_date.value = data.today;
        loadStockManagement('', true);
    });
    stockFields.stock_date.addEventListener('change', () => { if (stockPeriod) loadStockManagement(); });
    stockFields.search.addEventListener('input', filterStockItems);
    stockClose.addEventListener('click', () => stockDialog.close());
    stockDialog.addEventListener('cancel', event => { if (savingStock) event.preventDefault(); });
    stockForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (stockSave.disabled || savingStock) return;
        const values = new FormData(stockForm);
        values.set('action', stockPeriod ? 'stock_closing' : 'stock_opening');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        if (!stockPeriod) {
            const quantities = {};
            for (const input of stockRows.querySelectorAll('[data-stock-sku]')) {
                if (!input.value.trim()) continue;
                const quantity = input.value.trim().replace(',', '.');
                if (!/^\d{1,15}(?:\.\d{1,3})?$/.test(quantity)) {
                    stockError.textContent = 'Periksa qty opname ' + input.dataset.stockSku + '. Gunakan maksimal tiga desimal.';
                    return;
                }
                quantities[input.dataset.stockSku] = quantity;
            }
            values.set('quantities', JSON.stringify(quantities));
        }
        stockError.textContent = '';
        savingStock = stockSave.disabled = stockClose.disabled = stockFields.unit.disabled = stockFields.stock_date.disabled = true;
        try {
            const result = await request('', values);
            await loadStockManagement(result.message);
        } catch (failure) {
            stockError.textContent = failure.message;
            stockSave.disabled = false;
        } finally {
            savingStock = stockClose.disabled = stockFields.unit.disabled = stockFields.stock_date.disabled = false;
        }
    });

    function detail(sale) {
        select('#pos-detail-title').textContent = sale.document_number;
        const info = [sale.sale_date, sale.customer_name, sale.payment_method];
        if (sale.unit_name) info.push(sale.unit_name);
        if (sale.due_date) info.push('Jatuh tempo ' + sale.due_date, 'Sisa piutang ' + money(scaled(sale.open_amount, 2)));
        if (sale.qris_status) info.push('QRIS ' + sale.qris_status);
        select('[data-detail]').textContent = info.join(' · ');
        select('[data-detail-description]').textContent = sale.transaction_description;
        select('[data-lines-detail]').hidden = !sale.lines.length;
        const details = select('[data-detail-lines]');
        details.replaceChildren();
        sale.lines.forEach(line => cells(details.insertRow(), [line.sku + ' — ' + line.item_name, line.unit_code,
            line.quantity, money(scaled(line.unit_price, 2)), money(scaled(line.line_total, 2)),
            line.unit_cost == null ? '—' : money(wholeRupiah(scaled(line.unit_cost, 2))),
            line.cost_total == null ? '—' : money(wholeRupiah(scaled(line.cost_total, 2)))]));
        const dpp = scaled(sale.dpp, 2);
        const tax = scaled(sale.ppn, 2);
        select('[data-detail-dpp]').textContent = money(dpp);
        select('[data-detail-tax]').textContent = money(wholeRupiah(tax));
        select('[data-detail-total]').textContent = money(dpp + tax);
        select('[data-detail-hpp]').textContent = money(wholeRupiah(scaled(sale.hpp, 2)));
        const journal = select('[data-journal]');
        journal.replaceChildren();
        sale.journal.forEach(line => cells(journal.insertRow(), [line.account_code + ' — ' + line.account_name,
            money(scaled(line.debit, 2)), money(scaled(line.credit, 2))]));
        select('[data-sale-detail]').showModal();
    }

    function openBill(sale, row) {
        const saved = sale.bill_payment;
        const qris = sale.payment_method === 'QRIS';
        const amount = saved ? saved.gross : (qris ? sale.qris_amount : sale.open_amount);
        const gross = scaled(amount, 2);
        if (!saved && (gross <= 0n || (qris && sale.qris_status !== 'PENDING'))) {
            feedback.textContent = 'Status tagihan sudah berubah. Muat ulang riwayat POS.';
            return;
        }
        bill = { sale, row, qris, gross };
        select('#pos-bill-title').textContent = saved ? saved.document_number : (qris ? 'Catat Settlement QRIS' : 'Terima Piutang');
        select('[data-bill-sale]').textContent = sale.document_number + ' · ' + sale.customer_name;
        select('[data-bill-gross]').textContent = money(gross);
        billFields.payment_date.value = saved ? saved.payment_date : data.today;
        billFields.payment_reference.value = saved ? saved.payment_reference : '';
        billFields.fee.value = saved ? money(scaled(saved.fee, 2)).replace(/^Rp\s*/, '') : '0';
        select('[data-bill-fee]').hidden = !qris;
        const accounts = billFields.account_code;
        accounts.replaceChildren(new Option('Pilih akun penerima', ''));
        if (saved) {
            accounts.add(new Option(saved.account_code + ' — ' + saved.account_name, saved.account_code));
            accounts.value = saved.account_code;
        } else {
            (data.bill_accounts || []).filter(account => !qris || account.code !== '110009')
                .forEach(account => accounts.add(new Option(account.code + ' — ' + account.name, account.code)));
        }
        for (const input of billForm.querySelectorAll('input, select, .iso-date-control button')) input.disabled = Boolean(saved);
        const intermediary = billFields.intermediary_account;
        select('[data-bill-intermediary]').hidden = !qris || Boolean(saved);
        intermediary.required = qris && !saved;
        intermediary.disabled = !qris || Boolean(saved);
        intermediary.replaceChildren(...data.qris_intermediary_accounts.map(account => new Option(account.code + ' — ' + account.name, account.code)));
        billFields.fee.required = qris;
        billFields.fee.disabled = Boolean(saved) || !qris;
        billSave.hidden = Boolean(saved);
        billSave.textContent = qris ? 'Simpan settlement' : 'Simpan penerimaan';
        billError.textContent = '';
        if (!saved && accounts.options.length === 1) billError.textContent = 'Akun penerima belum tersedia di Master COA.';
        else if (qris && !saved && !intermediary.options.length) billError.textContent = 'Akun perantara QRIS belum tersedia di Master COA.';
        const journal = select('[data-bill-journal]');
        journal.hidden = !saved;
        const entries = journal.querySelector('tbody');
        entries.replaceChildren();
        if (saved) {
            select('[data-bill-net]').textContent = money(scaled(saved.net, 2));
            saved.journal.forEach(line => cells(entries.insertRow(), [line.account_code + ' — ' + line.account_name,
                money(scaled(line.debit, 2)), money(scaled(line.credit, 2))]));
        } else {
            updateBillNet();
        }
        billDialog.showModal();
    }

    function updateBillNet() {
        const amount = parseIdrInput(billFields.fee.value, 18);
        const fee = scaled(amount, 2);
        select('[data-bill-net]').textContent = amount && fee < bill.gross ? money(bill.gross - fee) : '—';
    }

    function recordButton(sale, label, show) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'secondary';
        button.textContent = label;
        button.addEventListener('click', async () => {
            if (opening) return;
            opening = button.disabled = true;
            try {
                const record = await request('?id=' + encodeURIComponent(sale.id));
                if (page.isConnected) await show(record);
            } catch (failure) {
                feedback.textContent = failure.message;
            } finally {
                opening = button.disabled = false;
            }
        });
        return button;
    }

    function openCoaEditor(sale, id) {
        select('[data-coa-document]').textContent = sale.document_number + ' · ' + sale.customer_name;
        const status = coaLoading.querySelector('[role="status"]');
        status.textContent = 'Memuat daftar akun…';
        coaLoading.hidden = false;
        const frame = document.createElement('iframe');
        frame.title = 'Grid akun jurnal penjualan';
        frame.className = 'pos-coa-dialog-frame';
        frame.setAttribute('sandbox', 'allow-scripts');
        frame.hidden = true;
        const channel = new MessageChannel();
        coaChannel = channel.port1;
        frame.addEventListener('load', () => {
            frame.contentWindow.postMessage({type: 'pos-coa-grid', journal: sale.journal, accounts: data.coa_accounts},
                '*', [channel.port2]);
        }, {once: true});
        channel.port1.onmessage = async event => {
            if (!coaDialog.open || !page.isConnected) return;
            const message = event.data;
            if (message.type === 'ready') {
                coaLoading.hidden = true;
                frame.hidden = false;
                channel.port1.postMessage({type: 'resize'});
            } else if (message.type === 'load-error') {
                status.textContent = 'Grid COA gagal dimuat. Tutup dialog dan coba kembali.';
            } else if (message.type === 'close' && !savingCoa) {
                coaDialog.close();
            } else if (message.type === 'save' && !savingCoa) {
                savingCoa = true;
                const values = new FormData();
                values.set('action', 'edit_coa');
                values.set('id', id);
                values.set('revision', sale.revision);
                values.set('journal', JSON.stringify(message.lines));
                values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
                try {
                    const result = await request('', values);
                    coaDialog.close();
                    await load(result.message, historyRange, true, historyPage);
                } catch (failure) {
                    channel.port1.postMessage({type: 'save-error', message: failure.message});
                } finally {
                    savingCoa = false;
                }
            }
        };
        frame.src = 'pos-coa-grid.php';
        coaFrame.replaceChildren(frame);
        coaDialog.showModal();
    }

    async function deleteSale(record, id) {
        const payment = record.bill_payment;
        const details = payment ? ' Jurnal penjualan dan pembayaran ' + payment.document_number + ' ikut dihapus.'
            : ' Jurnal dan data terkait ikut dihapus.';
        if (!window.confirm('Hapus penjualan ' + record.document_number + '?' + details)) return;
        const values = new FormData();
        values.set('action', 'delete_sale');
        values.set('id', id);
        values.set('revision', record.revision);
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        const result = await request('', values);
        await load(result.message, historyRange, false, historyPage);
    }

    function renderSales(records) {
        const sales = select('[data-sales]');
        sales.replaceChildren();
        records.forEach((sale, index) => {
            const row = sales.insertRow();
            row.classList.toggle('k-alt', index % 2 === 1);
            const actions = row.insertCell();
            actions.append(recordButton(sale, 'Lihat', detail),
                journalPreviewButton('pos', sale.document_number, [sale.journal_id, sale.collection_journal_id]));
            if (data.can_open_journal && sale.journal_id) {
                const link = document.createElement('a');
                link.className = 'secondary coa-download';
                link.textContent = 'Jurnal Umum';
                link.href = '#jurnal?' + new URLSearchParams({
                    date_from: sale.sale_date, date_to: sale.sale_date, source: 'POS', document: sale.document_number
                });
                actions.append(' ', link);
            }
            if (data.can_edit_sales && sale.journal_id) {
                actions.append(' ', recordButton(sale, 'Edit', record => startSale({...record, id: sale.id})),
                    ' ', recordButton(sale, 'Hapus', record => deleteSale(record, sale.id)));
                if (data.coa_accounts.length) {
                    actions.append(' ', recordButton(sale, 'Edit COA', record => openCoaEditor(record, sale.id)));
                }
            }
            const dpp = scaled(sale.dpp, 2);
            const tax = scaled(sale.ppn, 2);
            const account = [sale.debit_account_code, sale.debit_account_name].filter(Boolean).join(' — ');
            cells(row, [sale.document_number, sale.sale_date, typeLabels[sale.sale_type] || sale.sale_type, sale.customer_name,
                categoryLabels[sale.customer_category] || sale.customer_category || '—', sale.customer_pkp_status || '—',
                sale.sales_account_code || '—', sale.payment_method, sale.transaction_description || '—',
                money(dpp), money(tax), money(scaled(sale.gross, 2)), money(wholeRupiah(scaled(sale.hpp, 2))),
                account || '—', sale.bill_status, sale.due_date || '—', sale.unit_name || '—']);
            let billLabel = '';
            if (sale.bill_status === 'OPEN') billLabel = 'Terima Piutang';
            if (sale.bill_status === 'PENDING' && data.can_settle) billLabel = 'Catat Settlement';
            if (sale.bill_document_number) billLabel = sale.payment_method === 'QRIS' ? 'Lihat Settlement' : 'Lihat Penerimaan';
            if (billLabel) {
                const status = row.cells[15];
                status.classList.add('pos-bill-status');
                status.append(recordButton(sale, billLabel, record => openBill(record, sale)));
            }
        });
    }
    async function load(message = '', range = null, historyOnly = false, pageNumber = 1, size = historySize) {
        const current = ++listRequest;
        retry.hidden = true;
        previous.disabled = next.disabled = pageSize.disabled = true;
        feedback.textContent = 'Memuat POS…';
        const params = new URLSearchParams();
        if (range) {
            params.set('date_from', range.start);
            params.set('date_to', range.end);
        }
        params.set('page', String(pageNumber));
        params.set('page_size', size);
        if (historyOnly) params.set('sales_only', '1');
        try {
            const result = await request('?' + params);
            if (!page.isConnected || current !== listRequest) return;
            if (!historyOnly) {
                data = result;
                items = new Map(data.items.map(item => [item.sku, item]));
                fields.unit.replaceChildren(...data.units.map(unit => new Option(unit.name, unit.code)));
                const customerCode = fields.customer_code.value;
                fields.customer_code.replaceChildren(new Option('Pilih customer', ''));
                data.customers.forEach(customer => fields.customer_code.add(new Option(customer.code + ' — ' + customer.name, customer.code)));
                if (data.customers.some(customer => customer.code === customerCode)) fields.customer_code.value = customerCode;
                newSale.disabled = false;
                manageStock.hidden = !data.can_manage_stock;
                syncAmounts.hidden = !data.can_edit_sales;
                update();
            }
            historyRange = { start: result.date_from, end: result.date_to };
            dateFrom.value = historyRange.start;
            dateTo.value = historyRange.end;
            historyPage = result.page;
            historyPages = result.pages;
            historySize = String(result.page_size);
            select('[data-history-page]').textContent = 'Halaman ' + historyPage + ' dari ' + historyPages;
            const first = (historyPage - 1) * result.page_size + 1;
            const last = first + result.sales.length - 1;
            select('[data-history-count]').textContent = result.total ? `${first}–${last} dari ${result.total} penjualan` : '0 penjualan';
            exportLink.href = 'pos.php?' + new URLSearchParams({export: 'xlsx', date_from: historyRange.start, date_to: historyRange.end});
            exportLink.hidden = false;
            renderSales(result.sales);
            feedback.textContent = [message, result.sales.length ? '' : 'Belum ada penjualan pada rentang ini.',
                items.size ? '' : missingItemPrices].filter(Boolean).join(' ');
        } catch (failure) {
            if (!page.isConnected || current !== listRequest) return;
            feedback.textContent = [message, failure.message].filter(Boolean).join(' ');
            retry.hidden = historyOnly;
        } finally {
            if (current === listRequest) {
                previous.disabled = historyPage <= 1;
                next.disabled = historyPage >= historyPages;
                pageSize.value = historySize;
                pageSize.disabled = !historyRange;
            }
        }
    }
    syncAmounts.addEventListener('click', async () => {
        syncAmounts.disabled = true;
        try {
            const impact = await request('?sync_sale_amounts=1');
            if (!page.isConnected) return;
            if (!Number(impact.sales)) {
                feedback.textContent = 'Seluruh penjualan sudah memakai HPP dan PPN yang sesuai.';
                return;
            }
            const payments = Number(impact.payments)
                ? ' Bruto, neto, dan jurnal ' + impact.payments + ' pembayaran terkait ikut diperbarui.'
                : '';
            const summary = impact.sales + ' penjualan akan diperbarui dari seluruh riwayat. HPP akan disinkronkan pada ' +
                impact.hpp + ' penjualan. PPN dan bruto akan diperbarui pada ' + impact.ppn + ' penjualan.';
            if (!window.confirm(summary + ' Jurnal dan tagihan terkait ikut disesuaikan.' + payments)) return;
            const values = new FormData();
            values.set('action', 'sync_sale_amounts');
            for (const key of ['sales', 'hpp', 'ppn', 'payments']) values.set(key, impact[key]);
            values.set('confirm', '1');
            values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
            feedback.textContent = 'Menyinkronkan HPP dan PPN penjualan…';
            const result = await request('', values);
            await load(result.message, historyRange, false, historyPage);
        } catch (failure) {
            feedback.textContent = failure.message;
        } finally {
            syncAmounts.disabled = false;
        }
    });
    addLine.addEventListener('click', () => addItem().focus());
    refreshItems.addEventListener('click', async () => {
        refreshingItems = true;
        update();
        try {
            const result = await request('?items_only=1');
            items = new Map(result.items.map(item => [item.sku, item]));
            for (const row of lines.rows) {
                const control = row.querySelector('[data-sku]');
                populateItemOptions(control, control.value, row.originalLine);
            }
            if (items.size && !lines.rows.length && !editingSale) addItem();
            error.textContent = items.size ? 'Daftar barang diperbarui. Periksa kembali harga dan rincian.' : '';
            await loadSaleStock(true);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            refreshingItems = false;
            update();
        }
    });
    form.addEventListener('input', event => {
        if (!data) return;
        if (event.target === fields.unit || event.target === fields.sale_date) loadSaleStock();
        update();
    });
    billFields.fee.addEventListener('input', event => {
        formatIdrInput(event, 18);
        updateBillNet();
    });
    coaClose.addEventListener('click', () => coaDialog.close());
    coaDialog.addEventListener('cancel', event => { if (savingCoa) event.preventDefault(); });
    coaDialog.addEventListener('close', () => {
        coaChannel?.close();
        coaFrame.replaceChildren();
    });
    billClose.addEventListener('click', () => billDialog.close());
    billDialog.addEventListener('cancel', event => { if (billSave.disabled) event.preventDefault(); });
    billForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!bill || bill.sale.bill_payment || billSave.disabled) return;
        const date = billFields.payment_date.value;
        const fee = bill.qris ? parseIdrInput(billFields.fee.value, 18) : '0';
        if (date < bill.sale.sale_date || date > data.today) {
            billError.textContent = 'Tanggal harus di antara tanggal penjualan dan hari ini.';
            return;
        }
        if (!fee || scaled(fee, 2) >= bill.gross) {
            billError.textContent = 'Potongan MDR harus lebih kecil dari nilai tagihan.';
            return;
        }
        const values = new FormData(billForm);
        values.set('action', bill.qris ? 'settle_qris' : 'receive_ar');
        values.set('id', bill.row.id);
        values.set('fee', fee);
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        billError.textContent = '';
        billSave.disabled = billClose.disabled = true;
        try {
            const result = await request('', values);
            billDialog.close();
            await load(result.message, historyRange, false, historyPage);
        } catch (failure) {
            billError.textContent = failure.message;
        } finally {
            billSave.disabled = billClose.disabled = false;
        }
    });
    retry.addEventListener('click', () => load());
    history.addEventListener('submit', event => {
        event.preventDefault();
        if (!data || saving) return;
        if (dateFrom.value > dateTo.value) {
            feedback.textContent = 'Tanggal awal tidak boleh melewati tanggal akhir.';
            return;
        }
        load('', { start: dateFrom.value, end: dateTo.value }, true);
    });
    previous.addEventListener('click', () => { if (!saving) load('', historyRange, true, historyPage - 1); });
    next.addEventListener('click', () => { if (!saving) load('', historyRange, true, historyPage + 1); });
    pageSize.addEventListener('change', () => load('', historyRange, true, 1, pageSize.value));
    newSale.addEventListener('click', () => startSale());
    again.addEventListener('click', () => startSale());
    cancelSale.addEventListener('click', () => saleDialog.close());
    done.addEventListener('click', () => saleDialog.close());
    saleDialog.addEventListener('cancel', event => { if (saving && !form.hidden) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (save.disabled || saving || refreshingItems) return;
        const details = Array.from(lines.rows, row => {
            const sku = row.querySelector('[data-sku]').value;
            const quantity = decimalQuantity(row.querySelector('[data-quantity]').value);
            const line = {sku, quantity, revision: String(items.get(sku)?.revision ?? '')};
            if (editingSale) {
                const original = row.originalLine;
                const cost = row.querySelector('[data-cost] input').value.trim();
                line.line_number = original?.sku === sku ? Number(original.line_number) : 0;
                line.unit_price = parseIdrInput(row.querySelector('[data-price] input').value, 9);
                const enteredCost = editCost(row);
                if (enteredCost !== null || !line.line_number) line.unit_cost = enteredCost ?? cost;
                if (scaled(line.unit_price, 2) === 0n || (cost && enteredCost === '')) line.invalidPrice = true;
            }
            return line;
        });
        if (details.some(line => !line.sku || (!line.line_number && !line.revision) || scaled(line.quantity, 3) === 0n)) {
            error.textContent = 'Pilih barang dan isi jumlah lebih dari nol dengan maksimal tiga desimal.';
            return;
        }
        if (details.some(line => line.invalidPrice)) {
            error.textContent = 'Periksa harga jual dan HPP setiap barang.';
            return;
        }
        if (!editingSale && new Set(details.map(line => line.sku)).size !== details.length) {
            error.textContent = 'Setiap barang hanya boleh dipilih satu kali. Gabungkan jumlah pada baris yang sama.';
            return;
        }
        if (!fields.transaction_description.value.trim()) {
            error.textContent = 'Isi keterangan transaksi.';
            return;
        }
        const values = new FormData(form);
        values.set('lines', JSON.stringify(details));
        if (editingSale) {
            values.set('action', 'edit_sale');
            values.set('id', editingSale.id);
            values.set('revision', editingSale.revision);
        } else {
            values.set('request_key', key);
        }
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        error.textContent = '';
        saving = true;
        cancelSale.disabled = true;
        update();
        try {
            const result = await request('', values);
            if (!page.isConnected) return;
            const date = values.get('sale_date');
            const range = date >= historyRange.start && date <= historyRange.end ? historyRange : { start: date, end: date };
            if (editingSale) {
                saleDialog.close();
                await load(result.message, range, false, range === historyRange ? historyPage : 1);
                return;
            }
            saleTitle.textContent = 'Penjualan tersimpan';
            saleNumber.textContent = result.document_number;
            again.disabled = true;
            form.hidden = true;
            success.hidden = false;
            saleNumber.parentElement.focus();
            await load('', range);
        } catch (failure) {
            error.textContent = failure.message;
            loadSaleStock(true);
        } finally {
            saving = false;
            cancelSale.disabled = false;
            again.disabled = false;
            if (data) update();
        }
    });
    load();
}
