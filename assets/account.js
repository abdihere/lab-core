(() => {
    const dialog = document.querySelector('#lab-editor');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const fields = form.querySelector('.lab-fields');
    let dirty = false;

    let nextRow = Date.now();
    function addRow() {
        const row = fields.querySelector('template').content.firstElementChild.cloneNode(true);
        const index = nextRow++;
        row.querySelectorAll('[name]').forEach(input => {
            input.name = input.name.replace('__i__', index);
        });
        fields.querySelector('.lab-rows').append(row);
        row.querySelector('input').required = true;
        row.querySelector('input').focus();
    }

    document.querySelectorAll('[data-edit]').forEach(button => {
        button.addEventListener('click', () => {
            const section = button.dataset.edit;
            const template = document.getElementById('lab-' + section);
            form.elements.section.value = section;
            form.querySelector('h2').textContent = template.dataset.title;
            form.querySelector('[type=submit]').textContent = template.dataset.submit || 'Save changes';
            fields.replaceChildren(template.content.cloneNode(true));
            fields.querySelectorAll('.lab-title input').forEach(input => { input.required = true; });
            if (fields.querySelector('.lab-rows:empty') && !fields.querySelector('.lab-f')) addRow();
            dirty = false;
            dialog.showModal();
            dialog.scrollTop = 0;
        });
    });

    fields.addEventListener('click', event => {
        if (event.target.matches('.lab-add')) addRow();
        if (event.target.matches('.lab-remove')) {
            event.target.closest('.lab-entry').remove();
            dirty = true;
            fields.querySelector('.lab-add').focus();
        }
    });
    fields.addEventListener('input', () => { dirty = true; });
    form.addEventListener('submit', () => { dirty = false; });
    function discard() {
        return !dirty || window.confirm('Discard your changes?');
    }
    form.querySelector('.lab-cancel').addEventListener('click', () => {
        if (discard()) dialog.close();
    });
    dialog.addEventListener('cancel', event => {
        if (!discard()) event.preventDefault();
    });
    dialog.addEventListener('close', () => {
        if (dialog.open) return;
        dirty = false;
        fields.replaceChildren();
    });
    window.addEventListener('beforeunload', event => {
        if (dirty) event.preventDefault();
    });
})();
