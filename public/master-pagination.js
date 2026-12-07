function createMasterPager(render) {
    const element = document.createElement('nav');
    element.className = 'master-pager';
    element.setAttribute('aria-label', 'Navigasi halaman tabel');
    element.hidden = true;
    element.innerHTML = `
        <button type="button" class="secondary" data-previous>Sebelumnya</button>
        <span data-page-info role="status"></span>
        <button type="button" class="secondary" data-next>Berikutnya</button>
        <label>Baris per halaman <select>
            <option value="10">10</option><option value="20">20</option><option value="50">50</option>
        </select></label>`;
    const previous = element.querySelector('[data-previous]');
    const next = element.querySelector('[data-next]');
    const info = element.querySelector('[data-page-info]');
    const size = element.querySelector('select');
    let page = 1;

    function reset() {
        page = 1;
    }

    previous.addEventListener('click', () => {
        page--;
        render();
    });
    next.addEventListener('click', () => {
        page++;
        render();
    });
    size.addEventListener('change', () => {
        reset();
        render();
    });

    return {
        element,
        reset,
        slice(rows) {
            const perPage = Number(size.value);
            const totalPages = Math.max(1, Math.ceil(rows.length / perPage));
            page = Math.min(page, totalPages);
            previous.disabled = page === 1;
            next.disabled = page === totalPages;
            size.disabled = rows.length === 0;
            info.textContent = 'Halaman ' + page + ' dari ' + totalPages;
            element.hidden = false;
            return rows.slice((page - 1) * perPage, page * perPage);
        }
    };
}
