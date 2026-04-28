(function () {
    'use strict';

    var shownToastMap = {};

    function normalize(value) {
        return String(value || '').trim().toLowerCase();
    }

    function toast(type, message) {
        if (!message) {
            return;
        }

        var key = normalize(type + '|' + message);
        if (shownToastMap[key]) {
            return;
        }
        shownToastMap[key] = true;
        window.setTimeout(function () {
            delete shownToastMap[key];
        }, 2500);

        if (!window.alertify) {
            return;
        }

        if (type === 'success' && typeof window.alertify.success === 'function') {
            window.alertify.success(message);
            return;
        }

        if (type === 'error' && typeof window.alertify.error === 'function') {
            window.alertify.error(message);
            return;
        }

        if (typeof window.alertify.message === 'function') {
            window.alertify.message(message);
        }
    }

    function confirmAction(message, onYes) {
        if (window.alertify && typeof window.alertify.confirm === 'function') {
            window.alertify.confirm(message, onYes);
            return;
        }

        if (window.confirm(message) && typeof onYes === 'function') {
            onYes();
        }
    }

    function submitFormWithBypass(form) {
        if (!form) {
            return;
        }
        form.dataset.confirmBypassGlobal = '1';
        if (typeof form.requestSubmit === 'function') {
            form.requestSubmit();
            return;
        }
        form.submit();
    }

    function inferConfirmMessage(anchor) {
        if (!anchor) {
            return '';
        }

        var explicit = String(anchor.getAttribute('data-confirm') || '').trim();
        if (explicit !== '') {
            return explicit;
        }

        if (anchor.hasAttribute('data-no-confirm')) {
            return '';
        }

        var text = normalize(anchor.textContent);
        if (text === '') {
            return '';
        }

        if (text.indexOf('delete') !== -1) {
            return 'Continue to delete action?';
        }

        if (text.indexOf('deactivate') !== -1) {
            return 'Continue and deactivate this record?';
        }

        if (text.indexOf('logout') !== -1) {
            return 'Logout now?';
        }

        if (text.indexOf('edit') === 0 || text === 'edit') {
            return 'Open edit page?';
        }

        if (text.indexOf('back') === 0 || text === 'cancel') {
            return 'Leave this page and continue?';
        }

        return '';
    }

    function toastInlineMessages() {
        var nodes = Array.prototype.slice.call(document.querySelectorAll('.alert, .msg.good, .msg.bad'));
        nodes.forEach(function (node) {
            var text = String(node.textContent || '').trim();
            if (text === '' || node.getAttribute('data-toast-seen') === '1') {
                return;
            }

            var type = 'message';
            if (node.classList.contains('alert-success') || node.classList.contains('good')) {
                type = 'success';
            } else if (node.classList.contains('bad') || node.classList.contains('alert')) {
                type = 'error';
            }

            toast(type, text);
            node.setAttribute('data-toast-seen', '1');
        });
    }

    function wireAnchorConfirms() {
        document.addEventListener('click', function (event) {
            var anchor = event.target instanceof Element ? event.target.closest('a[href]') : null;
            if (!anchor) {
                return;
            }

            var href = String(anchor.getAttribute('href') || '').trim();
            if (href === '' || href === '#' || href.indexOf('javascript:') === 0) {
                return;
            }

            var message = inferConfirmMessage(anchor);
            if (message === '') {
                return;
            }

            event.preventDefault();
            confirmAction(message, function () {
                if (anchor.target && normalize(anchor.target) === '_blank') {
                    window.open(anchor.href, '_blank');
                    return;
                }
                window.location.href = anchor.href;
            });
        }, true);
    }

    function wireFormConfirms() {
        document.addEventListener('submit', function (event) {
            var form = event.target instanceof HTMLFormElement ? event.target : null;
            if (!form) {
                return;
            }

            if (form.dataset.confirmBypassGlobal === '1') {
                form.dataset.confirmBypassGlobal = '';
                return;
            }

            if (!form.hasAttribute('data-confirm')) {
                return;
            }

            var message = String(form.getAttribute('data-confirm') || '').trim();
            if (message === '') {
                return;
            }

            event.preventDefault();
            confirmAction(message, function () {
                submitFormWithBypass(form);
            });
        }, true);
    }

    function toastQueryParams() {
        var params = new URLSearchParams(window.location.search);
        var message = String(params.get('message') || '').trim();
        var error = String(params.get('error') || '').trim();
        var queued = String(params.get('queued') || '').trim();
        var sent = String(params.get('sent') || '').trim();

        if (message !== '') {
            toast('success', message);
        }
        if (error !== '') {
            toast('error', error);
        }
        if (queued !== '' && queued !== '0') {
            toast('success', 'Queued reminders: ' + queued);
        }
        if (sent !== '' && sent !== '0') {
            toast('success', 'Processed reminders: ' + sent);
        }
    }

    document.addEventListener('DOMContentLoaded', function () {
        toastQueryParams();
        toastInlineMessages();
        wireAnchorConfirms();
        wireFormConfirms();
    });
})();
