(function () {
    'use strict';

    function normalizeText(value) {
        return String(value == null ? '' : value).trim().toLowerCase();
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.body || document.body.getAttribute('data-page') !== 'department-management') {
            return;
        }

        var search = document.getElementById('departmentSearch');
        if (!search) {
            return;
        }

        var rows = Array.prototype.slice.call(document.querySelectorAll('table tbody tr'));
        search.addEventListener('input', function () {
            var query = normalizeText(search.value);
            rows.forEach(function (row) {
                var text = normalizeText(row.textContent);
                row.style.display = query === '' || text.indexOf(query) !== -1 ? '' : 'none';
            });
        });
    });
})();
