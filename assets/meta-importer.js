(function($){
    'use strict';

    $(function(){
        if (typeof FFASSEOAUTOAI_META_IMPORT === 'undefined') {
            return;
        }

        var config = FFASSEOAUTOAI_META_IMPORT;
        var $panel = $('#ffasseoautoai-meta-importer');
        if (!$panel.length) {
            return;
        }

        var $previewButton = $('#ffasseoautoai-import-preview');
        var $startButton = $('#ffasseoautoai-import-start');
        var $resumeButton = $('#ffasseoautoai-import-resume');
        var $rollbackButton = $('#ffasseoautoai-import-rollback');
        var $results = $('#ffasseoautoai-import-preview-results');
        var $progressWrap = $('#ffasseoautoai-import-progress-wrap');
        var $progress = $('#ffasseoautoai-import-progress');
        var $progressText = $('#ffasseoautoai-import-progress-text');
        var previewReady = false;
        var hasPendingImport = $resumeButton.length > 0;

        function selectedValues() {
            var types = [];
            $panel.find('input[name="ffasseoautoai_import_post_types[]"]:checked').each(function(){
                types.push($(this).val());
            });
            return {
                provider: $panel.find('input[name="ffasseoautoai_import_provider"]:checked').val() || '',
                post_types: types,
                mode: $panel.find('input[name="ffasseoautoai_import_mode"]:checked').val() || 'fill_empty'
            };
        }

        function request(action, data) {
            return $.ajax({
                url: config.ajax_url,
                method: 'POST',
                dataType: 'json',
                data: $.extend({
                    action: action,
                    nonce: config.nonce
                }, data || {})
            }).then(function(response){
                if (!response || !response.success) {
                    var message = response && response.data && response.data.message ? response.data.message : config.strings.request_failed;
                    return $.Deferred().reject({ message: message }).promise();
                }
                return response.data;
            }, function(xhr){
                var message = config.strings.request_failed;
                if (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.message) {
                    message = xhr.responseJSON.data.message;
                }
                return $.Deferred().reject({ message: message }).promise();
            });
        }

        function showMessage(message, type) {
            var css = type === 'error' ? 'notice notice-error inline' : 'notice notice-success inline';
            $results.empty().append($('<div>').addClass(css).append($('<p>').text(message)));
        }

        function appendSummaryList(data) {
            var $list = $('<ul>').addClass('ffasseoautoai-import-summary');
            $list.append($('<li>').text('Content items imported: ' + data.imported_posts));
            $list.append($('<li>').text('Meta descriptions imported: ' + data.fields_imported.description));
            $list.append($('<li>').text('Index/noindex settings imported: ' + data.fields_imported.indexing));
            $list.append($('<li>').text('Follow/nofollow settings imported: ' + data.fields_imported.following));
            $list.append($('<li>').text('Existing FFAS SEO Auto AI fields preserved: ' + data.skipped_existing));
            $list.append($('<li>').text('Descriptions skipped because of unsupported template variables: ' + data.skipped_templates));
            $list.append($('<li>').text('Errors: ' + data.errors));
            $results.append($list);
        }

        function renderPreview(data) {
            $results.empty();
            var $notice = $('<div>').addClass(data.blocked ? 'notice notice-error inline' : 'notice notice-info inline');
            $notice.append($('<p>').text(data.total + ' content item(s) with importable ' + data.provider_label + ' metadata were found.'));
            if (data.blocked) {
                $notice.append($('<p>').text('Import is locked until these plugins are deactivated: ' + data.active_plugins.join(', ') + '.'));
            }
            $results.append($notice);

            if (data.sample && data.sample.length) {
                var $table = $('<table>').addClass('widefat striped ffasseoautoai-import-preview-table');
                var $head = $('<tr>')
                    .append($('<th>').text('Content'))
                    .append($('<th>').text('Type'))
                    .append($('<th>').text('Meta description'))
                    .append($('<th>').text('Indexing'))
                    .append($('<th>').text('Link following'));
                $table.append($('<thead>').append($head));
                var $body = $('<tbody>');
                data.sample.forEach(function(item){
                    var description = item.template_skipped ? 'Skipped: unsupported template variables' : (item.description || 'No explicit description');
                    $body.append(
                        $('<tr>')
                            .append($('<td>').text(item.title + ' (#' + item.id + ')'))
                            .append($('<td>').text(item.post_type))
                            .append($('<td>').text(description))
                            .append($('<td>').text(item.index))
                            .append($('<td>').text(item.follow))
                    );
                });
                $table.append($body);
                $results.append($('<h3>').text('Sample')).append($table);
            }

            previewReady = data.total > 0 && !data.blocked && !hasPendingImport;
            $startButton.prop('disabled', !previewReady);
        }

        function updateProgress(data, label) {
            $progressWrap.prop('hidden', false);
            $progress.val(data.percent).text(data.percent + '%');
            $progressText.text(label + ' ' + data.processed + ' of ' + data.total + ' (' + data.percent + '%).');
        }

        function fail(error) {
            showMessage(error && error.message ? error.message : config.strings.request_failed, 'error');
            $previewButton.prop('disabled', false);
            $rollbackButton.prop('disabled', false);
            $progressWrap.prop('hidden', true);
        }

        $panel.on('change', 'input[name="ffasseoautoai_import_provider"], input[name="ffasseoautoai_import_post_types[]"], input[name="ffasseoautoai_import_mode"]', function(){
            previewReady = false;
            $startButton.prop('disabled', true);
        });

        $previewButton.on('click', function(){
            var values = selectedValues();
            if (!values.provider) {
                showMessage(config.strings.choose_provider, 'error');
                return;
            }
            if (!values.post_types.length) {
                showMessage(config.strings.choose_types, 'error');
                return;
            }

            previewReady = false;
            $startButton.prop('disabled', true);
            $previewButton.prop('disabled', true);
            $results.empty().append($('<p>').text(config.strings.previewing));
            request('ffasseoautoai_meta_import_preview', values).then(renderPreview, fail).always(function(){
                $previewButton.prop('disabled', false);
            });
        });

        function runImportBatch() {
            request('ffasseoautoai_meta_import_batch').then(function(data){
                updateProgress(data, 'Processed');
                if (data.done) {
                    showMessage('Metadata import completed successfully.', 'success');
                    appendSummaryList(data);
                    $previewButton.prop('disabled', false);
                    $startButton.prop('disabled', true);
                    $resumeButton.prop('disabled', true);
                    hasPendingImport = false;
                    return;
                }
                window.setTimeout(runImportBatch, 50);
            }, fail);
        }

        $startButton.on('click', function(){
            if (!previewReady || !window.confirm(config.strings.confirm_import)) {
                return;
            }
            var values = selectedValues();
            $previewButton.prop('disabled', true);
            $startButton.prop('disabled', true);
            $results.empty().append($('<p>').text(config.strings.starting));
            request('ffasseoautoai_meta_import_start', values).then(function(data){
                updateProgress(data, 'Processed');
                runImportBatch();
            }, fail);
        });

        $resumeButton.on('click', function(){
            $resumeButton.prop('disabled', true);
            $previewButton.prop('disabled', true);
            $startButton.prop('disabled', true);
            $results.empty().append($('<p>').text('Resuming metadata import...'));
            runImportBatch();
        });

        function runRollbackBatch() {
            request('ffasseoautoai_meta_import_rollback_batch').then(function(data){
                updateProgress(data, 'Restored');
                if (data.done) {
                    showMessage('The last metadata import was undone.', 'success');
                    var $list = $('<ul>').addClass('ffasseoautoai-import-summary');
                    $list.append($('<li>').text('Content items restored: ' + data.restored_posts));
                    $list.append($('<li>').text('Fields restored: ' + data.restored_fields));
                    $list.append($('<li>').text('Fields preserved because they were edited after import: ' + data.skipped_modified));
                    $list.append($('<li>').text('Errors: ' + data.errors));
                    $results.append($list);
                    $rollbackButton.prop('disabled', true);
                    return;
                }
                window.setTimeout(runRollbackBatch, 50);
            }, fail);
        }

        $rollbackButton.on('click', function(){
            if (!window.confirm(config.strings.confirm_rollback)) {
                return;
            }
            $rollbackButton.prop('disabled', true);
            request('ffasseoautoai_meta_import_rollback_start').then(function(data){
                updateProgress(data, 'Restored');
                runRollbackBatch();
            }, fail);
        });
    });
})(jQuery);
