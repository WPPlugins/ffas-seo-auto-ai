(function(wp){
    if (!wp || !wp.plugins || !wp.editPost || !wp.data || !wp.components || !wp.element) {
        return;
    }

    if (typeof FFASSEOAUTOAI_PAGE_META === 'undefined' || !FFASSEOAUTOAI_PAGE_META.enabled) {
        return;
    }

    var registerPlugin = wp.plugins.registerPlugin;
    var PluginDocumentSettingPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) || wp.editPost.PluginDocumentSettingPanel;
    var TextareaControl = wp.components.TextareaControl;
    var TextControl = wp.components.TextControl;
    var SelectControl = wp.components.SelectControl;
    var Button = wp.components.Button;
    var Notice = wp.components.Notice;
    var useSelect = wp.data.useSelect;
    var useDispatch = wp.data.useDispatch;
    var useState = wp.element.useState;
    var el = wp.element.createElement;

    var MetaPanel = function() {
        var editorState = useSelect(function(select){
            var editor = select('core/editor');
            return {
                meta: editor.getEditedPostAttribute('meta') || {},
                title: editor.getEditedPostAttribute('title') || '',
                content: editor.getEditedPostAttribute('content') || '',
                excerpt: editor.getEditedPostAttribute('excerpt') || ''
            };
        });
        var editPost = useDispatch('core/editor').editPost;
        var generatingState = useState(false);
        var keywordGeneratingState = useState(false);
        var noticeState = useState(null);
        var isGenerating = generatingState[0];
        var setIsGenerating = generatingState[1];
        var isGeneratingKeywords = keywordGeneratingState[0];
        var setIsGeneratingKeywords = keywordGeneratingState[1];
        var notice = noticeState[0];
        var setNotice = noticeState[1];
        var meta = editorState.meta;

        var description = meta['_ffasseoautoai_meta_description'] || '';
        var keywords = meta['_ffasseoautoai_meta_keywords'] || '';
        var robotsIndex = meta['_ffasseoautoai_robots_index'] || '';
        var robotsFollow = meta['_ffasseoautoai_robots_follow'] || '';
        var isLite = !!FFASSEOAUTOAI_PAGE_META.lite;

        var generateDescription = function() {
            if (isGenerating || !FFASSEOAUTOAI_PAGE_META.post_id) {
                return;
            }

            setIsGenerating(true);
            setNotice(null);

            var body = new window.FormData();
            body.append('action', 'ffasseoautoai_ai_helper_editor_generate');
            body.append('nonce', FFASSEOAUTOAI_PAGE_META.nonce);
            body.append('post_id', String(FFASSEOAUTOAI_PAGE_META.post_id));
            body.append('title', editorState.title);
            body.append('content', editorState.content);
            body.append('excerpt', editorState.excerpt);

            window.fetch(FFASSEOAUTOAI_PAGE_META.ajax_url, {
                method: 'POST',
                credentials: 'same-origin',
                body: body
            }).then(function(response) {
                return response.json();
            }).then(function(response) {
                if (!response || !response.success || !response.data || !response.data.suggested_value) {
                    var message = response && response.data && response.data.message ? response.data.message : FFASSEOAUTOAI_PAGE_META.strings.error;
                    throw new Error(message);
                }

                editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_meta_description: response.data.suggested_value }) });
                setNotice({ status: 'success', message: FFASSEOAUTOAI_PAGE_META.strings.generated });
            }).catch(function(error) {
                setNotice({ status: 'error', message: error && error.message ? error.message : FFASSEOAUTOAI_PAGE_META.strings.error });
            }).then(function() {
                setIsGenerating(false);
            });
        };

        var generateKeywords = function() {
            if (isGeneratingKeywords || !FFASSEOAUTOAI_PAGE_META.post_id) {
                return;
            }

            setIsGeneratingKeywords(true);
            setNotice(null);

            var body = new window.FormData();
            body.append('action', 'ffasseoautoai_ai_helper_editor_generate');
            body.append('nonce', FFASSEOAUTOAI_PAGE_META.nonce);
            body.append('task', 'keywords');
            body.append('post_id', String(FFASSEOAUTOAI_PAGE_META.post_id));
            body.append('title', editorState.title);
            body.append('content', editorState.content);
            body.append('excerpt', editorState.excerpt);

            window.fetch(FFASSEOAUTOAI_PAGE_META.ajax_url, {
                method: 'POST',
                credentials: 'same-origin',
                body: body
            }).then(function(response) {
                return response.json();
            }).then(function(response) {
                if (!response || !response.success || !response.data || !response.data.suggested_value) {
                    var message = response && response.data && response.data.message ? response.data.message : FFASSEOAUTOAI_PAGE_META.strings.error;
                    throw new Error(message);
                }

                editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_meta_keywords: response.data.suggested_value }) });
                setNotice({ status: 'success', message: FFASSEOAUTOAI_PAGE_META.strings.keywords_generated });
            }).catch(function(error) {
                setNotice({ status: 'error', message: error && error.message ? error.message : FFASSEOAUTOAI_PAGE_META.strings.error });
            }).then(function() {
                setIsGeneratingKeywords(false);
            });
        };

        var children = [
            el(TextareaControl, {
                label: 'Meta description',
                help: 'Overrides the global meta description for this page.',
                value: description,
                onChange: function(value){
                    editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_meta_description: value }) });
                }
            })
        ];

        children.push(
            el('div', { className: 'ffasseoautoai-editor-ai-actions' },
                el('p', {}, FFASSEOAUTOAI_PAGE_META.strings.disclosure),
                el(Button, {
                    isSecondary: true,
                    isBusy: isGenerating,
                    disabled: isGenerating || !FFASSEOAUTOAI_PAGE_META.post_id,
                    onClick: generateDescription
                }, isGenerating ? FFASSEOAUTOAI_PAGE_META.strings.generating : FFASSEOAUTOAI_PAGE_META.strings.generate),
                el('a', {
                    href: FFASSEOAUTOAI_PAGE_META.ai_url,
                    target: '_blank',
                    rel: 'noopener noreferrer',
                    style: { marginLeft: '10px' }
                }, FFASSEOAUTOAI_PAGE_META.strings.settings_label)
            )
        );

        if (!FFASSEOAUTOAI_PAGE_META.post_id) {
            children.push(el('p', { className: 'components-base-control__help' }, FFASSEOAUTOAI_PAGE_META.strings.save_first));
        }

        if (notice) {
            children.push(el(Notice, {
                status: notice.status,
                isDismissible: true,
                onRemove: function(){ setNotice(null); }
            }, notice.message));
        }

        if (!isLite) {
            children.push(
                el(TextControl, {
                    label: 'Meta keywords',
                    help: FFASSEOAUTOAI_PAGE_META.strings.keywords_help,
                    value: keywords,
                    onChange: function(value){
                        editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_meta_keywords: value }) });
                    }
                }),
                el('div', { className: 'ffasseoautoai-editor-ai-actions', style: { marginBottom: '16px' } },
                    el(Button, {
                        isSecondary: true,
                        isBusy: isGeneratingKeywords,
                        disabled: isGeneratingKeywords || !FFASSEOAUTOAI_PAGE_META.post_id,
                        onClick: generateKeywords
                    }, isGeneratingKeywords ? FFASSEOAUTOAI_PAGE_META.strings.generating : FFASSEOAUTOAI_PAGE_META.strings.generate_keywords)
                ),
                el(SelectControl, {
                    label: 'Indexing',
                    help: 'Control whether this page should be indexed by search engines.',
                    value: robotsIndex,
                    options: [
                        { label: 'Default (index)', value: '' },
                        { label: 'Index', value: 'index' },
                        { label: 'Noindex', value: 'noindex' }
                    ],
                    onChange: function(value){
                        editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_robots_index: value }) });
                    }
                }),
                el(SelectControl, {
                    label: 'Link following',
                    help: 'Control whether search engines should follow links on this page.',
                    value: robotsFollow,
                    options: [
                        { label: 'Default (follow)', value: '' },
                        { label: 'Follow', value: 'follow' },
                        { label: 'Nofollow', value: 'nofollow' }
                    ],
                    onChange: function(value){
                        editPost({ meta: Object.assign({}, meta, { _ffasseoautoai_robots_follow: value }) });
                    }
                })
            );
        }

        return el(
            PluginDocumentSettingPanel,
            { name: 'ffasseoautoai-meta-panel', title: 'FFAS SEO Auto AI', className: 'ffasseoautoai-meta-panel' },
            children
        );
    };

    registerPlugin('ffasseoautoai-meta-panel', { render: MetaPanel });
})(window.wp);

