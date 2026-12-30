document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-campus-cover-image]').forEach((image) => {
        const fallback = () => {
            const source = image.dataset.fallbackSrc;
            if (source && image.getAttribute('src') !== source) {
                image.src = source;
                return;
            }
            image.hidden = true;
            if (image.parentElement.classList.contains('campus-aula-card__cover')) {
                image.parentElement.classList.add('campus-aula-card__cover--fallback');
                image.parentElement.querySelector('[data-campus-cover-fallback]').hidden = false;
            } else {
                image.parentElement.classList.remove('campus-classroom-header--personalizado');
            }
        };
        image.addEventListener('error', fallback);
        if (image.complete && image.naturalWidth === 0) fallback();
    });

    document.querySelectorAll('[data-campus-cover-modal]').forEach((modal) => {
        const choices = [...modal.querySelectorAll('[data-cover-choice]')];
        const preview = modal.querySelector('[data-cover-preview]');
        const picture = modal.querySelector('[data-cover-preview-image]');
        const mobile = modal.querySelector('[data-cover-mobile]');
        const thumbnail = mobile.querySelector('img');
        const icon = modal.querySelector('[data-cover-preview-icon]');
        const label = modal.querySelector('[data-cover-preview-label]');
        const upload = modal.querySelector('[data-cover-upload]');
        const error = modal.querySelector('[data-cover-upload-error]');
        let objectUrl = null;

        function releasePreview() {
            if (objectUrl) URL.revokeObjectURL(objectUrl);
            objectUrl = null;
        }

        function render() {
            const choice = choices.find((option) => option.checked);
            if (!choice) return;
            releasePreview();
            let src = choice.dataset.image || '';
            if (choice.value === 'personalizada' && upload.files[0] && !upload.validationMessage) {
                objectUrl = URL.createObjectURL(upload.files[0]);
                src = objectUrl;
            }
            preview.style.backgroundColor = choice.dataset.color || '';
            preview.style.backgroundImage = choice.dataset.color ? 'none' : '';
            mobile.hidden = choice.value !== 'personalizada' || !src;
            if (mobile.hidden) thumbnail.removeAttribute('src');
            else thumbnail.src = src;
            picture.hidden = !src;
            if (src) picture.src = src;
            else picture.removeAttribute('src');
            icon.hidden = Boolean(src || choice.dataset.color);
            label.textContent = choice.dataset.label;
        }

        thumbnail.addEventListener('error', () => { mobile.hidden = true; });
        picture.addEventListener('error', () => {
            picture.hidden = true;
            icon.hidden = false;
        });

        choices.forEach((choice) => choice.addEventListener('change', () => {
            if (choice.value !== 'personalizada') {
                upload.value = '';
                upload.setCustomValidity('');
                error.textContent = '';
            }
            render();
        }));
        upload.addEventListener('change', () => {
            const file = upload.files[0];
            const message = file && (!/\.(jpe?g|png|webp)$/i.test(file.name) || file.size > 3 * 1024 * 1024)
                ? 'Selecciona una imagen JPEG, PNG o WebP de hasta 3 MB.' : '';
            upload.setCustomValidity(message);
            error.textContent = message;
            if (file) choices.find((choice) => choice.value === 'personalizada').checked = true;
            render();
        });
        modal.addEventListener('hidden.bs.modal', () => {
            upload.value = '';
            upload.setCustomValidity('');
            error.textContent = '';
            choices.find((choice) => choice.value === modal.dataset.currentSelection).checked = true;
            render();
        });

        render();
        if (modal.hasAttribute('data-open-on-error')) window.bootstrap.Modal.getOrCreateInstance(modal).show();
    });
});
