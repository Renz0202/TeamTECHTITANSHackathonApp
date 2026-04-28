(function () {
    'use strict';

    function normalizeId(value) {
        return String(value || '').trim().replace(/\s+/g, ' ');
    }

    function canonicalEmployeeId(value) {
        var normalized = String(value || '').toUpperCase().trim();
        var match = normalized.match(/^GRC[\s-]*(0[1-9]|1[0-2])(\d{2})[\s-]*(\d{3})$/);
        if (!match) {
            return '';
        }
        return 'GRC ' + match[1] + match[2] + '-' + match[3];
    }

    function canonicalStudentId(value) {
        var normalized = String(value || '').trim();
        var match = normalized.match(/^(\d{4})[\s-]*(0[1-9]|1[0-2])[\s-]*(\d{5})$/);
        if (!match) {
            return '';
        }
        return match[1] + '-' + match[2] + '-' + match[3];
    }

    function isValidEmployeeId(value) {
        return canonicalEmployeeId(value) !== '';
    }

    function isValidStudentId(value) {
        return canonicalStudentId(value) !== '';
    }

    function shouldTreatAsStudent(value) {
        var normalized = normalizeId(value);
        if (normalized === '') {
            return false;
        }
        if (isValidStudentId(normalized)) {
            return true;
        }
        return normalized.length > 12; // employee format length is 12: GRC MMYY-XXX
    }

    function isValidEmail(value) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(value || '').trim());
    }

    function formatEmployeeForInput(value) {
        var upper = String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
        if (upper === '') {
            return '';
        }

        if (!/^G/.test(upper)) {
            return String(value || '').toUpperCase();
        }

        if (upper === 'G') {
            return 'G';
        }
        if (upper === 'GR') {
            return 'GR';
        }
        if (!upper.startsWith('GRC')) {
            return upper;
        }

        var digits = upper.slice(3).replace(/\D/g, '').slice(0, 7);
        if (digits.length === 0) {
            return 'GRC';
        }
        if (digits.length <= 4) {
            return 'GRC ' + digits;
        }
        return 'GRC ' + digits.slice(0, 4) + '-' + digits.slice(4);
    }

    function formatStudentForInput(value) {
        var digits = String(value || '').replace(/\D/g, '').slice(0, 11);
        if (digits.length <= 4) {
            return digits;
        }
        if (digits.length <= 6) {
            return digits.slice(0, 4) + '-' + digits.slice(4);
        }
        return digits.slice(0, 4) + '-' + digits.slice(4, 6) + '-' + digits.slice(6);
    }

    function autoArrangeLoginId(value) {
        var raw = String(value || '');
        var trimmed = raw.trim();
        if (trimmed === '' || trimmed.indexOf('@') !== -1) {
            return trimmed;
        }

        if (/^\d/.test(trimmed)) {
            return formatStudentForInput(trimmed);
        }

        if (/^\s*g/i.test(trimmed)) {
            return formatEmployeeForInput(trimmed);
        }

        return trimmed;
    }

    function showError(message) {
        var node = document.getElementById('clientError');
        if (!node) {
            return;
        }
        node.textContent = message;
        node.style.display = 'block';
    }

    function clearError() {
        var node = document.getElementById('clientError');
        if (!node) {
            return;
        }
        node.textContent = '';
        node.style.display = 'none';
    }

    function setupPasswordToggles(root) {
        var scope = root || document;
        var toggles = Array.prototype.slice.call(scope.querySelectorAll('.password-toggle[data-toggle-password]'));
        toggles.forEach(function (toggle) {
            toggle.addEventListener('click', function () {
                var targetId = String(toggle.getAttribute('data-toggle-password') || '');
                if (!targetId) {
                    return;
                }

                var input = document.getElementById(targetId);
                if (!input) {
                    return;
                }

                var reveal = input.type === 'password';
                input.type = reveal ? 'text' : 'password';
                toggle.classList.toggle('is-visible', reveal);
                toggle.setAttribute('aria-label', reveal ? 'Hide password' : 'Show password');
                toggle.setAttribute('title', reveal ? 'Hide password' : 'Show password');
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        if (!document.body || document.body.getAttribute('data-page') !== 'login') {
            return;
        }

        var form = document.getElementById('loginForm');
        if (!form) {
            return;
        }

        setupPasswordToggles(form);

        var loginIdNode = document.getElementById('login_id');
        if (loginIdNode) {
            loginIdNode.addEventListener('input', function () {
                var arranged = autoArrangeLoginId(loginIdNode.value);
                if (arranged !== loginIdNode.value) {
                    loginIdNode.value = arranged;
                }
            });

            loginIdNode.addEventListener('blur', function () {
                loginIdNode.value = normalizeId(loginIdNode.value);
            });
        }

        form.addEventListener('submit', function (event) {
            clearError();

            var passwordNode = document.getElementById('password');
            var loginId = loginIdNode ? loginIdNode.value : '';
            var password = passwordNode ? passwordNode.value : '';

            if (loginIdNode) {
                loginId = autoArrangeLoginId(loginIdNode.value);
                loginIdNode.value = loginId;
            }

            if (!isValidEmployeeId(loginId) && !shouldTreatAsStudent(loginId) && !isValidEmail(loginId)) {
                event.preventDefault();
                showError('Invalid Login ID format. Use GRC MMYY-XXX, YYYY-MM-00000, or email.');
                if (loginIdNode) {
                    loginIdNode.focus();
                }
                return;
            }

            if (String(password || '').length < 1) {
                event.preventDefault();
                showError('Please enter your password.');
                if (passwordNode) {
                    passwordNode.focus();
                }
            }
        });
    });
})();
