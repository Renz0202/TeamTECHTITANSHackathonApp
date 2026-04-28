(function () {
    'use strict';

    function escapeHtml(value) {
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function setText(id, value) {
        var node = document.getElementById(id);
        if (node) {
            node.textContent = String(value ?? '0');
        }
    }

    async function refreshStats() {
        try {
            var response = await fetch('get_stats.php', { headers: { Accept: 'application/json' } });
            if (!response.ok) {
                return;
            }

            var data = await response.json();
            var stats = data.stats || {};

            setText('stat-users-total', stats.users_total ?? '0');
            setText('stat-users-locked', stats.users_locked ?? '0');
            setText('stat-teachers-total', stats.teachers_total ?? '0');
            setText('stat-submissions-total', stats.submissions_total ?? '0');

            var body = document.getElementById('top-composite-body');
            if (!body) {
                return;
            }

            var rows = Array.isArray(data.top_composite) ? data.top_composite : [];
            if (rows.length === 0) {
                body.innerHTML = '<tr><td colspan="5">No evaluation data yet.</td></tr>';
                return;
            }

            body.innerHTML = rows.slice(0, 5).map(function (item) {
                return '<tr>'
                    + '<td>' + escapeHtml(item.teacher_name ?? '') + '</td>'
                    + '<td>' + escapeHtml(item.program_name ?? 'N/A') + '</td>'
                    + '<td>' + Number(item.student_avg ?? 0).toFixed(2) + '</td>'
                    + '<td>' + Number(item.program_head_avg ?? 0).toFixed(2) + '</td>'
                    + '<td><strong>' + Number(item.composite_score ?? 0).toFixed(2) + '</strong></td>'
                    + '</tr>';
            }).join('');
        } catch (e) {
            // Keep current values when polling fails.
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.body || document.body.getAttribute('data-page') !== 'superadmin-dashboard') {
            return;
        }

        setInterval(refreshStats, 20000);
    });
})();
