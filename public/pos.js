function renderPos(view) {
    const dateField = (name, label) => `
        <div class="iso-date-field">
            <label for="pos-${name}">${label}</label>
            <span class="k-datepicker k-input k-input-md k-rounded-md k-input-solid iso-date-control pos-date-picker">
                <input class="k-input-inner" type="text" id="pos-${name}" name="${name}" placeholder="YYYY-MM-DD"
                    title="Format YYYY-MM-DD" pattern="[0-9]{4}-[0-9]{2}-[0-9]{2}" maxlength="10" required>
                <input type="date" class="iso-date-native" tabindex="-1" aria-hidden="true">
                <button type="button" class="k-input-button k-button k-button-md k-button-solid k-button-solid-base k-icon-button"
                    aria-label="Buka kalender ${label}" hidden><span class="k-icon k-i-calendar" aria-hidden="true"></span></button>
            </span>
        </div>`;
    view.innerHTML = `
        <section data-pos>
            <div class="pos-history-toolbar">
                <h2>Riwayat penjualan</h2>
                <form class="coa-toolbar po-filters" data-history>
                    ${dateField('date_from', 'Tanggal awal')}
                    ${dateField('date_to', 'Tanggal akhir')}
                    <button type="submit" class="secondary">Tampilkan</button>
                </form>
                <a class="secondary coa-download" data-export download hidden title="Unduh seluruh penjualan pada rentang tanggal yang ditampilkan">Simpan ke Excel</a>
                <button type="button" class="primary" data-new-sale disabled>Penjualan baru</button>
            </div>
            <p class="muted" role="status"></p>
            <dialog class="coa-dialog pos-sale-dialog" data-sale-dialog aria-labelledby="pos-sale-title">
                <h2 id="pos-sale-title">Penjualan baru</h2>
                <form data-sale-form>
                    <div class="coa-form">
                        ${dateField('sale_date', 'Tanggal penjualan')}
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
                        <label>Nilai DPP Penjualan (Rp)<input name="dpp" inputmode="decimal" placeholder="Contoh: 125.000" required></label>
                    </div>
                    <p class="muted" data-credit hidden></p>
                    <div class="coa-totals">
                        <div><span>PPN</span><strong data-tax></strong></div><div><span>Total bruto</span><strong data-total></strong></div>
                        <div><span>HPP</span><strong data-hpp></strong></div>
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
            <div class="k-widget k-grid po-grid">
                <div class="po-grid-content pos-grid-content" tabindex="0" role="region" aria-label="Daftar penjualan">
                    <table><thead class="k-grid-header"><tr>
                        <th class="k-header" scope="col">No. POS</th><th class="k-header" scope="col">Tanggal</th>
                        <th class="k-header" scope="col">Jenis Penjualan</th><th class="k-header" scope="col">Nama Customer</th>
                        <th class="k-header" scope="col">Kategori</th><th class="k-header" scope="col">Status PKP Lawan</th>
                        <th class="k-header" scope="col">Kd COA Penjualan</th><th class="k-header" scope="col">Metode Bayar</th>
                        <th class="k-header" scope="col">Ket. Transaksi</th><th class="k-header" scope="col">Nilai DPP Penjualan</th>
                        <th class="k-header" scope="col">Unsur PPN</th><th class="k-header" scope="col">Total Bruto</th>
                        <th class="k-header" scope="col">HPP</th><th class="k-header" scope="col">Akun COA Debit</th>
                        <th class="k-header" scope="col">Status Tagihan</th><th class="k-header" scope="col">Jatuh Tempo AR</th>
                        <th class="k-header" scope="col">Aksi</th>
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
                <div class="coa-scroll" data-legacy-lines role="region" aria-label="Rincian barang transaksi lama" tabindex="0" hidden>
                    <table class="coa-table"><thead><tr><th scope="col">Barang</th><th scope="col">Satuan</th><th scope="col">Qty</th>
                    <th scope="col">Harga</th><th scope="col">Subtotal</th></tr></thead><tbody data-detail-lines></tbody></table>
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
            <dialog class="coa-dialog po-dialog" data-bill-dialog aria-labelledby="pos-bill-title">
                <h2 id="pos-bill-title"></h2>
                <p class="muted" data-bill-sale></p>
                <form>
                    <div class="coa-form">
                        ${dateField('payment_date', 'Tanggal pencatatan')}
                        <label>Akun penerima<select name="account_code" required></select></label>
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
    const rupiah = new Intl.NumberFormat('id-ID', {style:'currency', currency:'IDR', minimumFractionDigits:0, maximumFractionDigits:0});
    const typeLabels = { UMUM: 'Penjualan Umum', NON_OMI: 'Penjualan Non OMI', OMI: 'Penjualan OMI' };
    const categoryLabels = { UMUM: 'Umum', KARYAWAN: 'Karyawan', KORPORASI: 'Korporasi' };
    let data;
    let key;
    let saving = false;
    let opening = false;
    let listRequest = 0;
    let historyRange;
    let historyPage = 1;
    let historyPages = 1;
    let historySize = pageSize.value;
    let bill;

    page.querySelectorAll('.pos-date-picker').forEach(control => {
        const input = control.querySelector('[type="text"]');
        const calendar = control.querySelector('[type="date"]');
        const button = control.querySelector('button');
        if (typeof calendar.showPicker !== 'function') return;
        button.hidden = false;
        button.addEventListener('click', () => {
            calendar.value = input.value;
            calendar.showPicker();
        });
        calendar.addEventListener('change', () => {
            if (calendar.value) input.value = calendar.value;
        });
    });

    function scaled(value, digits) {
        const match = String(value).match(/^(\d+)(?:\.(\d+))?$/);
        if (!match || (match[2] || '').length > digits) return 0n;
        return BigInt(match[1] + (match[2] || '').padEnd(digits, '0'));
    }
    function money(cents) {
        const fraction = cents % 100n;
        return rupiah.format(cents / 100n) + (fraction ? ',' + String(fraction).padStart(2, '0') : '');
    }
    function dppDecimal(value, maxDigits = 17) {
        if (!/^(?:\d+|\d{1,3}(?:\.\d{3})+)(?:,\d{0,2})?$/.test(value)) return '';
        const decimal = value.replace(/\./g, '').replace(/,$/, '').replace(',', '.');
        return decimal.split('.')[0].length <= maxDigits ? decimal : '';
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
    function update() {
        const dpp = scaled(dppDecimal(fields.dpp.value), 2);
        const tax = ((dpp * scaled(data.rate, 6) + 5000000000n) / 10000000000n) * 100n;
        const hpp = ((dpp * 80n + 5000n) / 10000n) * 100n;
        select('[data-tax]').textContent = money(tax);
        select('[data-total]').textContent = money(dpp + tax);
        select('[data-hpp]').textContent = money(hpp);
        const customer = data.customers.find(row => row.code === fields.customer_code.value);
        const allowsCredit = customer && customer.category !== 'UMUM' && Number(customer.credit_allowed);
        fields.payment_method.options[3].disabled = !allowsCredit;
        if (!allowsCredit && fields.payment_method.value === 'KREDIT') fields.payment_method.value = 'TUNAI';
        const status = data.bill_statuses[fields.payment_method.value];
        Array.from(fields.bill_status.options).forEach(option => { option.disabled = option.value !== status; });
        fields.bill_status.value = status;
        const credit = select('[data-credit]');
        credit.hidden = fields.payment_method.value !== 'KREDIT';
        if (!credit.hidden) credit.textContent = 'Sisa limit kredit ' + money(scaled(customer.available_credit, 2));
        save.disabled = saving || !data.customers.length;
    }
    function startSale() {
        key = Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2, '0')).join('');
        form.reset();
        fields.dpp.setCustomValidity('');
        fields.sale_date.value = data.today;
        fields.customer_code.value = data.customers.some(customer => customer.code === 'CUST-000') ? 'CUST-000' : '';
        error.textContent = '';
        saleTitle.textContent = 'Penjualan baru';
        success.hidden = true;
        form.hidden = false;
        update();
        if (!saleDialog.open) saleDialog.showModal();
        fields.sale_date.focus();
    }
    function detail(sale) {
        select('#pos-detail-title').textContent = sale.document_number;
        const info = [sale.sale_date, sale.customer_name, sale.payment_method];
        if (sale.due_date) info.push('Jatuh tempo ' + sale.due_date, 'Sisa piutang ' + money(scaled(sale.open_amount, 2)));
        if (sale.qris_status) info.push('QRIS ' + sale.qris_status);
        select('[data-detail]').textContent = info.join(' · ');
        select('[data-detail-description]').textContent = sale.transaction_description;
        select('[data-legacy-lines]').hidden = !sale.lines.length;
        const details = select('[data-detail-lines]');
        details.replaceChildren();
        sale.lines.forEach(line => cells(details.insertRow(), [line.sku + ' — ' + line.item_name, line.unit_code,
            line.quantity, money(scaled(line.unit_price, 2)), money(scaled(line.line_total, 2))]));
        const dpp = scaled(sale.dpp, 2);
        const tax = scaled(sale.ppn, 2);
        select('[data-detail-dpp]').textContent = money(dpp);
        select('[data-detail-tax]').textContent = money(tax);
        select('[data-detail-total]').textContent = money(dpp + tax);
        select('[data-detail-hpp]').textContent = money(scaled(sale.hpp, 2));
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
        billFields.fee.required = qris;
        billFields.fee.disabled = Boolean(saved) || !qris;
        billSave.hidden = Boolean(saved);
        billSave.textContent = qris ? 'Simpan settlement' : 'Simpan penerimaan';
        billError.textContent = !saved && accounts.options.length === 1 ? 'Akun penerima belum tersedia di Master COA.' : '';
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
        const amount = dppDecimal(billFields.fee.value, 18);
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
                if (page.isConnected) show(record);
            } catch (failure) {
                feedback.textContent = failure.message;
            } finally {
                opening = button.disabled = false;
            }
        });
        return button;
    }
    function renderSales(records) {
        const sales = select('[data-sales]');
        sales.replaceChildren();
        records.forEach((sale, index) => {
            const row = sales.insertRow();
            row.classList.toggle('k-alt', index % 2 === 1);
            const dpp = scaled(sale.dpp, 2);
            const tax = scaled(sale.ppn, 2);
            const account = [sale.debit_account_code, sale.debit_account_name].filter(Boolean).join(' — ');
            cells(row, [sale.document_number, sale.sale_date, typeLabels[sale.sale_type] || sale.sale_type, sale.customer_name,
                categoryLabels[sale.customer_category] || sale.customer_category || '—', sale.customer_pkp_status || '—',
                sale.sales_account_code || '—', sale.payment_method, sale.transaction_description || '—',
                money(dpp), money(tax), money(dpp + tax), money(scaled(sale.hpp, 2)),
                account || '—', sale.bill_status, sale.due_date || '—']);
            let billLabel = '';
            if (sale.bill_status === 'OPEN') billLabel = 'Terima Piutang';
            if (sale.bill_status === 'PENDING' && data.can_settle) billLabel = 'Catat Settlement';
            if (sale.bill_document_number) billLabel = sale.payment_method === 'QRIS' ? 'Lihat Settlement' : 'Lihat Penerimaan';
            if (billLabel) {
                const status = row.cells[14];
                status.classList.add('pos-bill-status');
                status.append(recordButton(sale, billLabel, record => openBill(record, sale)));
            }
            row.insertCell().append(recordButton(sale, 'Lihat', detail));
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
                const customerCode = fields.customer_code.value;
                fields.customer_code.replaceChildren(new Option('Pilih customer', ''));
                data.customers.forEach(customer => fields.customer_code.add(new Option(customer.code + ' — ' + customer.name, customer.code)));
                if (data.customers.some(customer => customer.code === customerCode)) fields.customer_code.value = customerCode;
                newSale.disabled = !data.customers.length;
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
            feedback.textContent = [message, result.sales.length ? '' : 'Belum ada penjualan pada rentang ini.'].filter(Boolean).join(' ');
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
    function formatIdr(input, event, maxDigits) {
        const value = input.value;
        const paste = event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop';
        const localized = paste ? value.trim().replace(/^Rp\s*/i, '') : value;
        const digits = localized.replace(/\./g, '');
        if ((!paste || dppDecimal(localized, maxDigits)) && /^\d*(?:,\d{0,2})?$/.test(digits)
            && digits.split(',')[0].length <= maxDigits) {
            const [whole, decimals] = digits.split(',');
            const grouped = whole.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            const formatted = decimals === undefined ? grouped : (grouped || '0') + ',' + decimals;
            if (value !== formatted) input.value = formatted;
        }
    }
    fields.dpp.addEventListener('input', event => {
        const input = fields.dpp;
        formatIdr(input, event, 17);
        input.setCustomValidity(!input.value || scaled(dppDecimal(input.value), 2) > 0n ? '' :
            'Masukkan DPP lebih dari nol, misalnya 12.500,50.');
    });
    form.addEventListener('input', () => { if (data) update(); });
    billFields.fee.addEventListener('input', event => {
        formatIdr(billFields.fee, event, 18);
        updateBillNet();
    });
    billClose.addEventListener('click', () => billDialog.close());
    billDialog.addEventListener('cancel', event => { if (billSave.disabled) event.preventDefault(); });
    billForm.addEventListener('submit', async event => {
        event.preventDefault();
        if (!bill || bill.sale.bill_payment || billSave.disabled) return;
        const date = billFields.payment_date.value;
        const fee = bill.qris ? dppDecimal(billFields.fee.value, 18) : '0';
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
    newSale.addEventListener('click', startSale);
    again.addEventListener('click', startSale);
    cancelSale.addEventListener('click', () => saleDialog.close());
    done.addEventListener('click', () => saleDialog.close());
    saleDialog.addEventListener('cancel', event => { if (saving && !form.hidden) event.preventDefault(); });
    form.addEventListener('submit', async event => {
        event.preventDefault();
        if (saving) return;
        const amount = dppDecimal(fields.dpp.value);
        if (scaled(amount, 2) <= 0n || !fields.transaction_description.value.trim()) {
            error.textContent = 'Isi keterangan transaksi dan DPP lebih dari nol.';
            return;
        }
        const values = new FormData(form);
        values.set('dpp', amount);
        values.set('request_key', key);
        values.set('csrf', document.querySelector('.account input[name="csrf"]').value);
        error.textContent = '';
        saving = true;
        cancelSale.disabled = true;
        update();
        try {
            const result = await request('', values);
            if (!page.isConnected) return;
            saleTitle.textContent = 'Penjualan tersimpan';
            saleNumber.textContent = result.document_number;
            again.disabled = true;
            form.hidden = true;
            success.hidden = false;
            saleNumber.parentElement.focus();
            const date = values.get('sale_date');
            const range = date >= historyRange.start && date <= historyRange.end ? historyRange : { start: date, end: date };
            await load('', range);
        } catch (failure) {
            error.textContent = failure.message;
        } finally {
            saving = false;
            cancelSale.disabled = false;
            again.disabled = !data.customers.length;
            if (data) update();
        }
    });
    load();
}
