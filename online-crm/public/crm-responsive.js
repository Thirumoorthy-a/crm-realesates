(() => {
    function prepareTables() {
        document.querySelectorAll('.table-wrap > table').forEach(table => {
            if (table.classList.contains('crm-mobile-cards')) return;
            const headers = [...table.querySelectorAll('thead tr:first-child th')];
            if (!headers.length || headers.some(th => th.colSpan > 1 || th.rowSpan > 1)) return;
            table.classList.add('crm-mobile-cards');
            table.setAttribute('role', 'table');
            headers.forEach(th => th.scope = 'col');
            table.querySelectorAll('tbody > tr').forEach(row => {
                if (row.cells.length === 1 && row.cells[0].colSpan > 1) {
                    row.classList.add('crm-empty-row');
                    return;
                }
                [...row.cells].forEach((cell, index) => {
                    cell.dataset.label = headers[index]?.textContent.trim() || '';
                    const value = document.createElement('div');
                    value.className = 'crm-cell-value';
                    while (cell.firstChild) value.appendChild(cell.firstChild);
                    cell.appendChild(value);
                });
            });
        });
    }
    prepareTables();
    document.addEventListener('livewire:navigated', prepareTables);

    const toggle = document.querySelector('[data-lte-toggle="sidebar"]');
    const sidebar = document.getElementById('crm-sidebar');
    if (toggle && sidebar) {
        const expanded = () => toggle.setAttribute('aria-expanded', String(
            sidebar.getBoundingClientRect().x >= -1 && getComputedStyle(sidebar).visibility !== 'hidden'
        ));
        expanded();
        toggle.addEventListener('click', () => setTimeout(expanded, 350));
        sidebar.addEventListener('transitionend', expanded);
        document.addEventListener('keydown', event => {
            if (event.key === 'Escape' && innerWidth < 992 && document.body.classList.contains('sidebar-open')) toggle.click();
        });
    }
})();
