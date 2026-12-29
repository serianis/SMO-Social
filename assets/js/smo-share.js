/* global wp, smoShare */
(() => {
    const h = wp.element.createElement;
    const Panel = wp.editor.PluginDocumentSettingPanel || wp.editPost.PluginDocumentSettingPanel;
    function SharePanel() {
        const raw = wp.data.useSelect(select => select('core/editor').getEditedPostAttribute('meta')?._smo_share, []);
        const { editPost } = wp.data.useDispatch('core/editor');
        const data = JSON.parse(raw || '{"platforms":[]}');
        const set = (key, value) => editPost({meta: {_smo_share: JSON.stringify({...data, [key]: value})}});
        return h(Panel, {name: 'smo-share', title: smoShare.title},
            !smoShare.platforms.length && h('p', {}, smoShare.empty),
            ...smoShare.platforms.map(slug => h(wp.components.CheckboxControl, {
                key: slug, label: slug, checked: data.platforms.includes(slug),
                onChange: checked => set('platforms', checked ? [...data.platforms, slug] : data.platforms.filter(p => p !== slug))
            })),
            ...Object.entries(smoShare.labels).map(([key, label]) => h(wp.components.TextControl, {
                key, label, type: key === 'when' ? 'datetime-local' : 'text',
                value: data[key] || '', onChange: value => set(key, value)
            }))
        );
    }
    wp.plugins.registerPlugin('smo-share', {render: SharePanel});
})();
