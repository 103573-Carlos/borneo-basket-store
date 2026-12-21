'use strict';

for (const form of document.querySelectorAll('form[data-confirm]')) {
  form.addEventListener('submit', (event) => {
    if (!window.confirm(form.dataset.confirm)) {
      event.preventDefault();
    }
  });
}

for (const imageInput of document.querySelectorAll('[data-product-image]')) {
  imageInput.addEventListener('change', () => {
    const file = imageInput.files[0];
    const extensions = /\.(jpe?g|png|webp)$/i;

    if (file && file.size > 2 * 1024 * 1024) {
      imageInput.setCustomValidity('Choose an image up to 2 MB.');
    } else if (file && !extensions.test(file.name)) {
      imageInput.setCustomValidity('Choose a JPG, PNG or WebP image.');
    } else {
      imageInput.setCustomValidity('');
    }
    imageInput.reportValidity();
  });
}
