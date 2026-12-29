(() => {
    const dialog = document.querySelector('#lab-editor');
    if (!dialog) return;
    const form = dialog.querySelector('form');
    const fields = form.querySelector('.lab-fields');
    let dirty = false;

    function addRow() {
        const row = fields.querySelector('template').content.firstElementChild.cloneNode(true);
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
    function showCrop(show, error = '') {
        fields.querySelector('.lab-crop').hidden = !show;
        fields.querySelector('.lab-photo').classList.toggle('is-cropping', show);
        fields.querySelector('.lab-photo-error').textContent = error;
    }
    function closeCrop(error) {
        openCrop.latest = crop = null;
        form.elements.photo.value = '';
        showCrop(false, error);
    }
    function openCrop(src) {
        const box = fields.querySelector('.lab-crop');
        const img = new Image();
        crop = null;
        pointers.clear();
        openCrop.latest = img;
        img.onload = () => {
            if (openCrop.latest !== img || !box.isConnected) return;
            crop = { img, canvas: box.querySelector('canvas'), zoom: 1, x: img.naturalWidth / 2, y: 0 };
            if (form.elements.remove_photo) form.elements.remove_photo.checked = false;
            showCrop(true);
            zoomCrop(1);
            box.scrollIntoView({ block: 'nearest' });
        };
        img.onerror = () => {
            if (openCrop.latest === img) closeCrop('This photo cannot be opened. Choose a JPG, PNG or WebP file.');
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
    // The point at (fx, fy), as parts of the frame, stays where it is
    function zoomCrop(zoom, fx = .5, fy = .5) {
        const before = crop.width || 0;
        crop.zoom = Math.min(4, Math.max(1, zoom));
        const width = Math.min(crop.img.naturalWidth, crop.img.naturalHeight * 4 / 5) / crop.zoom;
        if (before) {
            crop.x += (fx - .5) * (before - width);
            crop.y += (fy - .5) * (before - width) * 5 / 4;
        }
        drawCrop();
        const box = fields.querySelector('.lab-crop');
        box.querySelector('[type=range]').value = crop.zoom;
        box.querySelector('[data-zoom="0.8"]').disabled = crop.zoom === 1;
        box.querySelector('[data-zoom="1.25"]').disabled = crop.zoom === 4;
        // A photo that already has the frame's shape has nowhere to go until it is zoomed
        const fixed = crop.zoom === 1 && Math.abs(crop.img.naturalWidth * 5 / 4 - crop.img.naturalHeight) < crop.img.naturalHeight / 50;
        const hint = fixed ? 'Zoom in, then drag the photo to move it.' : 'Drag the photo to move it.';
        const text = box.querySelector('p');
        if (text.textContent !== hint) text.textContent = hint;
    }
    fields.addEventListener('change', event => {
        if (event.target.name !== 'photo') return;
        const file = event.target.files[0];
        if (file) openCrop(URL.createObjectURL(file));
        else closeCrop();
    });
    fields.addEventListener('input', event => {
        if (crop && event.target.type === 'range') zoomCrop(Number(event.target.value));
    });
    fields.addEventListener('wheel', event => {
        if (!crop || event.target !== crop.canvas) return;
        event.preventDefault();
        dirty = true;
        const frame = crop.canvas.getBoundingClientRect();
        const lines = event.deltaMode ? 30 : 1; // Firefox counts lines, not pixels
        zoomCrop(crop.zoom * Math.exp(-event.deltaY * lines * .002),
            (event.clientX - frame.left) / frame.width, (event.clientY - frame.top) / frame.height);
    }, { passive: false });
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
            const frame = crop.canvas.getBoundingClientRect();
            zoomCrop(crop.zoom * distance(to) / distance(from),
                ((to[0] + other[0]) / 2 - frame.left) / frame.width, ((to[1] + other[1]) / 2 - frame.top) / frame.height);
        }
        const share = other ? 2 : 1;
        moveCrop((to[0] - from[0]) / share, (to[1] - from[1]) / share);
    });
    ['pointerup', 'pointercancel'].forEach(type => fields.addEventListener(type, event => pointers.delete(event.pointerId)));
    fields.addEventListener('keydown', event => {
        const step = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[event.key];
        const zoom = { '+': 1.25, '=': 1.25, '-': .8 }[event.key];
        if (!crop || !(step || zoom) || event.target !== crop.canvas || event.ctrlKey || event.metaKey) return;
        event.preventDefault();
        dirty = true;
        if (step) moveCrop(...step);
        else zoomCrop(crop.zoom * zoom);
    });
    form.addEventListener('submit', event => {
        const input = form.elements.photo;
        if (!crop || crop.done) return;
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
        if (event.target.matches('.lab-adjust')) openCrop(event.target.dataset.src);
        if (event.target.matches('[data-zoom]')) {
            dirty = true;
            zoomCrop(crop.zoom * Number(event.target.dataset.zoom));
        }
        if (event.target.matches('.lab-undo')) {
            closeCrop();
            form.elements.photo.focus();
        }
        if (event.target.matches('.lab-remove')) {
            event.target.closest('.lab-entry').remove();
            dirty = true;
            fields.querySelector('.lab-add').focus();
        }
    });
    fields.addEventListener('input', () => { dirty = true; });
    form.addEventListener('submit', () => {
        dirty = false;
        if (!form.elements.lab_entries) return;
        const rows = [...fields.querySelectorAll('.lab-rows .lab-entry')].map(row =>
            Object.fromEntries([...row.querySelectorAll('[data-k]')].map(input => [input.dataset.k, input.value])));
        form.elements.lab_entries.value = JSON.stringify({ [form.elements.section.value]: rows });
    });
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
