<script>
(function () {
    var root = document.getElementById('ov-root');
    if (!root) { return; }

    // ---- trend chart: show the pane of the chosen KPI ----
    var kpiSelect = document.getElementById('ov-trend-kpi');
    if (kpiSelect) {
        kpiSelect.addEventListener('change', function () {
            [].forEach.call(root.querySelectorAll('[data-trend-pane]'), function (pane) {
                pane.hidden = pane.getAttribute('data-trend-pane') !== kpiSelect.value;
            });
        });
    }

    // ---- filters + category tabs: hide rows of the KPI table and the heatmap ----
    var filters = { cat: 'ov-f-cat', status: 'ov-f-st', dir: 'ov-f-dir', small: 'ov-f-small' };
    var rows   = [].slice.call(root.querySelectorAll('.ov-row'));
    var hmRows = [].slice.call(root.querySelectorAll('.ov-hm-row'));
    var hmGrps = [].slice.call(root.querySelectorAll('.ov-hm-grp'));
    var tabs   = [].slice.call(root.querySelectorAll('[data-ov-tab]'));
    var tab    = 'all';

    function value(key) { return document.getElementById(filters[key]).value; }
    function matches(el, ignoreTab) {
        var ok = (!value('cat')    || el.getAttribute('data-cat')    === value('cat'))
              && (!value('status') || el.getAttribute('data-status') === value('status'))
              && (!value('dir')    || el.getAttribute('data-dir')    === value('dir'))
              && (!value('small')  || el.getAttribute('data-small')  === value('small'));
        return ok && (ignoreTab || tab === 'all' || el.getAttribute('data-cat') === tab);
    }

    function apply() {
        var shown = 0;
        rows.forEach(function (r) { var ok = matches(r, false); r.hidden = !ok; if (ok) { shown++; } });
        document.getElementById('ov-table-empty').hidden = shown !== 0;
        document.getElementById('ov-table-count').textContent = '(' + shown + ' จาก ' + rows.length + ' ตัวชี้วัด)';

        var hmShown = 0, catsShown = {};
        hmRows.forEach(function (r) { var ok = matches(r, true); r.hidden = !ok; if (ok) { hmShown++; catsShown[r.getAttribute('data-cat')] = true; } });
        hmGrps.forEach(function (g) { g.hidden = !catsShown[g.getAttribute('data-cat')]; });
        document.getElementById('ov-hm-empty').hidden = hmShown !== 0;
    }

    Object.keys(filters).forEach(function (key) { document.getElementById(filters[key]).addEventListener('change', apply); });
    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            tab = btn.getAttribute('data-ov-tab');
            tabs.forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
            apply();
        });
    });
})();
</script>
