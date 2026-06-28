/**
 * Excel Schools Sync - Admin JavaScript
 * Version: 2.0.0 | Author: Valentine T Mabheka
 */
(function($) {
    'use strict';

    function showStatus(msg, isError) {
        var el = $('#ess-status, #ess-manual-status');
        el.removeClass('success error').addClass(isError ? 'error' : 'success').html(msg).show();
        setTimeout(function() { el.fadeOut(); }, 8000);
    }

    function ajaxAction(action, btn) {
        var origText = btn.html();
        btn.prop('disabled', true).html('<span class="ess-spinner"></span> Syncing...');
        $.post(ess_ajax.ajax_url, { action: action, nonce: ess_ajax.nonce }, function(resp) {
            btn.prop('disabled', false).html(origText);
            if (resp.success) {
                var d = resp.data;
                var msg = '✅ Sync complete.';
                if (d.push) msg += ' Pushed: ' + (d.push.pushed || 0) + '/' + (d.push.total || 0) + '.';
                if (d.pull) msg += ' Pulled: ' + (d.pull.pulled || 0) + '/' + (d.pull.total || 0) + '.';
                if (d.error) msg = '⚠ ' + d.error;
                showStatus(msg, !!d.error);
                if (!d.error) setTimeout(function() { location.reload(); }, 2000);
            } else {
                btn.prop('disabled', false).html(origText);
                showStatus('❌ Error: ' + (resp.data || 'Unknown error'), true);
            }
        }).fail(function() {
            btn.prop('disabled', false).html(origText);
            showStatus('❌ Connection error.', true);
        });
    }

    $(document).ready(function() {
        $('#ess-btn-sync, #ess-btn-manual-push-and-pull').on('click', function() { ajaxAction('ess_trigger_sync', $(this)); });
        $('#ess-btn-push, #ess-btn-manual-push').on('click', function() { ajaxAction('ess_push_all', $(this)); });
        $('#ess-btn-pull, #ess-btn-manual-pull').on('click', function() { ajaxAction('ess_pull_all', $(this)); });
        $('#ess-btn-full-import, #ess-btn-manual-full-import').on('click', function() { ajaxAction('ess_full_import', $(this)); });
        $('#ess-btn-test').on('click', function() {
            var btn = $(this);
            btn.prop('disabled', true).html('<span class="ess-spinner"></span> Testing...');
            $.post(ess_ajax.ajax_url, { action: 'ess_test_connection', nonce: ess_ajax.nonce }, function(resp) {
                btn.prop('disabled', false).html('🔌 Test Connection');
                if (resp.success && resp.data.success) {
                    var d = resp.data;
                    showStatus('✅ Connected! Flask v' + d.flask_version + ' | Students: ' + d.flask_students + ' | Staff: ' + d.flask_staff, false);
                } else {
                    showStatus('❌ Connection failed: ' + (resp.data.error || 'Unknown'), true);
                }
            });
        });
        $('#ess-btn-clear-log').on('click', function() {
            if (!confirm('Clear all sync logs?')) return;
            $.post(ess_ajax.ajax_url, { action: 'ess_clear_sync_log', nonce: ess_ajax.nonce }, function() {
                showStatus('✅ Sync logs cleared.', false);
                setTimeout(function() { location.reload(); }, 1500);
            });
        });
    });

})(jQuery);
