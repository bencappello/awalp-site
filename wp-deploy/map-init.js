/**
 * AWALP Well Map — initialization script.
 * Expects globals `NEW_WELLS` and `REPAIRED_WELLS` from wells-data.js.
 * Expects DOM elements:
 *   #awalp-map, #awalp-toggle-new, #awalp-toggle-repaired,
 *   #awalp-search-control + child input/button/results,
 *   #awalp-well-drawer + drawer body / peek elements.
 *
 * Behavior summary:
 *   - Search results popover opens on input focus (when query non-empty), closes on outside click / Escape.
 *   - Selecting a result calls selectWell(key, { recenter: true }) — flies the map to the well.
 *   - Clicking a marker on the map calls selectWell(key, { recenter: false }) — no zoom, just open drawer.
 *   - Selected marker turns purple (#7c3aed) until deselected.
 *   - No Leaflet popups — well details render in a side drawer (right edge desktop / bottom edge mobile).
 */
(function () {
    if (typeof L === 'undefined') return;
    var mapEl = document.getElementById('awalp-map');
    if (!mapEl) return;

    var COLORS = { 'new': '#2556a7', repaired: '#16A34A', selected: '#7c3aed' };

    var map = L.map('awalp-map', { scrollWheelZoom: true }).setView([-1.5, 31.5], 8);
    map.attributionControl.setPrefix(false);
    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://openstreetmap.org/copyright">OpenStreetMap</a>',
        maxZoom: 18
    }).addTo(map);

    var escapeHtml = function (s) {
        return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    };

    function makeDropletIcon(color, active, selected) {
        var classes = ['awalp-well-marker'];
        if (selected) classes.push('awalp-well-marker-selected');
        else if (!active) classes.push('awalp-well-marker-inactive');
        var html = '<svg viewBox="0 0 24 32" width="24" height="32" aria-hidden="true">'
            + '<path d="M 12 2 C 6 10 3 15 3 20 C 3 25 7 30 12 30 C 17 30 21 25 21 20 C 21 15 18 10 12 2 Z" '
            + 'fill="' + color + '" stroke="#ffffff" stroke-width="1.5" stroke-linejoin="round"/>'
            + '<path d="M 8 22 C 8 24 9 26 11 26" fill="none" stroke="#ffffff" stroke-width="1.2" stroke-linecap="round" opacity="0.75"/>'
            + '</svg>';
        return L.divIcon({
            html: html, className: classes.join(' '),
            iconSize: [24, 32], iconAnchor: [12, 30], popupAnchor: [0, -28]
        });
    }

    function defaultIconFor(reg) { return makeDropletIcon(COLORS[reg.type], reg.well.a, false); }
    function selectedIconFor() { return makeDropletIcon(COLORS.selected, true, true); }

    var newLayer = L.layerGroup();
    var repairedLayer = L.layerGroup();
    var markerRegistry = new Map();

    function makeMarker(w, type, key) {
        var m = L.marker([w.lt, w.ln], {
            icon: makeDropletIcon(COLORS[type], w.a, false),
            riseOnHover: true,
            title: w.v
        });
        m.on('click', function () { selectWell(key, { recenter: false }); });
        return m;
    }

    if (typeof NEW_WELLS !== 'undefined') {
        NEW_WELLS.forEach(function (w, i) {
            if (w.lt != null && w.ln != null) {
                var key = 'new:' + i;
                var m = makeMarker(w, 'new', key);
                newLayer.addLayer(m);
                markerRegistry.set(key, { marker: m, layer: newLayer, well: w, type: 'new' });
            }
        });
    }
    if (typeof REPAIRED_WELLS !== 'undefined') {
        REPAIRED_WELLS.forEach(function (w, i) {
            if (w.lt != null && w.ln != null) {
                var key = 'repaired:' + i;
                var m = makeMarker(w, 'repaired', key);
                repairedLayer.addLayer(m);
                markerRegistry.set(key, { marker: m, layer: repairedLayer, well: w, type: 'repaired' });
            }
        });
    }
    newLayer.addTo(map);
    repairedLayer.addTo(map);

    var tn = document.getElementById('awalp-toggle-new');
    var tr = document.getElementById('awalp-toggle-repaired');
    if (tn) tn.addEventListener('change', function () {
        this.checked ? map.addLayer(newLayer) : map.removeLayer(newLayer);
    });
    if (tr) tr.addEventListener('change', function () {
        this.checked ? map.addLayer(repairedLayer) : map.removeLayer(repairedLayer);
    });

    // ---------- Search ----------
    var searchControl = document.getElementById('awalp-search-control');
    var searchInput = document.getElementById('awalp-well-search');
    var searchResults = document.getElementById('awalp-search-results');
    var searchClear = document.getElementById('awalp-search-clear');
    if (!searchControl || !searchInput || !searchResults || !searchClear) return;

    L.DomEvent.disableClickPropagation(searchControl);
    L.DomEvent.disableScrollPropagation(searchControl);

    var searchIndex = [];
    if (typeof NEW_WELLS !== 'undefined') {
        NEW_WELLS.forEach(function (w, i) { searchIndex.push({ key: 'new:' + i, well: w, type: 'new' }); });
    }
    if (typeof REPAIRED_WELLS !== 'undefined') {
        REPAIRED_WELLS.forEach(function (w, i) { searchIndex.push({ key: 'repaired:' + i, well: w, type: 'repaired' }); });
    }

    var selectedKey = null;

    function findMatches(query) {
        var q = query.toLowerCase().trim();
        if (!q) return [];
        var out = [];
        for (var i = 0; i < searchIndex.length; i++) {
            var entry = searchIndex[i];
            var w = entry.well;
            var wNum = (w.w || '').toLowerCase();
            var v = (w.v || '').toLowerCase();
            var dBy = (w.dBy || '').toLowerCase();
            var dTo = (w.dTo || '').toLowerCase();
            var label = null, matchedValue = null;
            if (wNum && wNum.indexOf(q) !== -1)      { label = 'Well #';        matchedValue = w.w; }
            else if (v && v.indexOf(q) !== -1)       { label = 'Village';       matchedValue = w.v; }
            else if (dBy && dBy.indexOf(q) !== -1)   { label = 'Donor';         matchedValue = w.dBy; }
            else if (dTo && dTo.indexOf(q) !== -1)   { label = 'Dedicated to';  matchedValue = w.dTo; }
            if (label) out.push({ key: entry.key, well: entry.well, type: entry.type, label: label, matchedValue: matchedValue });
        }
        return out;
    }

    function renderResults(matches, hasQuery) {
        if (!hasQuery) { searchResults.innerHTML = ''; return; }
        if (matches.length === 0) {
            searchResults.innerHTML = '<div class="awalp-search-no-results">No wells match your search</div>';
            return;
        }
        var html = matches.map(function (m) {
            var w = m.well;
            var hasLoc = w.lt != null && w.ln != null;
            var cls = ['awalp-search-result'];
            if (m.key === selectedKey) cls.push('awalp-selected');
            if (!hasLoc) cls.push('awalp-no-location');

            var titleParts = [w.v || '(unnamed)'];
            if (w.w) titleParts.push(w.w);
            var title = titleParts.join(' · ');

            var metaBits = [];
            if (m.label === 'Donor' || m.label === 'Dedicated to') metaBits.push(m.label + ': ' + m.matchedValue);
            var region = [w.di, w.re].filter(Boolean).join(', ');
            if (region) metaBits.push(region);
            if (!hasLoc) metaBits.push('no map location');
            metaBits.push(m.type === 'new' ? 'New well' : 'Repaired well');

            return '<div class="' + cls.join(' ') + '" data-key="' + escapeHtml(m.key) + '" role="option">' +
                '<div>' +
                    '<div class="awalp-search-result-name">' + escapeHtml(title) + '</div>' +
                    '<div class="awalp-search-result-meta">' + metaBits.map(escapeHtml).join(' · ') + '</div>' +
                '</div>' +
                '<span class="awalp-search-result-badge">' + escapeHtml(m.label) + '</span>' +
            '</div>';
        }).join('');
        searchResults.innerHTML = html;
    }

    function update() {
        var v = searchInput.value;
        searchClear.classList.toggle('awalp-visible', v.length > 0);
        renderResults(findMatches(v), v.trim().length > 0);
    }

    function openSearchPopover() {
        if (!searchInput.value.trim()) { closeSearchPopover(); return; }
        searchResults.dataset.open = 'true';
        searchResults.setAttribute('aria-hidden', 'false');
        searchInput.setAttribute('aria-expanded', 'true');
    }
    function closeSearchPopover() {
        searchResults.dataset.open = 'false';
        searchResults.setAttribute('aria-hidden', 'true');
        searchInput.setAttribute('aria-expanded', 'false');
    }

    searchInput.addEventListener('focus', openSearchPopover);
    searchInput.addEventListener('input', function () { update(); openSearchPopover(); });
    searchInput.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { closeSearchPopover(); searchInput.blur(); }
    });

    searchClear.addEventListener('click', function () {
        searchInput.value = '';
        update();
        closeSearchPopover();
        searchInput.focus();
    });

    document.addEventListener('mousedown', function (e) {
        if (!searchControl.contains(e.target)) closeSearchPopover();
    });

    searchResults.addEventListener('click', function (e) {
        var item = e.target.closest('.awalp-search-result');
        if (!item || item.classList.contains('awalp-no-location')) return;
        selectWell(item.dataset.key, { recenter: true });
    });

    // ---------- Selection + Drawer ----------
    var drawer = document.getElementById('awalp-well-drawer');
    var drawerTitle = document.getElementById('awalp-drawer-title');
    var drawerSubtitle = document.getElementById('awalp-drawer-subtitle');
    var drawerContent = document.getElementById('awalp-drawer-content');
    var drawerClose = document.getElementById('awalp-drawer-close');
    var drawerPeekExpand = document.getElementById('awalp-drawer-peek-expand');
    var drawerPeekDeselect = document.getElementById('awalp-drawer-peek-deselect');
    var drawerPeekName = document.getElementById('awalp-drawer-peek-name');
    if (!drawer || !drawerTitle || !drawerContent) return;

    L.DomEvent.disableClickPropagation(drawer);
    L.DomEvent.disableScrollPropagation(drawer);

    function setDrawerState(state) {
        drawer.dataset.state = state;
        drawer.setAttribute('aria-hidden', state !== 'expanded' ? 'true' : 'false');
        drawerPeekExpand.setAttribute('aria-expanded', state === 'expanded' ? 'true' : 'false');
    }

    function renderDrawer(reg) {
        var w = reg.well, type = reg.type;
        var typeLabel = type === 'new' ? 'New Well' : 'Repaired Well';

        drawerTitle.textContent = w.v || '(unnamed)';

        var subBits = [];
        if (w.w) subBits.push(escapeHtml(w.w));
        subBits.push(escapeHtml(typeLabel));
        var statusBadge = w.a
            ? '<span class="awalp-drawer-badge awalp-drawer-badge-active">Active</span>'
            : '<span class="awalp-drawer-badge awalp-drawer-badge-inactive">Inactive</span>';
        drawerSubtitle.innerHTML = '<span>' + subBits.join(' · ') + '</span>' + statusBadge;

        var rows = [];
        var add = function (label, val) {
            if (val != null && val !== '' && val !== '0') rows.push([label, val]);
        };
        add('People served', w.s ? w.s.toLocaleString() : '');
        add('District', w.di);
        add('Region', w.re);
        add(type === 'new' ? 'Installed' : 'Repaired', w.dt);
        add('Pump type', w.pt);
        add('Depth', w.dp);
        if (w.rd) add('Repair', w.rd);
        if (w.c) add('Notes', w.c);

        var bodyHTML = '<dl class="awalp-drawer-fields">';
        for (var i = 0; i < rows.length; i++) {
            bodyHTML += '<div class="awalp-drawer-field"><dt>' + escapeHtml(rows[i][0]) + '</dt><dd>' + escapeHtml(rows[i][1]) + '</dd></div>';
        }
        bodyHTML += '</dl>';

        if (w.dTo || w.dBy) {
            var parts = [];
            if (w.dTo) parts.push('Dedicated to ' + w.dTo);
            if (w.dBy) parts.push('by ' + w.dBy);
            bodyHTML += '<div class="awalp-drawer-dedication">' + escapeHtml(parts.join(' ')) + '</div>';
        }

        drawerContent.innerHTML = bodyHTML;
        drawerContent.scrollTop = 0;
        drawerPeekName.textContent = w.v || '(unnamed)';
        drawerPeekExpand.setAttribute('aria-label', 'Show details for ' + (w.v || 'selected well'));
    }

    function syncResultsSelection() {
        var els = searchResults.querySelectorAll('.awalp-search-result');
        for (var i = 0; i < els.length; i++) {
            els[i].classList.toggle('awalp-selected', els[i].dataset.key === selectedKey);
        }
    }

    function selectWell(key, opts) {
        opts = opts || {};
        var recenter = opts.recenter === true;
        var reg = markerRegistry.get(key);
        if (!reg) return;

        if (selectedKey && selectedKey !== key) {
            var prev = markerRegistry.get(selectedKey);
            if (prev) prev.marker.setIcon(defaultIconFor(prev));
        }

        selectedKey = key;
        reg.marker.setIcon(selectedIconFor());

        if (!map.hasLayer(reg.layer)) {
            map.addLayer(reg.layer);
            var cb = document.getElementById(reg.type === 'new' ? 'awalp-toggle-new' : 'awalp-toggle-repaired');
            if (cb) cb.checked = true;
        }

        var w = reg.well;
        if (recenter && w.lt != null && w.ln != null) {
            map.flyTo([w.lt, w.ln], 13, { duration: 0.8 });
        }

        renderDrawer(reg);
        setDrawerState('expanded');

        closeSearchPopover();
        syncResultsSelection();
    }

    function deselectWell() {
        if (selectedKey) {
            var prev = markerRegistry.get(selectedKey);
            if (prev) prev.marker.setIcon(defaultIconFor(prev));
        }
        selectedKey = null;
        setDrawerState('hidden');
        syncResultsSelection();
    }

    drawerClose.addEventListener('click', function () { setDrawerState('collapsed'); });
    drawerPeekExpand.addEventListener('click', function () { setDrawerState('expanded'); });
    drawerPeekDeselect.addEventListener('click', deselectWell);

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && drawer.dataset.state === 'expanded' && document.activeElement !== searchInput) {
            setDrawerState('collapsed');
        }
    });
})();
