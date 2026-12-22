(() => {
    const title = document.querySelector('#module-title');
    const description = document.querySelector('#module-description');
    const heading = document.querySelector('#module-heading');
    const body = document.querySelector('#module-body');
    const content = document.querySelector('#content');
    const status = document.querySelector('#route-status');
    const sidebar = document.querySelector('#module-sidebar');
    const menuToggle = document.querySelector('#menu-toggle');
    const menuLabel = menuToggle.querySelector('span');
    const compactLayout = matchMedia('(max-width: 820px)');
    const previewDialog = document.querySelector('#journal-preview');
    const previewContent = document.querySelector('#journal-preview-content');
    let routeRequest = 0;

    function setMenuVisible(visible) {
        if (!visible && sidebar.contains(document.activeElement)) menuToggle.focus();
        sidebar.hidden = !visible;
        document.body.classList.toggle('menu-hidden', !visible);
        menuToggle.setAttribute('aria-expanded', String(visible));
        menuLabel.textContent = visible ? 'Sembunyikan menu' : 'Tampilkan menu';
    }

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text) node.textContent = text;
        return node;
    }

    function renderDashboard(data) {
        if (data.bookYear) body.append(element('p', 'book-year', 'Tahun buku ' + data.bookYear));
        body.append(element('h2', 'section-heading', 'Modul Anda'));
        const cards = element('div', 'module-grid');
        data.links.forEach(module => {
            const card = element('a', 'module-card');
            card.href = '#' + module.id;
            const icon = element('i', 'fa-solid fa-' + module.icon);
            icon.setAttribute('aria-hidden', 'true');
            card.append(icon, element('strong', '', module.title), element('span', '', module.description));
            cards.append(card);
        });
        body.append(cards);
    }

    async function loadModule() {
        const request = ++routeRequest;
        const [route, query] = location.hash.slice(1).split('?');
        const directReceipts = route === 'pembelian/penerimaan-tanpa-po';
        const key = directReceipts ? 'pembelian' : route;
        content.setAttribute('aria-busy', 'true');
        status.textContent = '';
        body.replaceChildren();
        previewDialog.close();
        previewContent.replaceChildren();
        heading.classList.remove('module-heading-inline');
        description.textContent = 'Memuat halaman…';
        try {
            const response = await fetch('api.php?module=' + encodeURIComponent(key), { cache: 'no-store' });
            if (request !== routeRequest) return;
            if (response.status === 401) {
                location.replace('login.php');
                return;
            }
            const payload = await response.json();
            if (request !== routeRequest) return;
            if (!response.ok) throw new Error(payload.error);
            const data = payload.data;
            title.textContent = data.title;
            description.textContent = data.description;
            heading.classList.toggle('module-heading-inline', ['pembelian', 'pos', 'usp', 'settlement', 'jurnal', 'neraca-saldo', 'laporan', 'aging'].includes(data.id));
            document.title = (directReceipts ? 'Penerimaan Barang Tanpa PO' : data.title) + ' · SIAK-KOP';
            document.querySelectorAll('[data-module]').forEach(link => {
                if (link.dataset.module === data.id) link.setAttribute('aria-current', 'page');
                else link.removeAttribute('aria-current');
            });
            if (data.id === 'dashboard') {
                renderDashboard(data);
            } else if (data.id === 'master') {
                renderMasterData(body, data.sections);
            } else if (data.id === 'users') {
                renderUsers(body);
            } else if (data.id === 'pembelian') {
                if (directReceipts) renderDirectGoodsReceipts(body);
                else renderPurchaseOrders(body);
            } else if (data.id === 'pos') {
                renderPos(body);
            } else if (data.id === 'usp') {
                renderUsp(body);
            } else if (data.id === 'settlement') {
                renderSettlement(body);
            } else if (data.id === 'jurnal') {
                renderJournal(body, new URLSearchParams(query));
            } else if (data.id === 'neraca-saldo') {
                renderTrialBalance(body);
            } else if (data.id === 'laporan') {
                renderFinancialStatements(body);
            } else if (data.id === 'aging') {
                renderAging(body);
            } else {
                const panel = element('section', 'module-panel');
                panel.append(element('h2', '', 'Modul belum tersedia'));
                body.append(panel);
            }
            status.textContent = data.title + ' dimuat.';
        } catch (error) {
            if (request !== routeRequest) return;
            heading.classList.remove('module-heading-inline');
            title.textContent = 'Halaman tidak dapat dibuka';
            description.textContent = error instanceof SyntaxError || error instanceof TypeError
                ? 'Periksa koneksi ke server, lalu coba lagi.' : error.message;
            const retry = element('button', 'secondary', 'Coba lagi');
            retry.addEventListener('click', loadModule);
            body.append(retry);
            document.querySelectorAll('[aria-current]').forEach(link => link.removeAttribute('aria-current'));
            status.textContent = description.textContent;
        } finally {
            if (request === routeRequest) content.setAttribute('aria-busy', 'false');
        }
    }

    menuToggle.hidden = false;
    setMenuVisible(!compactLayout.matches);
    menuToggle.addEventListener('click', () => setMenuVisible(sidebar.hidden));
    compactLayout.addEventListener('change', event => setMenuVisible(!event.matches));
    window.addEventListener('hashchange', () => {
        if (compactLayout.matches) setMenuVisible(false);
        loadModule();
    });
    loadModule();
})();
