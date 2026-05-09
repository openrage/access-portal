/* ── Data table sort + filter ─────────────────────────────────────────────
 * Vanilla JS, no dependencies. Activates on any `table.data-table`.
 *
 * UX:
 *   - Toolbar above each table: global search input + total-row count.
 *   - Filter row inside <thead>: one tiny "Filter…" input per column.
 *     The two filters compose with AND — global narrows by full row,
 *     column filters narrow by that cell.
 *   - Click headers to sort (3-state cycle: none → asc → desc).
 *
 * Modes:
 *   - Client-side (default): all filtering happens in the DOM.
 *   - Server-side: when the table has `data-server-search="<base path>"`,
 *     the toolbar input debounce-navigates to that path with
 *     `?<param>=…`, so the global search spans every page of the
 *     dataset — not just the current one. Per-column filters and sort
 *     still operate on the visible page only.
 *
 * Markup hints on <th>:
 *   data-no-sort        opt out of sorting for this column
 *   data-no-filter      opt out of the column filter input
 *   data-sort-type=…    force type (number | date | string)
 * Markup hints on <td>:
 *   data-sort-value=…   override the cell's compare value
 *
 * Markup hints on <table>:
 *   data-table-id           sessionStorage key suffix
 *   data-server-search      base path for global URL navigation
 *   data-search-param       URL param name (default: "search")
 *   data-total-rows         total rows across all pages (server mode)
 * ────────────────────────────────────────────────────────────────────── */
(function () {
    'use strict';

    const IND_NONE = '<span class="sort-ind sort-ind-none" aria-hidden="true">&#x21C5;</span>';
    const IND_ASC  = '<span class="sort-ind sort-ind-asc"  aria-hidden="true">&#x25B2;</span>';
    const IND_DESC = '<span class="sort-ind sort-ind-desc" aria-hidden="true">&#x25BC;</span>';

    const SEARCH_SVG =
        '<svg class="data-table-search-icon" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">' +
        '<path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.099zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0z"/>' +
        '</svg>';

    function tableKey(tbl) {
        const id = tbl.getAttribute('data-table-id') || tbl.id || '';
        return 'tbl:' + location.pathname + ':' + id;
    }

    function loadState(tbl) {
        try { return JSON.parse(sessionStorage.getItem(tableKey(tbl)) || '{}'); }
        catch (e) { return {}; }
    }

    function saveState(tbl, state) {
        try { sessionStorage.setItem(tableKey(tbl), JSON.stringify(state)); }
        catch (e) { /* quota — ignore */ }
    }

    function inferType(val) {
        const s = String(val).trim();
        if (s === '') return 'string';
        if (/^[-+]?\$?[\d,]+(\.\d+)?%?$/.test(s)) return 'number';
        if (/^\d{4}-\d{2}-\d{2}/.test(s) || /^\d{1,2}\/\d{1,2}\/\d{2,4}/.test(s)) return 'date';
        return 'string';
    }

    function cellValue(tr, idx) {
        const cell = tr.cells[idx];
        if (!cell) return '';
        const override = cell.getAttribute('data-sort-value');
        if (override !== null) return override;
        return cell.textContent.replace(/\s+/g, ' ').trim();
    }

    function compare(a, b, type) {
        if (type === 'number') {
            const an = parseFloat(String(a).replace(/[^0-9.\-]/g, ''));
            const bn = parseFloat(String(b).replace(/[^0-9.\-]/g, ''));
            if (isNaN(an) && isNaN(bn)) return 0;
            if (isNaN(an)) return 1;
            if (isNaN(bn)) return -1;
            return an - bn;
        }
        if (type === 'date') {
            const ad = Date.parse(a);
            const bd = Date.parse(b);
            if (isNaN(ad) && isNaN(bd)) return 0;
            if (isNaN(ad)) return 1;
            if (isNaN(bd)) return -1;
            return ad - bd;
        }
        return String(a).localeCompare(String(b), undefined,
            { sensitivity: 'base', numeric: true });
    }

    function colType(tbl, idx) {
        const th = tbl.tHead.rows[0].cells[idx];
        const hint = th && th.getAttribute('data-sort-type');
        if (hint) return hint;
        const tbody = tbl.tBodies[0];
        if (!tbody) return 'string';
        for (const r of tbody.rows) {
            const v = cellValue(r, idx);
            if (v !== '') return inferType(v);
        }
        return 'string';
    }

    function sortTable(tbl, idx, dir) {
        const tbody = tbl.tBodies[0];
        if (!tbody) return;
        const rows = Array.from(tbody.rows).filter(
            r => !r.classList.contains('data-table-empty'));
        const type = colType(tbl, idx);

        rows.sort((a, b) => {
            const va = cellValue(a, idx);
            const vb = cellValue(b, idx);
            if (va === '' && vb !== '') return 1;
            if (vb === '' && va !== '') return -1;
            const c = compare(va, vb, type);
            return dir === 'desc' ? -c : c;
        });
        rows.forEach(r => tbody.appendChild(r));

        Array.from(tbl.tHead.rows[0].cells).forEach((h, i) => {
            const ind = h.querySelector('.sort-ind');
            if (!ind) return;
            const repl = i === idx ? (dir === 'desc' ? IND_DESC : IND_ASC) : IND_NONE;
            ind.outerHTML = repl;
            h.setAttribute('aria-sort', i === idx
                ? (dir === 'desc' ? 'descending' : 'ascending')
                : 'none');
        });
    }

    function isActionLikeCell(th) {
        return th.children.length === 1
            && th.children[0].tagName === 'INPUT'
            && th.textContent.trim() === '';
    }

    function buildToolbar(serverMode) {
        const wrap = document.createElement('div');
        wrap.className = 'data-table-toolbar';
        wrap.innerHTML =
            '<div class="data-table-search-wrap">' +
                SEARCH_SVG +
                '<input type="search" class="data-table-search" autocomplete="off" ' +
                    'spellcheck="false" placeholder="' +
                    (serverMode ? 'Search all records…' : 'Filter rows…') +
                    '" aria-label="Filter">' +
                '<button type="button" class="data-table-search-clear" ' +
                    'aria-label="Clear search" tabindex="-1">&times;</button>' +
            '</div>' +
            '<span class="data-table-count text-muted"></span>';
        return wrap;
    }

    function buildFilterRow(headerRow) {
        const tr = document.createElement('tr');
        tr.className = 'data-table-filter-row';
        const inputs = {}; // colIdx -> <input>
        Array.from(headerRow.cells).forEach((th, idx) => {
            const cell = document.createElement('th');
            const skip = th.hasAttribute('data-no-filter')
                || th.hasAttribute('data-no-sort')   // action cols
                || isActionLikeCell(th);
            if (!skip) {
                const labelText = th.textContent
                    .replace(/[▲▼⇅]/g, '')
                    .replace(/\s+/g, ' ')
                    .trim();
                const input = document.createElement('input');
                input.type = 'search';
                input.className = 'data-table-col-filter';
                input.placeholder = 'Filter…';
                input.setAttribute('aria-label',
                    'Filter ' + (labelText || 'column'));
                input.autocomplete = 'off';
                input.spellcheck = false;
                cell.appendChild(input);
                inputs[idx] = input;
            }
            tr.appendChild(cell);
        });
        return { row: tr, inputs };
    }

    function navigateServer(serverPath, searchEl, param) {
        const url = new URL(serverPath, location.origin);
        const here = new URLSearchParams(location.search);
        here.delete('page');
        here.delete(param);
        here.forEach((v, k) => url.searchParams.set(k, v));
        const v = searchEl.value.trim();
        if (v !== '') url.searchParams.set(param, v);
        location.href = url.toString();
    }

    function initTable(tbl) {
        if (tbl.dataset.dtInit === '1') return;
        tbl.dataset.dtInit = '1';

        const thead = tbl.tHead;
        if (!thead || !thead.rows.length) return;
        const tbody = tbl.tBodies[0];
        if (!tbody) return;

        const headerRow   = thead.rows[0];
        const serverPath  = tbl.getAttribute('data-server-search');
        const searchParam = tbl.getAttribute('data-search-param') || 'search';
        const serverMode  = serverPath !== null;
        const totalAttr   = tbl.getAttribute('data-total-rows');

        // ── Toolbar ──
        const target  = tbl.closest('.table-wrapper') || tbl;
        const toolbar = buildToolbar(serverMode);
        target.parentNode.insertBefore(toolbar, target);
        const wrap     = toolbar.querySelector('.data-table-search-wrap');
        const searchEl = toolbar.querySelector('.data-table-search');
        const clearEl  = toolbar.querySelector('.data-table-search-clear');
        const countEl  = toolbar.querySelector('.data-table-count');

        function syncClear() {
            wrap.classList.toggle('has-value', searchEl.value !== '');
        }

        // ── Sortable headers ──
        Array.from(headerRow.cells).forEach((th, idx) => {
            if (th.hasAttribute('data-no-sort')) return;
            if (isActionLikeCell(th)) return;
            th.classList.add('data-table-sortable');
            th.setAttribute('aria-sort', 'none');
            th.insertAdjacentHTML('beforeend', ' ' + IND_NONE);
            if (serverMode) {
                th.title = 'Click to sort the current page (use search to span all pages)';
            }
            th.addEventListener('click', () => {
                const state = loadState(tbl);
                const nextDir = (state.col === idx && state.dir === 'asc') ? 'desc' : 'asc';
                sortTable(tbl, idx, nextDir);
                state.col = idx;
                state.dir = nextDir;
                saveState(tbl, state);
            });
        });

        // ── Per-column filter row (built after sort indicators so the
        //    aria-label strips the indicator glyph cleanly) ──
        const { row: filterRow, inputs: colFilters } = buildFilterRow(headerRow);
        thead.appendChild(filterRow);

        function runFilter() {
            const rows = Array.from(tbody.rows).filter(
                r => !r.classList.contains('data-table-empty'));

            // In server mode the toolbar search drives URL navigation;
            // its value is already reflected by the rows the server returned.
            const globalTerm = (!serverMode)
                ? searchEl.value.trim().toLowerCase() : '';

            const colTerms = [];
            Object.keys(colFilters).forEach(k => {
                const v = colFilters[k].value.trim().toLowerCase();
                if (v !== '') colTerms.push([parseInt(k, 10), v]);
            });

            let visible = 0;
            rows.forEach(r => {
                let show = true;
                if (globalTerm !== '' &&
                    !r.textContent.toLowerCase().includes(globalTerm)) {
                    show = false;
                }
                if (show) {
                    for (const [idx, term] of colTerms) {
                        const c = r.cells[idx];
                        const text = c
                            ? (c.getAttribute('data-sort-value')
                                ?? c.textContent).toLowerCase()
                            : '';
                        if (!text.includes(term)) { show = false; break; }
                    }
                }
                r.style.display = show ? '' : 'none';
                if (show) visible++;
            });

            if (countEl) {
                const localTotal = rows.length;
                const totalRecords = totalAttr !== null
                    ? parseInt(totalAttr, 10) : null;
                if (serverMode) {
                    const base = totalRecords !== null
                        ? totalRecords.toLocaleString() + ' total record'
                            + (totalRecords === 1 ? '' : 's')
                        : '';
                    countEl.textContent = colTerms.length > 0
                        ? (visible + ' of ' + localTotal + ' on this page'
                            + (base ? ' · ' + base : ''))
                        : base;
                } else {
                    const filtering = globalTerm !== '' || colTerms.length > 0;
                    countEl.textContent = filtering
                        ? visible + ' of ' + localTotal + ' matching'
                        : localTotal + ' row' + (localTotal === 1 ? '' : 's');
                }
            }
        }

        function persistColFilters() {
            const state = loadState(tbl);
            const cols  = {};
            Object.keys(colFilters).forEach(k => {
                const v = colFilters[k].value;
                if (v !== '') cols[k] = v;
            });
            state.cols = cols;
            saveState(tbl, state);
        }

        // Wire up per-column filter inputs.
        let colDeb;
        Object.keys(colFilters).forEach(k => {
            const input = colFilters[k];
            input.addEventListener('input', () => {
                clearTimeout(colDeb);
                colDeb = setTimeout(() => {
                    runFilter();
                    persistColFilters();
                }, 80);
            });
            input.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && input.value !== '') {
                    e.preventDefault();
                    input.value = '';
                    runFilter();
                    persistColFilters();
                }
            });
            // Stop clicks on the input from triggering the header's sort handler.
            input.addEventListener('click', (e) => e.stopPropagation());
        });

        // ── Toolbar wiring (mode-dependent) ──
        if (serverMode) {
            const urlParams = new URLSearchParams(location.search);
            searchEl.value = urlParams.get(searchParam) || '';
            syncClear();

            let navTimer;
            searchEl.addEventListener('input', () => {
                syncClear();
                clearTimeout(navTimer);
                navTimer = setTimeout(
                    () => navigateServer(serverPath, searchEl, searchParam),
                    350);
            });
            searchEl.addEventListener('keydown', (e) => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(navTimer);
                    navigateServer(serverPath, searchEl, searchParam);
                } else if (e.key === 'Escape' && searchEl.value !== '') {
                    e.preventDefault();
                    searchEl.value = '';
                    clearTimeout(navTimer);
                    navigateServer(serverPath, searchEl, searchParam);
                }
            });
            clearEl.addEventListener('click', () => {
                searchEl.value = '';
                syncClear();
                clearTimeout(navTimer);
                navigateServer(serverPath, searchEl, searchParam);
            });
        } else {
            let debTimer;
            searchEl.addEventListener('input', () => {
                syncClear();
                clearTimeout(debTimer);
                debTimer = setTimeout(() => {
                    runFilter();
                    const state = loadState(tbl);
                    state.q = searchEl.value;
                    saveState(tbl, state);
                }, 80);
            });
            searchEl.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && searchEl.value !== '') {
                    e.preventDefault();
                    searchEl.value = '';
                    syncClear();
                    runFilter();
                    const state = loadState(tbl);
                    state.q = '';
                    saveState(tbl, state);
                }
            });
            clearEl.addEventListener('click', () => {
                searchEl.value = '';
                syncClear();
                // Also clear all column filters — the toolbar × is the
                // "reset filtering" button.
                Object.keys(colFilters).forEach(k => { colFilters[k].value = ''; });
                runFilter();
                const state = loadState(tbl);
                state.q = '';
                state.cols = {};
                saveState(tbl, state);
                searchEl.focus();
            });
        }

        // ── Restore prior state ──
        const state = loadState(tbl);
        if (!serverMode && typeof state.q === 'string') {
            searchEl.value = state.q;
            syncClear();
        }
        if (state.cols && typeof state.cols === 'object') {
            Object.keys(state.cols).forEach(k => {
                if (colFilters[k]) colFilters[k].value = state.cols[k];
            });
        }
        runFilter();
        if (typeof state.col === 'number'
            && (state.dir === 'asc' || state.dir === 'desc')) {
            sortTable(tbl, state.col, state.dir);
        }
    }

    function init() {
        document.querySelectorAll('table.data-table').forEach(initTable);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }
})();
