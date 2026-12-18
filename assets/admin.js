(function($){
    $(function(){
        var $wrap = $('.ffasseoautoai-wrap');
        if ($wrap.length) {
            $wrap.find('button').not('.button').addClass('button');
        }

        $('.ffasseoautoai-wrap').on('click', '.ffasseoautoai-sensitive-toggle', function(e) {
            e.preventDefault();
            var $button = $(this);
            var $input = $button.siblings('.ffasseoautoai-sensitive-input');
            if (!$input.length) {
                return;
            }

            var isHidden = $input.attr('type') === 'password';
            $input.attr('type', isHidden ? 'text' : 'password');
            $button.attr('aria-label', isHidden ? $button.data('hide-label') : $button.data('show-label'));
            $button.find('.dashicons')
                .toggleClass('dashicons-visibility', !isHidden)
                .toggleClass('dashicons-hidden', isHidden);
        });

        // Read-only-on-load prevents password managers from treating API fields
        // as login-password fields. A deliberate user interaction unlocks them.
        $('.ffasseoautoai-wrap').on('pointerdown keydown focus', '.ffasseoautoai-sensitive-input[readonly]', function() {
            $(this).removeAttr('readonly');
        });

        var $scanForm = $('#ffasseoautoai-scan-form');
        if ($scanForm.length) {
            $scanForm.on('submit', function() {
                var $overlay = $('#ffasseoautoai-scan-overlay');
                if ($overlay.length) {
                    $overlay.addClass('is-active').attr('aria-hidden', 'false');
                }
            });
        }

        var ensureProcessOverlay = function() {
            var $overlay = $('#ffasseoautoai-process-overlay');
            if ($overlay.length) {
                return $overlay;
            }

            $overlay = $('<div id="ffasseoautoai-process-overlay" class="ffasseoautoai-scan-overlay" aria-hidden="true">' +
                '<div class="ffasseoautoai-scan-spinner">' +
                '<span class="ffasseoautoai-spinner"></span>' +
                '<div>Processing...</div>' +
                '</div>' +
                '</div>');
            $('body').append($overlay);
            return $overlay;
        };

        $('.ffasseoautoai-wrap').on('submit', 'form', function(e) {
            if ($(this).is('#ffasseoautoai-scan-form')) {
                return;
            }

            var $overlay = ensureProcessOverlay();
            var timer = setTimeout(function() {
                $overlay.addClass('is-active').attr('aria-hidden', 'false');
            }, 2000);

            $(this).data('ffasseoautoai-spinner-timer', timer);
        });

        $('.ffasseoautoai-wrap').on('click', 'button, input[type="submit"]', function() {
            var $overlay = ensureProcessOverlay();
            $overlay.addClass('is-active').attr('aria-hidden', 'false');
            setTimeout(function() {
                $overlay.removeClass('is-active').attr('aria-hidden', 'true');
            }, 1500);
        });

        var ajaxTimer = null;
        $(document).ajaxStart(function() {
            var $overlay = ensureProcessOverlay();
            ajaxTimer = setTimeout(function() {
                $overlay.addClass('is-active').attr('aria-hidden', 'false');
            }, 2000);
        }).ajaxStop(function() {
            if (ajaxTimer) {
                clearTimeout(ajaxTimer);
                ajaxTimer = null;
            }
            $('#ffasseoautoai-process-overlay').removeClass('is-active').attr('aria-hidden', 'true');
        });

        // Dashboard charts
        if (typeof FFASSEOAUTOAI_REPORT !== 'undefined' && FFASSEOAUTOAI_REPORT.summary) {
            var s = FFASSEOAUTOAI_REPORT.summary;
            if (typeof Chart !== 'undefined') {
                function createGauge(id, label, value, color) {
                    var canvas = document.getElementById(id);
                    if (!canvas) return;

                    new Chart(canvas, {
                        type: 'doughnut',
                        data: {
                            labels: [label, 'Remaining'],
                            datasets: [{
                                data: [value || 0, 100 - (value || 0)],
                                backgroundColor: [color, '#e5e5e5']
                            }]
                        },
                        options: {
                            responsive: true,
                            cutout: '70%',
                            plugins: {
                                legend: {
                                    display: false
                                },
                                tooltip: {
                                    enabled: false
                                }
                            }
                        }
                    });
                }

                createGauge('ffasseoautoai-seo-chart', 'SEO', s.seo_score, '#3498db');
                createGauge('ffasseoautoai-accessibility-chart', 'Accessibility', s.accessibility_score, '#9b59b6');
                createGauge('ffasseoautoai-performance-chart', 'Performance', s.performance_score, '#27ae60');
                createGauge('ffasseoautoai-bestpractices-chart', 'Best Practices', s.best_practices_score, '#e67e22');
            }
        }

        // AI Helper provider, model, endpoint, and language controls.
        var aiProviderDataNode = document.getElementById('ffasseoautoai-ai-provider-data');
        if (aiProviderDataNode) {
            var aiData = {};
            try {
                aiData = JSON.parse(aiProviderDataNode.getAttribute('data-config') || '{}');
            } catch (error) {
                aiData = {};
            }

            var providers = aiData.providers || {};
            var savedModels = aiData.models || {};
            var savedEndpoints = aiData.endpoints || {};
            var configuredKeys = aiData.configuredKeys || {};
            var $tier = $('#ffasseoautoai-ai-tier');
            var $provider = $('#ffasseoautoai-ai-provider');
            var $model = $('#ffasseoautoai-ai-model');
            var $settingsForm = $('#ffasseoautoai-ai-settings-form');
            var $testForm = $('#ffasseoautoai-ai-test-form');

            function providerSupportsTier(definition, tier) {
                return definition && Array.isArray(definition.tiers) && definition.tiers.indexOf(tier) !== -1;
            }

            function refreshProviders(keepCurrent) {
                var tier = $tier.val();
                var current = keepCurrent ? $provider.val() : '';
                $provider.empty();
                $.each(providers, function(id, definition) {
                    if (providerSupportsTier(definition, tier)) {
                        $('<option>').val(id).text(definition.label || id).appendTo($provider);
                    }
                });
                if (current && $provider.find('option[value="' + current + '"]').length) {
                    $provider.val(current);
                }
                refreshProviderFields(true);
            }

            function refreshProviderFields(keepCurrent) {
                var id = $provider.val();
                var tier = $tier.val();
                var definition = providers[id] || {};
                var options = (definition.models && definition.models[tier]) || [];
                var current = keepCurrent ? (savedModels[id] || '') : '';
                var isListed = current && options.indexOf(current) !== -1;
                $model.empty();
                $.each(options, function(index, model) {
                    $('<option>').val(model).text(model === '__custom__' ? 'Custom model…' : model).appendTo($model);
                });
                if (current && isListed) {
                    $model.val(current);
                } else if (current && options.indexOf('__custom__') !== -1) {
                    $model.val('__custom__');
                    $('#ffasseoautoai-ai-custom-model').val(current);
                }

                var endpoint = savedEndpoints[id] || definition.endpoint || '';
                $('#ffasseoautoai-ai-endpoint').val(endpoint);
                $('#ffasseoautoai-ai-endpoint-row').toggle(Boolean(definition.endpoint_editable));
                $('#ffasseoautoai-ai-api-key-row').toggle(Boolean(definition.api_key_required) || id === 'custom_openai');
                $('#ffasseoautoai-ai-api-key').val('').attr('placeholder', configuredKeys[id] ? 'Key configured - leave blank to keep it' : 'Enter provider API key');
                refreshCustomModel();
            }

            function refreshCustomModel() {
                $('#ffasseoautoai-ai-custom-model-row').toggle($model.val() === '__custom__');
            }

            $tier.on('change', function() { refreshProviders(false); });
            $provider.on('change', function() { refreshProviderFields(true); });
            $model.on('change', refreshCustomModel);
            $('#ffasseoautoai-ai-language').on('change', function() {
                $('#ffasseoautoai-ai-custom-language-row').toggle($(this).val() === '__custom__');
            });

            // The connection test uses the fields currently displayed in the
            // settings form, not a previously saved provider configuration.
            $testForm.on('submit', function() {
                $testForm.find('.ffasseoautoai-ai-test-field').remove();
                $settingsForm.find(':input').each(function() {
                    var $field = $(this);
                    var fieldName = $field.attr('name') || '';
                    if (fieldName.indexOf('ffasseoautoai_ai_helper_settings[') !== 0 || $field.is(':disabled') || (($field.is(':checkbox') || $field.is(':radio')) && !$field.is(':checked'))) {
                        return;
                    }
                    $('<input>', {
                        type: 'hidden',
                        name: fieldName,
                        value: $field.val(),
                        'class': 'ffasseoautoai-ai-test-field'
                    }).appendTo($testForm);
                });
            });
        }

    });
})(jQuery);
