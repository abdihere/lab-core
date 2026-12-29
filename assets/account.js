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

    // Photo cropping: the canvas is both the preview and the picture that gets uploaded
    let crop = null; // the loaded image, its zoom, and the center of the visible part in image pixels
    const pointers = new Map();
    function drawCrop() {
        const { img, canvas } = crop;
        const width = Math.min(img.naturalWidth, img.naturalHeight * 4 / 5) / crop.zoom;
        const height = width * 5 / 4;
        crop.x = Math.min(Math.max(crop.x, width / 2), img.naturalWidth - width / 2);
        crop.y = Math.min(Math.max(crop.y, height / 2), img.naturalHeight - height / 2);
        crop.width = width;
        canvas.width = Math.max(1, Math.round(Math.min(960, width)));
        canvas.height = Math.max(1, Math.round(canvas.width * 5 / 4));
        const context = canvas.getContext('2d');
        context.fillStyle = '#fff'; // transparent PNGs would turn black as JPEG
        context.fillRect(0, 0, canvas.width, canvas.height);
        context.drawImage(img, crop.x - width / 2, crop.y - height / 2, width, height, 0, 0, canvas.width, canvas.height);
    }
    function openCrop(src) {
        const box = fields.querySelector('.lab-crop');
        const input = form.elements.photo;
        const img = new Image();
        crop = null;
        pointers.clear();
        box.hidden = true;
        input.setCustomValidity('');
        openCrop.latest = img;
        img.onload = () => {
            if (openCrop.latest !== img || !box.isConnected) return;
            crop = { img, canvas: box.querySelector('canvas'), zoom: 1, x: img.naturalWidth / 2, y: 0 };
            box.querySelector('[type=range]').value = 1;
            box.hidden = false;
            drawCrop();
        };
        img.onerror = () => {
            if (openCrop.latest === img) input.setCustomValidity('This photo cannot be opened. Choose a JPG, PNG or WebP file.');
        };
        img.src = src;
    }
    function moveCrop(dx, dy) { // in screen pixels
        const scale = crop.width / crop.canvas.clientWidth;
        crop.x -= dx * scale;
        crop.y -= dy * scale;
        dirty = true;
        drawCrop();
    }
    fields.addEventListener('change', event => {
        if (event.target.name !== 'photo') return;
        const file = event.target.files[0];
        if (file) return openCrop(URL.createObjectURL(file));
        openCrop.latest = crop = null;
        event.target.setCustomValidity('');
        fields.querySelector('.lab-crop').hidden = true;
    });
    fields.addEventListener('input', event => {
        if (!crop || event.target.type !== 'range') return;
        crop.zoom = Number(event.target.value);
        drawCrop();
    });
    fields.addEventListener('pointerdown', event => {
        if (!crop || event.target !== crop.canvas) return;
        crop.canvas.setPointerCapture(event.pointerId);
        pointers.set(event.pointerId, [event.clientX, event.clientY]);
    });
    fields.addEventListener('pointermove', event => {
        const from = pointers.get(event.pointerId);
        if (!crop || !from) return;
        const to = [event.clientX, event.clientY];
        const other = [...pointers].find(([id]) => id !== event.pointerId)?.[1];
        pointers.set(event.pointerId, to);
        if (other) { // two fingers: pinch to zoom
            const distance = point => Math.hypot(point[0] - other[0], point[1] - other[1]) || 1;
            crop.zoom = Math.min(4, Math.max(1, crop.zoom * distance(to) / distance(from)));
            fields.querySelector('.lab-crop [type=range]').value = crop.zoom;
        }
        const share = other ? 2 : 1;
        moveCrop((to[0] - from[0]) / share, (to[1] - from[1]) / share);
    });
    ['pointerup', 'pointercancel'].forEach(type => fields.addEventListener(type, event => pointers.delete(event.pointerId)));
    fields.addEventListener('keydown', event => {
        const step = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[event.key];
        if (!crop || !step || event.target !== crop.canvas) return;
        event.preventDefault();
        moveCrop(...step);
    });
    form.addEventListener('submit', event => {
        const input = form.elements.photo;
        // Ticking Remove wins over adjusting the current photo
        if (!crop || crop.done || (!input.files.length && form.elements.remove_photo?.checked)) return;
        event.preventDefault();
        if (crop.saving) return; // a second tap while the picture is prepared
        crop.saving = true;
        crop.canvas.toBlob(blob => {
            const files = new DataTransfer();
            files.items.add(new File([blob], 'photo.jpg', { type: 'image/jpeg' }));
            input.files = files.files;
            crop.done = true;
            form.requestSubmit();
        }, 'image/jpeg', .92);
    });

    document.querySelectorAll('[data-edit]').forEach(button => {
        button.addEventListener('click', () => {
            const section = button.dataset.edit;
            const template = document.getElementById('lab-' + section);
            form.elements.section.value = section;
            form.querySelector('h2').textContent = template.dataset.title;
            form.querySelector('[type=submit]').textContent = template.dataset.submit || 'Save changes';
            crop = null;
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
        if (event.target.matches('.lab-adjust')) {
            form.elements.photo.value = '';
            openCrop(event.target.dataset.src);
        }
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
