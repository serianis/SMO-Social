document.querySelectorAll('.smo-utm').forEach(builder => {
    const input = builder.querySelector('input[type=url]');
    builder.querySelector('button').addEventListener('click', () => {
        input.setCustomValidity('');
        let url;
        try {
            url = new URL(input.value);
            if (!['http:', 'https:'].includes(url.protocol)) throw new Error();
        } catch {
            input.setCustomValidity(input.placeholder);
            input.reportValidity();
            return;
        }
        builder.querySelectorAll('[data-param]').forEach(field => {
            if (field.value.trim()) url.searchParams.set(field.dataset.param, field.value.trim());
        });
        const content = document.getElementById('post_content');
        content.value = (content.value.trimEnd() + '\n' + url.href).trimStart();
        content.dispatchEvent(new Event('input', { bubbles: true }));
        builder.querySelector('output').textContent = url.href;
        input.value = '';
    });
});
