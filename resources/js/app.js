import { productImageEditor } from './image-editor';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('productImageEditor', productImageEditor);
});
