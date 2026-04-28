(function () {
    'use strict';

    function normalizeText(value) {
        return String(value == null ? '' : value).trim().toLowerCase();
    }

    function isValidEmail(email) {
        return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
    }

    function normalizeId(value) {
        return String(value == null ? '' : value).trim().replace(/\s+/g, ' ');
    }

    function isValidEmployeeId(value) {
        return /^GRC\s(0[1-9]|1[0-2])\d{2}-\d{3}$/i.test(normalizeId(value));
    }

    function isValidStudentId(value) {
        return /^\d{4}-(0[1-9]|1[0-2])-\d{5}$/.test(normalizeId(value));
    }

    function shouldTreatAsStudentByEmployeeInput(value) {
        var normalized = normalizeId(value);
        if (normalized === '') {
            return false;
        }
        if (isValidStudentId(normalized)) {
            return true;
        }
        return normalized.length > 12; // Employee format length is 12: GRC MMYY-XXX
    }

    function isStrongPassword(password) {
        return String(password || '').length >= 8;
    }

    function roleNeedsProgram(role) {
        return ['hr', 'registrar', 'admin', 'superadmin'].indexOf(String(role || '')) === -1;
    }

    function showClientError(message) {
        var node = document.getElementById('clientError');
        if (!node) {
            if (window.alertify && typeof window.alertify.error === 'function') {
                window.alertify.error(message);
            } else {
                alert(message);
            }
            return;
        }
        node.textContent = message;
        node.classList.remove('is-hidden');
        if (window.alertify && typeof window.alertify.error === 'function') {
            window.alertify.error(message);
        }
    }

    function clearClientError() {
        var node = document.getElementById('clientError');
        if (!node) {
            return;
        }
        node.textContent = '';
        node.classList.add('is-hidden');
    }

    function confirmAction(message, onYes, onNo) {
        if (window.alertify && typeof window.alertify.confirm === 'function') {
            window.alertify.confirm(message, onYes, onNo);
            return;
        }

        if (window.confirm(message)) {
            if (typeof onYes === 'function') {
                onYes();
            }
            return;
        }

        if (typeof onNo === 'function') {
            onNo();
        }
    }

    function submitWithConfirmationBypass(form) {
        if (!form) {
            return;
        }
        form.dataset.confirmBypass = '1';
        form.submit();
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

    function validateBaseUserFields(form, requirePassword) {
        clearClientError();

        var fullName = form.querySelector('input[name="full_name"]');
        var lastName = form.querySelector('input[name="last_name"]');
        var firstName = form.querySelector('input[name="first_name"]');
        var email = form.querySelector('input[name="email"]');
        var employeeId = form.querySelector('input[name="employee_id"]');
        var studentId = form.querySelector('input[name="student_id"]');
        var programCode = form.querySelector('select[name="program_code"]');
        var role = form.querySelector('select[name="role"]');
        var password = form.querySelector('input[name="password"]');
        var selectedRole = role ? String(role.value || '') : '';

        if (fullName && normalizeText(fullName.value) === '') {
            showClientError('Full name is required.');
            fullName.focus();
            return false;
        }

        if (!fullName && firstName && lastName) {
            if (normalizeText(firstName.value) === '' || normalizeText(lastName.value) === '') {
                showClientError('Last name and first name are required.');
                if (normalizeText(lastName.value) === '') {
                    lastName.focus();
                } else {
                    firstName.focus();
                }
                return false;
            }
        }

        if (email && !isValidEmail(email.value)) {
            showClientError('Please enter a valid email address.');
            email.focus();
            return false;
        }

        if (roleNeedsProgram(selectedRole) && programCode && !programCode.disabled && normalizeText(programCode.value) === '') {
            showClientError('Please select a course/college.');
            programCode.focus();
            return false;
        }

        var employeeValue = employeeId ? normalizeId(employeeId.value) : '';
        var studentValue = studentId ? normalizeId(studentId.value) : '';

        if (selectedRole === 'student') {
            if (!isValidStudentId(studentValue)) {
                showClientError('Student ID must follow YYYY-MM-00000 (month 01-12).');
                if (studentId) {
                    studentId.focus();
                }
                return false;
            }
            if (employeeValue !== '') {
                showClientError('Leave Employee ID blank for student accounts.');
                if (employeeId) {
                    employeeId.focus();
                }
                return false;
            }
        } else {
            if (!isValidEmployeeId(employeeValue)) {
                showClientError('Employee ID must follow GRC MMYY-XXX (month 01-12).');
                if (employeeId) {
                    employeeId.focus();
                }
                return false;
            }
            if (studentValue !== '') {
                showClientError('Leave Student ID blank for non-student accounts.');
                if (studentId) {
                    studentId.focus();
                }
                return false;
            }
        }

        if (password) {
            var passwordValue = String(password.value || '');
            if (requirePassword && !isStrongPassword(passwordValue)) {
                showClientError('Password must be at least 8 characters.');
                password.focus();
                return false;
            }
            if (!requirePassword && passwordValue !== '' && !isStrongPassword(passwordValue)) {
                showClientError('New password must be at least 8 characters.');
                password.focus();
                return false;
            }
        }

        return true;
    }

    function setupManageUsersPage() {
        var search = document.getElementById('userSearch');
        var table = document.querySelector('table');
        var addModal = document.getElementById('addUserModal');
        var openModalBtn = document.getElementById('openAddUserModal');
        var closeModalBtn = document.getElementById('closeAddUserModal');
        var addUserForm = document.getElementById('addUserForm');

        function openModal() {
            if (!addModal) {
                return;
            }
            addModal.classList.add('show');
        }

        function closeModal() {
            if (!addModal) {
                return;
            }
            addModal.classList.remove('show');
            clearClientError();
        }

        if (openModalBtn) {
            openModalBtn.addEventListener('click', openModal);
        }

        if (closeModalBtn) {
            closeModalBtn.addEventListener('click', closeModal);
        }

        if (addModal) {
            addModal.addEventListener('click', function (event) {
                if (event.target === addModal) {
                    closeModal();
                }
            });
        }

        if (addUserForm) {
            setupRoleBasedIdFields(addUserForm);
            addUserForm.addEventListener('submit', function (event) {
                if (addUserForm.dataset.confirmBypass === '1') {
                    addUserForm.dataset.confirmBypass = '';
                    return;
                }

                if (!validateBaseUserFields(addUserForm, false)) {
                    event.preventDefault();
                    return;
                }

                event.preventDefault();
                confirmAction('Create this user account now?', function () {
                    submitWithConfirmationBypass(addUserForm);
                });
            });
        }

        if (search && table) {
            var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr'));
            search.addEventListener('input', function () {
                var q = normalizeText(search.value);
                rows.forEach(function (row) {
                    var text = normalizeText(row.textContent);
                    row.style.display = q === '' || text.indexOf(q) !== -1 ? '' : 'none';
                });
            });
        }

        var actionForms = Array.prototype.slice.call(document.querySelectorAll('form.inline'));
        actionForms.forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (form.dataset.confirmBypass === '1') {
                    form.dataset.confirmBypass = '';
                    return;
                }

                var actionInput = form.querySelector('input[name="action"]');
                var action = actionInput ? actionInput.value : '';

                if (action === 'toggle_active') {
                    var activeButton = form.querySelector('button[type="submit"]');
                    var activeVerb = activeButton ? String(activeButton.textContent || '').trim() : 'Update';
                    event.preventDefault();
                    confirmAction(activeVerb + ' this user account?', function () {
                        submitWithConfirmationBypass(form);
                    });
                    return;
                }
            });
        });

        var deleteLinks = Array.prototype.slice.call(document.querySelectorAll('.js-delete-link'));
        deleteLinks.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                confirmAction('Open delete page for this user?', function () {
                    window.location.href = link.href;
                });
            });
        });
    }

    function setupAddUserPage() {
        var form = document.getElementById('addUserForm');
        if (!form) {
            return;
        }

        setupRoleBasedIdFields(form);
        setupPasswordToggles(form);

        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmBypass === '1') {
                form.dataset.confirmBypass = '';
                return;
            }

            if (!validateBaseUserFields(form, false)) {
                event.preventDefault();
                return;
            }

            event.preventDefault();
            confirmAction('Create this user account now?', function () {
                submitWithConfirmationBypass(form);
            });
        });
    }

    function setupRoleBasedIdFields(form) {
        var roleNode = form.querySelector('select[name="role"]');
        var employeeNode = form.querySelector('input[name="employee_id"]');
        var studentNode = form.querySelector('input[name="student_id"]');
        var programNode = form.querySelector('select[name="program_code"]');
        var lastNameNode = form.querySelector('input[name="last_name"]');
        var hintNode = document.getElementById('defaultPasswordHint');
        var employeeWrap = form.querySelector('.employee-id-field');
        var studentWrap = form.querySelector('.student-id-field');
        var programWrap = form.querySelector('.program-field');

        function renderDefaultPasswordHint() {
            if (!hintNode) {
                return;
            }

            var role = roleNode ? String(roleNode.value || '') : '';
            var isStudent = role === 'student';
            var lastName = normalizeId(lastNameNode ? lastNameNode.value : '').replace(/\s+/g, '');
            var suffix = isStudent
                ? normalizeId(studentNode ? studentNode.value : '')
                : normalizeId(employeeNode ? employeeNode.value : '').toUpperCase();

            if (lastName === '' || suffix === '') {
                hintNode.innerHTML = '<strong>Default Password:</strong> (auto-generated after you complete Last Name and ID)';
                return;
            }

            hintNode.innerHTML = '<strong>Default Password:</strong> ' + lastName + '-' + suffix;
        }

        function maybeClassifyEmployeeAsStudent() {
            if (!roleNode || !employeeNode || !studentNode) {
                return;
            }

            var currentRole = String(roleNode.value || '');
            if (currentRole === 'student') {
                return;
            }

            var employeeValue = normalizeId(employeeNode.value).toUpperCase();
            if (employeeValue === '' || !shouldTreatAsStudentByEmployeeInput(employeeValue)) {
                return;
            }

            roleNode.value = 'student';
            studentNode.value = employeeValue;
            employeeNode.value = '';
            syncRoleIdFields();

            if (window.alertify && typeof window.alertify.message === 'function') {
                window.alertify.message('Detected student ID input. Role switched to Student.');
            }
        }

        function syncRoleIdFields() {
            var role = roleNode ? String(roleNode.value || '') : '';
            var isStudent = role === 'student';
            var programRequired = roleNeedsProgram(role);

            if (employeeWrap) {
                employeeWrap.style.display = isStudent ? 'none' : '';
            }

            if (studentWrap) {
                studentWrap.style.display = isStudent ? '' : 'none';
            }

            if (employeeNode) {
                employeeNode.disabled = isStudent;
                employeeNode.required = !isStudent;
                if (isStudent) {
                    employeeNode.value = '';
                }
            }

            if (studentNode) {
                studentNode.disabled = !isStudent;
                studentNode.required = isStudent;
                if (!isStudent) {
                    studentNode.value = '';
                }
            }

            if (programWrap) {
                programWrap.style.display = programRequired ? '' : 'none';
            }

            if (programNode) {
                programNode.disabled = !programRequired;
                programNode.required = programRequired;
                if (!programRequired) {
                    programNode.value = '';
                }
            }

            renderDefaultPasswordHint();
        }

        if (roleNode) {
            roleNode.addEventListener('change', syncRoleIdFields);
            syncRoleIdFields();
        }

        [employeeNode, studentNode, lastNameNode].forEach(function (node) {
            if (node) {
                node.addEventListener('input', renderDefaultPasswordHint);
            }
        });

        if (employeeNode) {
            employeeNode.addEventListener('input', maybeClassifyEmployeeAsStudent);
            employeeNode.addEventListener('blur', maybeClassifyEmployeeAsStudent);
        }

        renderDefaultPasswordHint();
    }

    function setupUpdateUserPage() {
        var form = document.getElementById('updateUserForm');
        if (!form) {
            return;
        }

        setupRoleBasedIdFields(form);
        setupPasswordToggles(form);

        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmBypass === '1') {
                form.dataset.confirmBypass = '';
                return;
            }

            if (!validateBaseUserFields(form, false)) {
                event.preventDefault();
                return;
            }

            event.preventDefault();
            confirmAction('Save user account changes?', function () {
                submitWithConfirmationBypass(form);
            });
        });
    }

    function setupDeleteUserPage() {
        var form = document.getElementById('deleteUserForm');
        if (!form) {
            return;
        }

        form.addEventListener('submit', function (event) {
            if (form.dataset.confirmBypass === '1') {
                form.dataset.confirmBypass = '';
                return;
            }

            event.preventDefault();
            confirmAction('This will permanently delete the user. Continue?', function () {
                submitWithConfirmationBypass(form);
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var page = document.body ? document.body.getAttribute('data-page') : '';

        if (page === 'manage-users') {
            setupManageUsersPage();
            return;
        }

        if (page === 'add-user') {
            setupAddUserPage();
            return;
        }

        if (page === 'update-user') {
            setupUpdateUserPage();
            return;
        }

        if (page === 'delete-user') {
            setupDeleteUserPage();
        }
    });
})();
