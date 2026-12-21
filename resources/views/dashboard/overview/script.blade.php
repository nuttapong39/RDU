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

    // ---- the status buttons and the category tabs hide rows of the KPI table (in the browser; nothing reloads) ----
    var rows   = [].slice.call(root.querySelectorAll('.ov-row'));
    var tabs   = [].slice.call(root.querySelectorAll('[data-ov-tab]'));
    var counts = [].slice.call(root.querySelectorAll('[data-ov-status]'));
    var tab = 'all', status = '';

    function apply() {
        var shown = 0;
        rows.forEach(function (r) {
            var ok = (!status || r.getAttribute('data-status') === status) && (tab === 'all' || r.getAttribute('data-cat') === tab);
            r.hidden = !ok;
            if (ok) { shown++; }
        });
        document.getElementById('ov-table-empty').hidden = shown !== 0;
        document.getElementById('ov-table-count').textContent = '(' + shown + ' จาก ' + rows.length + ' ตัวชี้วัด)';
    }

    tabs.forEach(function (btn) {
        btn.addEventListener('click', function () {
            tab = btn.getAttribute('data-ov-tab');
            tabs.forEach(function (b) { b.setAttribute('aria-pressed', b === btn ? 'true' : 'false'); });
            apply();
        });
    });
    // A second press on the same count clears the filter.
    counts.forEach(function (btn) {
        btn.addEventListener('click', function () {
            status = status === btn.getAttribute('data-ov-status') ? '' : btn.getAttribute('data-ov-status');
            counts.forEach(function (b) { b.setAttribute('aria-pressed', b.getAttribute('data-ov-status') === status ? 'true' : 'false'); });
            apply();
            if (status) { document.getElementById('ov-table-title').scrollIntoView({ behavior: 'smooth', block: 'start' }); }
        });
    });
})();
</script>
