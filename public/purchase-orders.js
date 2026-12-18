function renderPurchaseOrders(view) {
    const dateField = (name, label, required = false) => `
        <div class="iso-date-field">
            <label for="po-${name}">${label}</label>
            <div class="iso-date-control">
                <input type="text" id="po-${name}" name="${name}" placeholder="YYYY-MM-DD" title="Format YYYY-MM-DD"
                    pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" autocomplete="off"${required ? ' required' : ''}>
                <input type="date" tabindex="-1" aria-hidden="true" class="iso-date-native">
                <button type="button" class="secondary" aria-label="Buka kalender ${label}" hidden>
                    <i class="fa-solid fa-calendar-days" aria-hidden="true"></i>
                </button>
            </div>
        </div>`;
    view.innerHTML = `
        <div class="coa-heading"><h2>Purchase Order (PO)</h2><div class="coa-actions">
            <a class="secondary coa-download" href="#pembelian/penerimaan-tanpa-po" data-direct-receipts hidden>Penerimaan Barang Tanpa PO</a>
            <button type="button" class="primary" data-add disabled>Buat PO Draft</button>
        </div></div>
        <form class="coa-toolbar po-filters" aria-label="Filter PO" data-filters>
            <label>Pencarian<input type="search" maxlength="160" placeholder="Nomor PO, BAPB, atau supplier"></label>
            ${dateField('date_from', 'Tanggal awal')}
            ${dateField('date_to', 'Tanggal akhir')}
            <label>Status PO<select name="status" disabled><option value="">Semua status</option></select></label>
            <button type="submit" class="primary">Cari</button>
            <button type="button" class="secondary" data-reset-filter>Reset</button>
        </form>
        <p class="muted" role="status"></p>
        <div class="k-widget k-grid po-grid" data-grid>
            <div class="po-grid-content purchase-order-grid-content" tabindex="0" role="region" aria-label="Daftar PO">
                <table><thead class="k-grid-header"><tr>
                    <th class="k-header" scope="col">Aksi</th>
                    <th class="k-header" scope="col">No. PO</th><th class="k-header" scope="col">Tanggal PO</th>
                    <th class="k-header" scope="col">No. BAPB</th>
                    <th class="k-header" scope="col">Supplier</th><th class="k-header" scope="col">Unit usaha</th><th class="k-header" scope="col">Status</th>
                    <th class="k-header" scope="col">DPP</th><th class="k-header" scope="col">Estimasi PPN</th>
                    <th class="k-header" scope="col">Total</th>
                </tr></thead><tbody data-orders></tbody></table>
            </div>
            <nav class="k-pager-wrap k-grid-pager po-pager" aria-label="Halaman daftar PO">
                <button type="button" class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base" data-previous disabled>Sebelumnya</button>
                <span data-page-info>Halaman 1 dari 1</span>
                <button type="button" class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base" data-next disabled>Berikutnya</button>
                <label>Baris per halaman
                    <select data-page-size><option value="10">10</option><option value="20">20</option><option value="50">50</option></select>
                </label>
            </nav>
        </div>
        <button type="button" class="secondary" data-retry hidden>Coba lagi</button>
        <dialog class="coa-dialog po-dialog" aria-labelledby="po-editor-title">
            <h2 id="po-editor-title"></h2>
            <form>
                <div class="coa-form">
                    ${dateField('document_date', 'Tanggal PO', true)}
                    <label>Supplier<select name="supplier_code" required></select></label>
                    <label>Unit usaha<select name="unit" required></select></label>
                    <label>Catatan<input name="notes" maxlength="500"></label>
                </div>
                <button type="button" class="secondary" data-add-line>Tambah baris barang</button>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian barang PO">
                    <table class="coa-table po-lines"><thead><tr>
                        <th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Jumlah</th>
                        <th scope="col">Harga satuan (Rp)</th><th scope="col">Subtotal</th><th scope="col">Aksi</th>
                    </tr></thead><tbody data-lines></tbody></table>
                </div>
                <div class="coa-totals">
                    <div><span>DPP</span><strong data-dpp></strong></div>
                    <div><span>Estimasi PPN</span><strong data-ppn></strong></div>
                    <div><span>Estimasi total</span><strong data-total></strong></div>
                </div>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-cancel>Tutup</button>
                    <button type="submit" class="primary">Simpan draf</button>
                </div>
            </form>
        </dialog>
        <dialog class="coa-dialog po-dialog" data-receipt aria-labelledby="po-receipt-title">
            <h2 id="po-receipt-title"></h2>
            <p class="muted" data-receipt-order></p>
            <form>
                <div class="coa-form">
                    <label>No. BAPB<input data-receipt-number readonly></label>
                    ${dateField('receipt_date', 'Tanggal penerimaan', true)}
                    <label>No. surat jalan (opsional)<input name="delivery_note" maxlength="80"></label>
                </div>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Barang diterima">
                    <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Barang</th>
                        <th scope="col">Satuan</th><th scope="col">Qty PO</th><th scope="col">Qty Terima</th><th scope="col">DPP Terima</th>
                    </tr></thead><tbody data-received-lines></tbody></table>
                </div>
                <p data-receipt-total></p>
                <p class="muted" data-receipt-hint>Satu BAPB per PO. Periksa Qty Terima sebelum menyimpan.</p>
                <section data-receipt-journal hidden>
                    <h3>Jurnal penerimaan</h3>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Jurnal penerimaan">
                        <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Akun</th><th scope="col">Debit</th>
                            <th scope="col">Kredit</th></tr></thead><tbody></tbody></table>
                    </div>
                </section>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-close-receipt>Tutup</button>
                    <button type="submit" class="primary">Simpan penerimaan</button>
                </div>
            </form>
        </dialog>
        <dialog class="coa-dialog po-dialog" data-return aria-labelledby="po-return-title">
            <h2 id="po-return-title">Retur barang</h2>
            <p class="muted" data-return-order></p>
            <form>
                <div class="coa-form">
                    ${dateField('return_date', 'Tanggal retur', true)}
                    <label>Alasan retur<input name="notes" maxlength="200" required></label>
                </div>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Barang diretur">
                    <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Barang</th><th scope="col">Satuan</th>
                        <th scope="col">Qty Terima</th><th scope="col">Sudah Retur</th>
                        <th scope="col">Sisa Qty Terima</th><th scope="col">Qty Retur</th>
                    </tr></thead><tbody data-return-lines></tbody></table>
                </div>
                <p>DPP retur <strong data-return-total></strong></p>
                <p role="alert"></p>
                <div class="coa-actions"><button type="submit" class="primary">Simpan retur</button></div>
            </form>
            <section data-return-history></section>
            <div class="coa-actions"><button type="button" class="secondary" data-close-return>Tutup</button></div>
        </dialog>
        <dialog class="coa-dialog po-dialog" data-invoice aria-labelledby="po-invoice-title">
            <h2 id="po-invoice-title"></h2>
            <p class="muted" data-invoice-order></p>
            <form>
                <div class="coa-form">
                    ${dateField('invoice_date', 'Tanggal invoice', true)}
                    <label>No. invoice supplier<input name="supplier_invoice_number" maxlength="80" required></label>
                    <label data-tax-field>No. e-Faktur<input name="tax_invoice_number" maxlength="80"></label>
                    <label data-invoice-amount>Total invoice supplier (Rp)</label>
                </div>
                <p class="muted" data-due-date></p>
                <div class="coa-scroll" tabindex="0" role="region" aria-label="Rincian pencocokan invoice">
                    <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Barang</th><th scope="col">Satuan</th>
                        <th scope="col">Qty PO</th><th scope="col">Qty Terima</th><th scope="col">Sudah Retur</th>
                        <th scope="col" data-invoice-return-heading>Retur tambahan</th>
                    </tr></thead><tbody data-invoice-lines></tbody></table>
                </div>
                <div class="coa-totals">
                    <div><span>DPP BAPB</span><strong data-invoice-receipt></strong></div>
                    <div><span>DPP retur</span><strong data-invoice-return></strong></div>
                    <div><span>DPP netto</span><strong data-invoice-net></strong></div>
                    <div><span>PPN Masukan</span><strong data-invoice-tax></strong></div>
                    <div><span>Total hasil pencocokan</span><strong data-invoice-total></strong></div>
                </div>
                <p data-invoice-difference role="status" hidden></p>
                <section data-invoice-adjustments hidden>
                    <h3>Alokasi selisih invoice</h3>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Alokasi selisih invoice">
                        <table class="coa-table po-lines"><thead><tr>
                            <th scope="col">Akun COA</th><th scope="col">Nominal (Rp)</th><th scope="col">Aksi</th>
                        </tr></thead><tbody></tbody></table>
                    </div>
                    <button type="button" class="secondary" data-add-adjustment>Tambah baris</button>
                </section>
                <section data-invoice-journal hidden>
                    <h3>Jurnal invoice</h3>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Jurnal invoice">
                        <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Akun</th><th scope="col">Debit</th>
                            <th scope="col">Kredit</th></tr></thead><tbody></tbody></table>
                    </div>
                </section>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-close-invoice>Tutup</button>
                    <button type="submit" class="primary">Simpan invoice</button>
                </div>
            </form>
        </dialog>
        <dialog class="coa-dialog po-dialog" data-payment aria-labelledby="po-payment-title">
            <h2 id="po-payment-title"></h2>
            <p class="muted" data-payment-order></p>
            <form>
                <div class="coa-form">
                    <label>No. pelunasan<input data-payment-number readonly></label>
                    ${dateField('payment_date', 'Tanggal pelunasan', true)}
                    <label data-payment-account>Akun kas atau bank<select name="account_code"></select></label>
                    <label>Referensi pembayaran (opsional)<input name="payment_reference" maxlength="80"></label>
                </div>
                <div class="coa-totals">
                    <div><span>Total pelunasan</span><strong data-payment-total></strong></div>
                </div>
                <section data-payment-journal hidden>
                    <h3>Jurnal pelunasan</h3>
                    <div class="coa-scroll" tabindex="0" role="region" aria-label="Jurnal pelunasan">
                        <table class="coa-table po-receipt-lines"><thead><tr><th scope="col">Akun</th><th scope="col">Debit</th>
                            <th scope="col">Kredit</th></tr></thead><tbody></tbody></table>
                    </div>
                </section>
                <p role="alert"></p>
                <div class="coa-actions">
                    <button type="button" class="secondary" data-close-payment>Tutup</button>
                    <button type="submit" class="primary">Simpan pelunasan</button>
                </div>
            </form>
        </dialog>
        <dialog class="coa-dialog po-actions-dialog" id="po-actions-dialog" aria-labelledby="po-actions-title">
            <h2 id="po-actions-title"></h2>
            <div class="po-action-list" data-order-actions></div>
            <form class="coa-actions" method="dialog">
                <button type="submit" class="secondary">Tutup</button>
            </form>
        </dialog>
        <dialog class="k-widget k-window k-dialog kendo-confirm" data-cancel-po role="alertdialog"
            aria-labelledby="po-cancel-title" aria-describedby="po-cancel-message">
            <form method="dialog">
                <div class="k-window-titlebar k-dialog-titlebar">
                    <h2 class="k-window-title k-dialog-title" id="po-cancel-title">Batalkan PO</h2>
                </div>
                <p class="k-window-content k-dialog-content" id="po-cancel-message"></p>
                <div class="k-dialog-buttongroup k-actions k-hstack k-justify-content-end">
                    <button class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-base"
                        type="submit" value="close" autofocus>Kembali</button>
                    <button class="k-button k-button-md k-rounded-md k-button-solid k-button-solid-primary"
                        type="submit" value="cancel-po">Batalkan PO</button>
                </div>
            </form>
        </dialog>`;
    const select = selector => view.querySelector(selector);
    const filters = select('[data-filters]');
    const search = select('input[type="search"]');
    const dateFrom = filters.elements.date_from;
    const dateTo = filters.elements.date_to;
    const statusFilter = filters.elements.status;
    const grid = select('[data-grid]');
    const previous = select('[data-previous]');
    const next = select('[data-next]');
    const pageSize = select('[data-page-size]');
    const pageInfo = select('[data-page-info]');
    const feedback = select('[role="status"]');
    const dialog = select('dialog');
    const receiptDialog = select('[data-receipt]');
    const receiptForm = receiptDialog.querySelector('form');
    const receiptSubmit = receiptForm.querySelector('[type="submit"]');
    const receiptClose = receiptForm.querySelector('[data-close-receipt]');
    const receiptError = receiptForm.querySelector('[role="alert"]');
    const returnDialog = select('[data-return]');
    const returnForm = returnDialog.querySelector('form');
    const returnSubmit = returnForm.querySelector('[type="submit"]');
    const returnClose = select('[data-close-return]');
    const returnError = returnForm.querySelector('[role="alert"]');
    const invoiceDialog = select('[data-invoice]');
    const invoiceForm = invoiceDialog.querySelector('form');
    const invoiceSubmit = invoiceForm.querySelector('[type="submit"]');
    const invoiceClose = invoiceForm.querySelector('[data-close-invoice]');
    const invoiceError = invoiceForm.querySelector('[role="alert"]');
    const invoiceFields = invoiceForm.elements;
    const invoiceDifference = select('[data-invoice-difference]');
    const invoiceAdjustments = select('[data-invoice-adjustments]');
    const adjustmentRows = invoiceAdjustments.querySelector('tbody');
    const addAdjustment = select('[data-add-adjustment]');
    const paymentDialog = select('[data-payment]');
    const paymentForm = paymentDialog.querySelector('form');
    const paymentSubmit = paymentForm.querySelector('[type="submit"]');
    const paymentClose = paymentForm.querySelector('[data-close-payment]');
    const paymentError = paymentForm.querySelector('[role="alert"]');
    const paymentFields = paymentForm.elements;
    const actionsDialog = select('#po-actions-dialog');
    const actionsTitle = select('#po-actions-title');
    const actions = select('[data-order-actions]');
    const confirmation = select('[data-cancel-po]');
    const form = dialog.querySelector('form');
    const fields = form.elements;
    const orders = select('[data-orders]');
    const lines = select('[data-lines]');
    const add = select('[data-add]');
    const addLine = select('[data-add-line]');
    const retry = select('[data-retry]');
    const cancel = select('[data-cancel]');
    const save = form.querySelector('[type="submit"]');
    const error = select('[role="alert"]');
    const format = new Intl.NumberFormat('id-ID', {
        style: 'currency', currency: 'IDR', minimumFractionDigits: 0, maximumFractionDigits: 0
    });
    const statusLabels = {
        DRAFT_PO: 'Draf', RECEIVED_GR: 'Barang diterima', INVOICED: 'Difakturkan', PAID: 'Lunas', CANCELLED: 'Dibatalkan'
    };
    Object.entries(statusLabels).forEach(([status, label]) => statusFilter.add(new Option(label, status)));
    let data;
    let editing;
    let opening = false;
    let pendingCancel;
    let cancelling = false;
    let listRequest = 0;
    let searchTimer;
    let requestedPage = 1;
    let requestedCurrentMonth = false;
    let receiving;
    let returning;
    let invoicing;
    let paying;

    function validDate(value) {
        if (!/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/.test(value)) return false;
        const date = new Date(value + 'T00:00:00Z');
        return Number.isFinite(date.getTime()) && date.toISOString().slice(0, 10) === value;
    }

    view.querySelectorAll('.iso-date-control').forEach(control => {
        const input = control.querySelector('[type="text"]');
        const calendar = control.querySelector('[type="date"]');
        const toggle = control.querySelector('button');
        if (typeof calendar.showPicker !== 'function') return;
        toggle.hidden = false;
        toggle.addEventListener('click', () => {
            calendar.value = validDate(input.value) ? input.value : '';
            calendar.showPicker();
        });
        calendar.addEventListener('change', () => {
            input.value = calendar.value;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
    });

    function scaled(value, digits) {
        if (!/^\d+(?:\.\d+)?$/.test(value)) return 0n;
        const [whole, fraction = ''] = value.split('.');
        if (fraction.length > digits) return 0n;
        return BigInt(whole + fraction.padEnd(digits, '0'));
    }

    function currency(cents) {
        const fraction = cents % 100n;
        return format.format(cents / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
    }

    function priceDecimal(value, maxDigits = 9) {
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/.test(value)) return '';
        const decimal = value.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
        return decimal.split('.')[0].length <= maxDigits ? decimal : '';
    }

    function quantityDecimal(value, allowZero = false) {
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,3})?$/.test(value)) return '';
        const decimal = value.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
        return decimal.split('.')[0].length <= 6 && (allowZero || scaled(decimal, 3) > 0n) ? decimal : '';
    }

    function groupDecimal(value) {
        const [whole, fraction] = value.split(',');
        const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        return fraction === undefined ? grouped : grouped + ',' + fraction;
    }

    function formatDecimalEntry(input, value, maxDigits, fractionDigits) {
        const digits = value.replace(/\./g, '');
        if (!/^\d*(?:,\d*)?$/.test(digits)) return;
        const [whole, fraction = ''] = digits.split(',');
        if (whole.length > maxDigits || fraction.length > fractionDigits) return;
        const formatted = groupDecimal(digits.startsWith(',') ? '0' + digits : digits);
        const raw = input.value;
        if (raw === formatted) return;
        const end = input.selectionStart === raw.length;
        const offset = raw.slice(0, input.selectionStart).replace(/\./g, '').length;
        input.value = formatted;
        let caret = 0;
        let passed = 0;
        while (caret < formatted.length && passed < offset) {
            if (formatted[caret++] !== '.') passed++;
        }
        input.setSelectionRange(end ? formatted.length : caret, end ? formatted.length : caret);
    }

    async function request(suffix = '', values) {
        const response = await fetch('purchase-orders.php' + suffix, values
            ? { method: 'POST', body: values } : { cache: 'no-store' });
        if (response.status === 401) location.replace('login.php');
        let result;
        try {
            result = await response.json();
        } catch (error) {
            if (!(error instanceof SyntaxError)) throw error;
            throw new Error('Respons server Pembelian Toko tidak valid. Muat ulang halaman dan periksa daftar PO sebelum mencoba lagi.');
        }
        if (!response.ok) throw new Error(result.error);
        return result;
    }

    async function cancelOrder(order) {
        cancelling = true;
        const values = new FormData();
        values.set('action', 'cancel');
        values.set('id', order.id);
        values.set('revision', String(order.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        try {
            const result = await request('', values);
            await load(result.message);
        } catch (failure) {
            feedback.textContent = failure.message;
        } finally {
            cancelling = false;
        }
    }

    function cancellationAction(order) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'secondary';
        button.textContent = 'Batalkan PO';
        button.setAttribute('aria-label', 'Batalkan ' + order.document_number);
        button.addEventListener('click', () => {
            if (cancelling) return;
            actionsDialog.close();
            pendingCancel = order;
            select('#po-cancel-message').textContent = 'Batalkan ' + order.document_number + '? PO ini tidak bisa diedit lagi.';
            confirmation.showModal();
        });
        return button;
    }

    function totals() {
        let dpp = 0n;
        for (const row of lines.rows) {
            const quantity = scaled(quantityDecimal(row.querySelector('[data-quantity]').value), 3);
            const price = scaled(priceDecimal(row.querySelector('[data-price]').value), 2);
            const subtotal = (quantity * price + 500n) / 1000n;
            row.querySelector('[data-subtotal]').textContent = currency(subtotal);
            dpp += subtotal;
        }
        const supplier = data.suppliers.find(row => row.code === fields.supplier_code.value);
        const rate = supplier?.pkp_status === 'PKP' ? scaled(data.ppn_rate, 6) : 0n;
        const ppn = (dpp * rate + 50000000n) / 100000000n;
        select('[data-dpp]').textContent = currency(dpp);
        select('[data-ppn]').textContent = currency(ppn);
        select('[data-total]').textContent = currency(dpp + ppn);
        addLine.disabled = lines.rows.length >= 100 || data.items.length === 0;
    }

    function numberInput(label, key, step, max, value) {
        const input = document.createElement('input');
        input.type = 'number';
        input.dataset[key] = '';
        input.setAttribute('aria-label', label);
        input.min = input.step = step;
        input.max = max;
        input.value = value;
        input.required = true;
        return input;
    }

    function formatQuantity(value) {
        const [whole, fraction = ''] = value.split('.');
        return groupDecimal(whole + ',' + fraction.replace(/0+$/, '').padEnd(2, '0'));
    }

    function quantityInput(value, { key = 'quantity', label = 'Jumlah', allowZero = false, max = '999999.999' } = {}) {
        const input = document.createElement('input');
        input.type = 'text';
        input.inputMode = 'decimal';
        input.dataset[key] = '';
        input.setAttribute('aria-label', label);
        input.required = true;
        input.value = formatQuantity(value);
        input.addEventListener('input', event => {
            const paste = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
            const localized = paste ? input.value.trim() : input.value;
            if (!paste || quantityDecimal(localized, allowZero)) formatDecimalEntry(input, localized, 6, 3);
            const decimal = quantityDecimal(input.value, allowZero);
            let message = '';
            if (input.value && (!decimal || scaled(decimal, 3) > scaled(max, 3))) {
                const min = allowZero ? '0' : '0,001';
                message = 'Masukkan jumlah antara ' + min + ' dan ' + formatQuantity(max) + '. Gunakan koma untuk desimal.';
            }
            input.setCustomValidity(message);
        });
        input.addEventListener('blur', () => {
            const decimal = quantityDecimal(input.value, allowZero);
            if (decimal) input.value = formatQuantity(decimal);
        });
        return input;
    }

    function priceInput(value, maxDigits = 9, allowZero = false) {
        const input = document.createElement('input');
        input.type = 'text';
        input.inputMode = 'decimal';
        input.dataset.price = '';
        input.required = true;
        if (!allowZero) input.setAttribute('aria-label', 'Harga satuan dalam rupiah');
        input.placeholder = 'Contoh: 12.500,50';
        input.value = groupDecimal(value.replace('.', ','));
        input.addEventListener('input', event => {
            const raw = input.value;
            const paste = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
            const localized = paste ? raw.trim().replace(/^Rp\s*/i, '') : raw;
            if (!paste || priceDecimal(localized, maxDigits)) formatDecimalEntry(input, localized, maxDigits, 2);
            const price = priceDecimal(input.value, maxDigits);
            const valid = price && (allowZero || scaled(price, 2) > 0n);
            input.setCustomValidity(!input.value || valid ? '' :
                'Masukkan nominal rupiah yang valid. Gunakan koma untuk desimal.');
        });
        return input;
    }

    function appendLine(line = null) {
        const row = lines.insertRow();
        const item = document.createElement('select');
        item.dataset.sku = '';
        item.setAttribute('aria-label', 'Barang');
        item.required = true;
        item.add(new Option('Pilih barang', ''));
        const choices = new Map(data.items.map(entry => [entry.sku, entry]));
        if (line) choices.set(line.sku, line);
        choices.forEach(entry => item.add(new Option(entry.sku + ' — ' + entry.item_name, entry.sku)));
        item.value = line ? line.sku : '';
        row.insertCell().append(item);
        const unit = row.insertCell();
        const updateUnit = () => { unit.textContent = choices.get(item.value)?.unit_code || '—'; };
        item.addEventListener('change', updateUnit);
        updateUnit();
        row.insertCell().append(quantityInput(line ? line.quantity : '1'));
        row.insertCell().append(priceInput(line ? line.unit_price : ''));
        row.insertCell().dataset.subtotal = '';
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = 'Hapus baris';
        remove.addEventListener('click', () => { row.remove(); totals(); });
        row.insertCell().append(remove);
    }

    function open(order) {
        editing = order;
        error.textContent = '';
        const locked = Boolean(order && order.status !== 'DRAFT_PO');
        select('#po-editor-title').textContent = order ? order.document_number : 'Buat PO Draft';
        fields.document_date.value = order ? order.document_date : data.today;
        fields.supplier_code.replaceChildren(new Option('Pilih supplier', ''));
        data.suppliers.forEach(row => fields.supplier_code.add(new Option(row.code + ' — ' + row.name, row.code)));
        fields.supplier_code.value = order ? order.supplier_code : '';
        fields.unit.replaceChildren(new Option('Pilih unit', ''), ...data.units.map(unit => new Option(unit.name, unit.code)));
        fields.unit.value = order ? order.unit_code : '';
        fields.notes.value = order ? order.notes : '';
        lines.replaceChildren();
        if (order) order.lines.forEach(appendLine);
        else appendLine();
        totals();
        for (const control of form.querySelectorAll('input, select, [data-lines] button, .iso-date-control button')) {
            control.disabled = locked;
        }
        addLine.hidden = save.hidden = locked;
        dialog.showModal();
    }

    function openReceipt(order) {
        const receipt = order.receipt;
        if (!receipt && order.status !== 'DRAFT_PO') {
            feedback.textContent = 'Data penerimaan berubah. Muat ulang daftar PO.';
            return;
        }
        receiving = order;
        receiptError.textContent = '';
        select('#po-receipt-title').textContent = receipt ? 'Detail BAPB' : 'Buat BAPB';
        select('[data-receipt-order]').textContent = order.document_number + ' · ' + order.supplier_name;
        receiptForm.elements.receipt_date.value = receipt ? receipt.receipt_date : data.today;
        select('[data-receipt-number]').value = receipt ? receipt.document_number : 'Otomatis saat disimpan';
        receiptForm.elements.delivery_note.value = receipt ? receipt.delivery_note : '';
        for (const control of receiptForm.querySelectorAll('input, .iso-date-control button')) control.disabled = Boolean(receipt);
        receiptSubmit.hidden = Boolean(receipt);
        select('[data-receipt-hint]').hidden = Boolean(receipt);
        const body = select('[data-received-lines]');
        body.replaceChildren();
        order.lines.forEach(item => {
            const row = body.insertRow();
            [item.sku + ' — ' + item.item_name, item.unit_code, item.quantity]
                .forEach(value => { row.insertCell().textContent = value; });
            const quantity = row.insertCell();
            if (receipt) {
                quantity.textContent = item.received_quantity;
                row.insertCell().textContent = currency(scaled(item.received_dpp, 2));
            } else {
                const input = numberInput('Qty Terima untuk ' + item.sku, 'receivedQty', '0.001', item.quantity, item.quantity);
                input.min = '0';
                input.dataset.sku = item.sku;
                input.dataset.unitPrice = item.unit_price;
                quantity.append(input);
                row.insertCell();
            }
        });
        if (receipt) select('[data-receipt-total]').textContent = 'DPP penerimaan ' + currency(scaled(receipt.dpp, 2));
        else updateReceiptTotal();
        renderPostedJournal(select('[data-receipt-journal]'), receipt);
        receiptDialog.showModal();
    }

    function renderPostedJournal(journal, record) {
        journal.hidden = !record?.journal.length;
        const entries = journal.querySelector('tbody');
        entries.replaceChildren();
        if (record) record.journal.forEach(entry => {
            const row = entries.insertRow();
            [entry.account_code + ' — ' + entry.account_name, currency(scaled(entry.debit, 2)), currency(scaled(entry.credit, 2))]
                .forEach(value => { row.insertCell().textContent = value; });
        });
    }

    function updateReceiptTotal() {
        let total = 0n;
        receiptForm.querySelectorAll('[data-received-qty]').forEach(input => {
            const dpp = (scaled(input.value, 3) * scaled(input.dataset.unitPrice, 2) + 500n) / 1000n;
            input.closest('tr').lastElementChild.textContent = currency(dpp);
            total += dpp;
        });
        select('[data-receipt-total]').textContent = 'DPP penerimaan ' + currency(total);
    }

    function returnQuantityInput(item) {
        const input = quantityInput('0', {
            key: 'returnQty', label: 'Qty Retur untuk ' + item.sku, allowZero: true, max: item.returnable_quantity
        });
        input.dataset.sku = item.sku;
        input.dataset.unitPrice = item.unit_price;
        input.dataset.priorQuantity = item.prior_return_quantity;
        input.dataset.priorDpp = item.prior_return_dpp;
        return input;
    }

    function returnQuantities(form) {
        return Object.fromEntries(Array.from(form.querySelectorAll('[data-return-qty]'), input =>
            [input.dataset.sku, quantityDecimal(input.value, true)]));
    }

    function additionalReturnDpp(form) {
        return Array.from(form.querySelectorAll('[data-return-qty]')).reduce((total, input) => {
            const quantity = scaled(quantityDecimal(input.value, true), 3) + scaled(input.dataset.priorQuantity, 3);
            const cumulative = (quantity * scaled(input.dataset.unitPrice, 2) + 500n) / 1000n;
            return total + cumulative - scaled(input.dataset.priorDpp, 2);
        }, 0n);
    }

    function openReturn(order) {
        if (!order.receipt) {
            feedback.textContent = 'Data penerimaan berubah. Muat ulang daftar PO.';
            return;
        }
        returning = order;
        const canReturn = order.status === 'RECEIVED_GR' && data.can_return &&
            order.lines.some(line => scaled(line.returnable_quantity, 3) > 0n);
        const hasHistory = order.return_history.length > 0;
        select('#po-return-title').textContent = canReturn ? 'Retur barang' : 'Riwayat retur barang';
        select('[data-return-order]').textContent = order.document_number + ' · ' + order.receipt.document_number + ' · ' + order.supplier_name;
        returnError.textContent = '';
        returnForm.elements.return_date.value = data.today;
        returnForm.elements.notes.value = '';
        returnForm.hidden = !canReturn;
        const body = select('[data-return-lines]');
        body.replaceChildren();
        if (canReturn) order.lines.forEach(item => {
            const row = body.insertRow();
            [item.sku + ' — ' + item.item_name, item.unit_code, item.received_quantity, item.prior_return_quantity, item.returnable_quantity]
                .forEach(value => { row.insertCell().textContent = value; });
            row.insertCell().append(returnQuantityInput(item));
        });
        select('[data-return-total]').textContent = currency(0n);
        const history = select('[data-return-history]');
        history.replaceChildren();
        const title = document.createElement('h3');
        title.textContent = hasHistory ? 'Riwayat retur' : 'Belum ada retur dari BAPB ini.';
        history.append(title);
        let number;
        let details;
        for (const line of order.return_history) {
            if (number !== line.document_number) {
                number = line.document_number;
                const summary = document.createElement('p');
                summary.textContent = [number, line.return_date, line.notes, 'DPP ' + currency(scaled(line.dpp, 2))].join(' · ');
                details = document.createElement('ul');
                history.append(summary, details);
                if (line.journal_id) history.append(journalPreviewButton('pembelian', number, [line.journal_id]));
            }
            const item = document.createElement('li');
            item.textContent = line.sku + ' — ' + line.item_name + ' · ' + formatQuantity(line.quantity) + ' ' + line.unit_code +
                ' · ' + currency(scaled(line.line_dpp, 2));
            details.append(item);
        }
        returnDialog.showModal();
    }

    function invoiceTotals() {
        const original = scaled(invoicing.receipt.dpp, 2);
        const returned = scaled(invoicing.return_summary.dpp, 2) + additionalReturnDpp(invoiceForm);
        const net = original > returned ? original - returned : 0n;
        const rate = invoicing.pkp_status === 'PKP' ? scaled(invoicing.ppn_percent, 6) : 0n;
        const tax = (net * rate + 50000000n) / 100000000n;
        return [original, returned, net, tax, net + tax];
    }

    function renderInvoiceTotals(totals) {
        ['receipt', 'return', 'net', 'tax', 'total'].forEach((key, index) => {
            select('[data-invoice-' + key + ']').textContent = currency(totals[index]);
        });
    }

    function invoiceAdjustmentValues() {
        return Array.from(adjustmentRows.rows, row => ({
            account_code: row.querySelector('select').value,
            amount: priceDecimal(row.querySelector('input').value, 18)
        }));
    }

    function adjustmentTotal(values) {
        return values.reduce((sum, row) => sum + scaled(row.amount, 2), 0n);
    }

    function updateInvoiceDifference(matchedTotal) {
        const saved = invoicing.invoice;
        const amount = saved ? saved.total : priceDecimal(invoiceFields.invoice_total.value, 18);
        const difference = amount ? scaled(amount, 2) - matchedTotal : 0n;
        const magnitude = difference < 0n ? -difference : difference;
        invoiceDifference.hidden = difference === 0n;
        invoiceAdjustments.hidden = Boolean(saved) || difference === 0n;
        for (const control of adjustmentRows.querySelectorAll('select, input')) control.disabled = invoiceAdjustments.hidden;
        addAdjustment.disabled = adjustmentRows.rows.length >= 100 || !data.invoice_accounts.length;
        if (difference === 0n) return;

        const side = difference > 0n ? 'debit' : 'kredit';
        const summary = 'Selisih invoice ' + currency(magnitude) + ' di sisi ' + side + '.';
        if (saved) {
            invoiceDifference.textContent = summary;
            return;
        }
        const remaining = magnitude - adjustmentTotal(invoiceAdjustmentValues());
        invoiceDifference.textContent = summary + (remaining < 0n
            ? ' Kelebihan alokasi ' + currency(-remaining) + '.'
            : ' Sisa alokasi ' + currency(remaining) + '.');
    }

    function addInvoiceAdjustment() {
        const row = adjustmentRows.insertRow();
        const account = document.createElement('select');
        account.setAttribute('aria-label', 'Akun COA untuk selisih invoice');
        account.required = true;
        account.add(new Option('Pilih akun', ''));
        data.invoice_accounts.forEach(item => account.add(new Option(item.code + ' — ' + item.name, item.code)));
        row.insertCell().append(account);
        const amount = priceInput('', 18);
        amount.setAttribute('aria-label', 'Nominal selisih invoice');
        row.insertCell().append(amount);
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'secondary';
        remove.textContent = 'Hapus baris';
        remove.addEventListener('click', () => {
            row.remove();
            updateInvoiceDifference(invoiceTotals()[4]);
            addAdjustment.focus();
        });
        row.insertCell().append(remove);
        updateInvoiceDifference(invoiceTotals()[4]);
        account.focus();
    }

    function updateDueDate() {
        const date = invoiceFields.invoice_date.value;
        if (!validDate(date)) {
            select('[data-due-date]').textContent = '';
            return;
        }
        const due = new Date(date + 'T00:00:00Z');
        due.setUTCDate(due.getUTCDate() + Number(invoicing.payment_days));
        select('[data-due-date]').textContent = 'Jatuh tempo ' + due.toISOString().slice(0, 10);
    }

    function openInvoice(order) {
        if (!order.receipt || (!order.invoice && order.status !== 'RECEIVED_GR')) {
            feedback.textContent = 'Data invoice berubah. Muat ulang daftar PO.';
            return;
        }
        invoicing = order;
        const saved = order.invoice;
        invoiceError.textContent = '';
        select('#po-invoice-title').textContent = saved ? saved.document_number : 'Catat invoice';
        select('[data-invoice-order]').textContent = order.document_number + ' · ' + order.receipt.document_number +
            ' · ' + order.supplier_name + ' · ' + order.pkp_status;
        invoiceFields.invoice_date.value = saved ? saved.invoice_date : data.today;
        invoiceFields.supplier_invoice_number.value = saved ? saved.supplier_invoice_number : '';
        invoiceFields.tax_invoice_number.value = saved ? (saved.tax_invoice_number || '') : '';
        adjustmentRows.replaceChildren();
        const amountField = select('[data-invoice-amount]');
        amountField.querySelector('input')?.remove();
        const amount = priceInput(saved ? saved.total : '', 18, true);
        amount.name = 'invoice_total';
        amountField.append(amount);
        select('[data-tax-field]').hidden = order.pkp_status !== 'PKP';
        invoiceFields.tax_invoice_number.required = order.pkp_status === 'PKP';
        const body = select('[data-invoice-lines]');
        body.replaceChildren();
        select('[data-invoice-return-heading]').textContent = saved ? 'Total Qty Retur' : 'Retur tambahan';
        order.lines.forEach(item => {
            const row = body.insertRow();
            [item.sku + ' — ' + item.item_name, item.unit_code, item.quantity, item.received_quantity, item.prior_return_quantity]
                .forEach(value => { row.insertCell().textContent = value; });
            const cell = row.insertCell();
            if (saved) {
                cell.textContent = item.returned_quantity;
            } else {
                cell.append(returnQuantityInput(item));
            }
        });
        for (const control of invoiceForm.querySelectorAll('input, .iso-date-control button')) control.disabled = Boolean(saved);
        invoiceSubmit.hidden = Boolean(saved);
        const totals = saved
            ? [saved.receipt_dpp, saved.return_dpp, saved.net_dpp, saved.ppn, saved.matched_total].map(value => scaled(value, 2))
            : invoiceTotals();
        if (saved) {
            select('[data-due-date]').textContent = 'Jatuh tempo ' + saved.due_date;
        } else {
            updateDueDate();
        }
        renderInvoiceTotals(totals);
        updateInvoiceDifference(totals[4]);
        renderPostedJournal(select('[data-invoice-journal]'), saved);
        invoiceDialog.showModal();
    }

    function openPayment(order) {
        const saved = order.payment;
        if (!order.invoice || (!saved && order.status !== 'INVOICED')) {
            feedback.textContent = 'Data pelunasan berubah. Muat ulang daftar PO.';
            return;
        }
        paying = order;
        const amount = scaled(saved ? saved.amount : order.invoice.total, 2);
        const hasAmount = amount > 0n;
        select('#po-payment-title').textContent = saved ? 'Detail pelunasan' : (hasAmount ? 'Pelunasan utang' : 'Tutup tagihan nihil');
        select('[data-payment-order]').textContent = order.document_number + ' · ' + order.invoice.document_number + ' · ' + order.supplier_name;
        select('[data-payment-number]').value = saved ? saved.document_number : 'Otomatis saat disimpan';
        select('[data-payment-total]').textContent = currency(amount);
        paymentFields.payment_date.value = saved ? saved.payment_date : data.today;
        paymentFields.payment_reference.value = saved ? saved.payment_reference : '';
        const accounts = paymentFields.account_code;
        accounts.replaceChildren(new Option('Pilih akun pembayar', ''));
        if (saved && hasAmount) {
            accounts.add(new Option(saved.account_code + ' — ' + saved.account_name, saved.account_code));
            accounts.value = saved.account_code;
        } else if (hasAmount) {
            (data.payment_accounts || []).forEach(account => accounts.add(new Option(account.code + ' — ' + account.name, account.code)));
        }
        select('[data-payment-account]').hidden = !hasAmount;
        accounts.required = hasAmount;
        for (const control of paymentForm.querySelectorAll('input, select, .iso-date-control button')) control.disabled = Boolean(saved);
        accounts.disabled = Boolean(saved) || !hasAmount;
        paymentSubmit.hidden = Boolean(saved);
        paymentSubmit.textContent = hasAmount ? 'Simpan pelunasan' : 'Tutup tagihan';
        paymentError.textContent = !saved && hasAmount && accounts.options.length === 1 ? 'Akun kas atau bank belum tersedia di Master COA.' : '';
        renderPostedJournal(select('[data-payment-journal]'), saved?.journal?.length ? saved : null);
        paymentDialog.showModal();
    }

    function orderAction(order, label, show) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'secondary';
        button.textContent = label;
        button.addEventListener('click', async () => {
            if (opening) return;
            actionsDialog.close();
            opening = true;
            try {
                const detail = await request('?id=' + encodeURIComponent(order.id));
                if (view.isConnected) show(detail);
            } catch (failure) {
                feedback.textContent = failure.message;
            } finally {
                opening = false;
            }
        });
        return button;
    }

    function openOrderActions(order) {
        if (opening) return;
        actionsTitle.textContent = 'Aksi · ' + order.document_number;
        const draft = order.status === 'DRAFT_PO';
        actions.replaceChildren(orderAction(order, draft ? 'Edit draf' : 'Lihat PO', open));
        if (draft && data.can_receive) actions.append(orderAction(order, 'Terima barang', openReceipt));
        if (['RECEIVED_GR', 'INVOICED', 'PAID'].includes(order.status)) {
            actions.append(orderAction(order, 'Lihat BAPB', openReceipt));
        }
        if (order.status === 'RECEIVED_GR' && data.can_return) {
            actions.append(orderAction(order, 'Retur barang', openReturn));
        } else if (Number(order.has_returns)) {
            actions.append(orderAction(order, 'Lihat retur barang', openReturn));
        }
        if (order.status === 'RECEIVED_GR' && data.can_invoice) {
            actions.append(orderAction(order, 'Catat invoice', openInvoice));
        }
        if (order.status === 'INVOICED' || order.status === 'PAID') {
            actions.append(orderAction(order, 'Lihat invoice', openInvoice));
        }
        if (order.status === 'INVOICED' && data.can_pay) actions.append(orderAction(order, 'Lunasi', openPayment));
        if (order.status === 'PAID') actions.append(orderAction(order, 'Lihat pelunasan', openPayment));
        if (draft && data.can_cancel) actions.append(cancellationAction(order));
        actionsDialog.showModal();
    }

    function render(message, filtered) {
        actionsDialog.close();
        orders.replaceChildren();
        data.orders.forEach((order, index) => {
            const row = orders.insertRow();
            row.classList.toggle('k-alt', index % 2 === 1);
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'secondary';
            button.textContent = 'Aksi';
            button.setAttribute('aria-label', 'Aksi ' + order.document_number);
            button.setAttribute('aria-haspopup', 'dialog');
            button.setAttribute('aria-controls', actionsDialog.id);
            button.addEventListener('click', () => openOrderActions(order));
            row.insertCell().append(button, journalPreviewButton('pembelian', order.document_number,
                {order_id: order.receipt_journal_id ? order.id : ''}));

            const [dpp, ppn] = [scaled(order.dpp, 2), scaled(order.ppn, 2)];
            const unit = data.units.find(option => option.code === order.unit_code);
            [order.document_number, order.document_date, order.receipt_number || '—', order.supplier_name, unit?.name || order.unit_code]
                .forEach(value => { row.insertCell().textContent = value; });
            row.insertCell().textContent = statusLabels[order.status] || order.status;
            [dpp, ppn, dpp + ppn].forEach(value => { row.insertCell().textContent = currency(value); });
        });
        previous.disabled = data.page <= 1;
        next.disabled = data.page >= data.pages;
        pageInfo.textContent = 'Halaman ' + data.page + ' dari ' + data.pages;
        const first = (data.page - 1) * data.page_size + 1;
        const last = first + data.orders.length - 1;
        const prerequisite = data.suppliers.length && data.items.length ? '' : ' Tambahkan supplier dan barang aktif untuk membuat PO.';
        feedback.textContent = (message ? message + ' ' : '') + (data.total
            ? 'Menampilkan ' + first + '–' + last + ' dari ' + data.total + ' PO.'
            : (filtered ? 'Tidak ada PO yang cocok.' : 'Belum ada PO.')) + prerequisite;
    }

    async function load(message, page = data?.page || 1, currentMonth = false) {
        if (!view.isConnected) return;
        clearTimeout(searchTimer);
        if (!currentMonth && [dateFrom.value, dateTo.value].some(value => value && !validDate(value))) {
            feedback.textContent = 'Masukkan tanggal yang valid dengan format YYYY-MM-DD.';
            return;
        }
        if (!currentMonth && dateFrom.value && dateTo.value && dateFrom.value > dateTo.value) {
            feedback.textContent = 'Tanggal awal tidak boleh melewati tanggal akhir.';
            return;
        }
        requestedPage = page;
        requestedCurrentMonth = currentMonth;
        const requestId = ++listRequest;
        const params = new URLSearchParams({
            q: search.value.trim(), status: statusFilter.value, page: String(page), page_size: pageSize.value
        });
        if (!currentMonth) {
            params.set('date_from', dateFrom.value);
            params.set('date_to', dateTo.value);
        }
        if (data) params.set('list_only', '1');
        retry.hidden = previous.disabled = next.disabled = true;
        grid.setAttribute('aria-busy', 'true');
        feedback.textContent = 'Memuat PO…';
        try {
            const result = await request('?' + params);
            if (!view.isConnected || requestId !== listRequest) return;
            data = { ...data, ...result };
            select('[data-direct-receipts]').hidden = !data.can_receive_without_po;
            if (currentMonth) {
                dateFrom.value = result.date_from;
                dateTo.value = result.date_to;
            }
            add.disabled = !data.suppliers.length || !data.items.length;
            statusFilter.disabled = false;
            render(message, Boolean(params.get('q') || params.get('status') || result.date_from || result.date_to));
        } catch (failure) {
            if (!view.isConnected || requestId !== listRequest) return;
            feedback.textContent = failure.message;
            retry.hidden = false;
        } finally {
            if (requestId === listRequest) grid.setAttribute('aria-busy', 'false');
        }
    }

    filters.addEventListener('submit', event => { event.preventDefault(); load('', 1); });
    search.addEventListener('input', () => {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(() => load('', 1), 250);
    });
    statusFilter.addEventListener('change', () => load('', 1));
    select('[data-reset-filter]').addEventListener('click', () => { filters.reset(); load('', 1, true); });
    previous.addEventListener('click', () => load('', data.page - 1));
    next.addEventListener('click', () => load('', data.page + 1));
    pageSize.addEventListener('change', () => load('', 1));
    confirmation.addEventListener('cancel', () => { pendingCancel = null; });
    confirmation.addEventListener('submit', event => {
        event.preventDefault();
        const order = pendingCancel;
        pendingCancel = null;
        confirmation.close();
        if (order && event.submitter?.value === 'cancel-po') cancelOrder(order);
    });
    retry.addEventListener('click', () => load('', requestedPage, requestedCurrentMonth));
    returnClose.addEventListener('click', () => returnDialog.close());
    returnDialog.addEventListener('cancel', event => { if (returnSubmit.disabled) event.preventDefault(); });
    returnForm.addEventListener('input', event => {
        if (event.target.matches('[data-return-qty]')) {
            select('[data-return-total]').textContent = currency(additionalReturnDpp(returnForm));
        }
    });
    returnForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!returning || returnForm.hidden) return;
        const date = returnForm.elements.return_date.value;
        const earliest = returning.return_summary.last_date || returning.receipt.receipt_date;
        const quantities = returnQuantities(returnForm);
        if (!validDate(date) || date < earliest || date > data.today) {
            returnError.textContent = 'Tanggal retur harus di antara ' + earliest + ' dan hari ini.';
            return;
        }
        if (!Object.values(quantities).some(value => scaled(value, 3) > 0n)) {
            returnError.textContent = 'Masukkan Qty Retur lebih dari nol untuk minimal satu barang.';
            return;
        }
        const values = new FormData(returnForm);
        values.set('quantities', JSON.stringify(quantities));
        values.set('action', 'return');
        values.set('id', returning.id);
        values.set('revision', String(returning.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        returnError.textContent = '';
        returnSubmit.disabled = returnClose.disabled = true;
        try {
            const result = await request('', values);
            returnDialog.close();
            await load(result.message);
        } catch (failure) {
            returnError.textContent = failure.message;
        } finally {
            returnSubmit.disabled = returnClose.disabled = false;
        }
    });
    paymentClose.addEventListener('click', () => paymentDialog.close());
    paymentDialog.addEventListener('cancel', event => { if (paymentSubmit.disabled) event.preventDefault(); });
    paymentForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!paying || paying.payment) return;
        const date = paymentFields.payment_date.value;
        if (!validDate(date) || date < paying.invoice.invoice_date || date > data.today) {
            paymentError.textContent = 'Tanggal pelunasan harus di antara tanggal invoice dan hari ini.';
            return;
        }
        const values = new FormData(paymentForm);
        values.set('action', 'pay');
        values.set('id', paying.id);
        values.set('revision', String(paying.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        paymentError.textContent = '';
        paymentSubmit.disabled = paymentClose.disabled = true;
        try {
            const result = await request('', values);
            paymentDialog.close();
            await load(result.message);
        } catch (failure) {
            paymentError.textContent = failure.message;
        } finally {
            paymentSubmit.disabled = paymentClose.disabled = false;
        }
    });
    invoiceClose.addEventListener('click', () => invoiceDialog.close());
    invoiceDialog.addEventListener('cancel', event => { if (invoiceSubmit.disabled) event.preventDefault(); });
    addAdjustment.addEventListener('click', addInvoiceAdjustment);
    invoiceForm.addEventListener('input', event => {
        if (event.target.matches('[data-return-qty], [name="invoice_total"]') || invoiceAdjustments.contains(event.target)) {
            const totals = invoiceTotals();
            if (event.target.matches('[data-return-qty]')) renderInvoiceTotals(totals);
            updateInvoiceDifference(totals[4]);
        }
        if (event.target === invoiceFields.invoice_date) updateDueDate();
    });
    invoiceForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!invoicing || invoicing.invoice) return;
        const amount = priceDecimal(invoiceFields.invoice_total.value, 18);
        if (!validDate(invoiceFields.invoice_date.value) || !amount) {
            invoiceError.textContent = 'Periksa tanggal dan total invoice supplier.';
            return;
        }
        const difference = scaled(amount, 2) - invoiceTotals()[4];
        const adjustments = difference === 0n ? [] : invoiceAdjustmentValues();
        if (adjustmentTotal(adjustments) !== (difference < 0n ? -difference : difference)) {
            invoiceError.textContent = 'Alokasikan seluruh selisih invoice sebelum menyimpan.';
            return;
        }
        const values = new FormData(invoiceForm);
        values.set('returns', JSON.stringify(returnQuantities(invoiceForm)));
        values.set('adjustments', JSON.stringify(adjustments));
        values.set('invoice_total', amount);
        values.set('action', 'invoice');
        values.set('id', invoicing.id);
        values.set('revision', String(invoicing.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        invoiceError.textContent = '';
        invoiceSubmit.disabled = invoiceClose.disabled = true;
        try {
            const result = await request('', values);
            invoiceDialog.close();
            await load(result.message);
        } catch (failure) {
            invoiceError.textContent = failure.message;
        } finally {
            invoiceSubmit.disabled = invoiceClose.disabled = false;
        }
    });
    receiptClose.addEventListener('click', () => receiptDialog.close());
    receiptDialog.addEventListener('cancel', event => { if (receiptSubmit.disabled) event.preventDefault(); });
    receiptForm.addEventListener('input', event => {
        if (event.target.matches('[data-received-qty]')) updateReceiptTotal();
    });
    receiptForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!receiving || receiving.receipt) return;
        if (!validDate(receiptForm.elements.receipt_date.value)) {
            receiptError.textContent = 'Masukkan tanggal penerimaan yang valid dengan format YYYY-MM-DD.';
            return;
        }
        const quantities = Array.from(receiptForm.querySelectorAll('[data-received-qty]'), input => [input.dataset.sku, input.value]);
        if (!quantities.some(([, qty]) => scaled(qty, 3) > 0n)) {
            receiptError.textContent = 'Isi Qty Terima lebih dari nol untuk minimal satu barang.';
            return;
        }
        const values = new FormData(receiptForm);
        values.set('quantities', JSON.stringify(Object.fromEntries(quantities)));
        values.set('action', 'receive');
        values.set('id', receiving.id);
        values.set('revision', String(receiving.revision));
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        receiptError.textContent = '';
        receiptSubmit.disabled = receiptClose.disabled = true;
        try {
            const result = await request('', values);
            receiptDialog.close();
            await load(result.message);
        } catch (failure) {
            receiptError.textContent = failure.message;
        } finally {
            receiptSubmit.disabled = receiptClose.disabled = false;
        }
    });
    add.addEventListener('click', () => { if (!opening) open(null); });
    addLine.addEventListener('click', () => { appendLine(); totals(); });
    cancel.addEventListener('click', () => dialog.close());
    dialog.addEventListener('cancel', event => { if (save.disabled) event.preventDefault(); });
    form.addEventListener('input', totals);
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (!validDate(fields.document_date.value)) {
            error.textContent = 'Masukkan tanggal PO yang valid dengan format YYYY-MM-DD.';
            fields.document_date.focus();
            return;
        }
        const details = Array.from(lines.rows, row => ({
            sku: row.querySelector('[data-sku]').value,
            quantity: quantityDecimal(row.querySelector('[data-quantity]').value),
            unit_price: priceDecimal(row.querySelector('[data-price]').value)
        }));
        if (!details.length) {
            error.textContent = 'Tambahkan minimal satu baris barang.';
            return;
        }
        if (new Set(details.map(line => line.sku)).size !== details.length) {
            error.textContent = 'SKU yang sama hanya boleh dipilih satu kali.';
            return;
        }
        const values = new FormData(form);
        values.set('lines', JSON.stringify(details));
        values.set('id', editing ? editing.id : '');
        values.set('revision', editing ? String(editing.revision) : '');
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        error.textContent = '';
        save.disabled = cancel.disabled = true;
        try {
            const result = await request('', values);
            dialog.close();
            await load(result.message);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            save.disabled = cancel.disabled = false;
        }
    });
    load('', 1, true);
}
