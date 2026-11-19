/**
 * Editor de imágenes de productos (Alpine): elige una foto y abre el editor para encuadrar, rotar y
 * ajustar antes de subirla a Livewire.
 *
 * Uso: <div x-data="productImageEditor({ property: 'mainImage' })">...</div>
 * El editor se carga solo cuando se usa.
 */
import translations from './translations';

const MAX_SIDE = 1600;

/**
 * Reduce la foto antes de editarla: las fotos de celular (4000 px) hacen lento el editor y pesan de más.
 */
async function downscale(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, MAX_SIDE / Math.max(bitmap.width, bitmap.height));

    if (scale === 1 && file.type === 'image/png') {
        return file;
    }

    const canvas = new OffscreenCanvas(Math.round(bitmap.width * scale), Math.round(bitmap.height * scale));
    canvas.getContext('2d').drawImage(bitmap, 0, 0, canvas.width, canvas.height);

    return canvas.convertToBlob({ type: 'image/png' });
}

function dataUrlToFile(dataUrl, name) {
    const [header, base64] = dataUrl.split(',');
    const mime = header.match(/:(.*?);/)[1];
    const bytes = Uint8Array.from(atob(base64), (char) => char.charCodeAt(0));

    return new File([bytes], name, { type: mime });
}

export function productImageEditor({ property }) {
    return {
        busy: false,
        status: '',
        progress: null,
        editorOpen: false,
        editor: null,
        objectUrl: null,

        async pick(event) {
            const file = event.target.files?.[0];
            event.target.value = '';

            if (file) {
                await this.prepare(file);
            }
        },

        async editExisting(url) {
            const response = await fetch(url).catch(() => null);

            if (!response?.ok) {
                this.status = 'No se encontró el archivo de la imagen actual. Sube la foto de nuevo.';

                return;
            }

            await this.prepare(new File([await response.blob()], 'imagen.png', { type: 'image/png' }));
        },

        async prepare(file) {
            if (!file.type.startsWith('image/')) {
                this.status = 'El archivo no es una imagen.';

                return;
            }

            this.busy = true;
            this.progress = null;

            try {
                const blob = await downscale(file);

                this.status = '';
                await this.openEditor(blob);
            } catch (error) {
                console.error(error);
                this.status = 'No se pudo abrir la imagen. Prueba con otra foto (JPG o PNG).';
            } finally {
                this.busy = false;
                this.progress = null;
            }
        },

        async openEditor(blob) {
            const { default: FilerobotImageEditor } = await import('filerobot-image-editor');
            const { TABS, TOOLS } = FilerobotImageEditor;

            this.objectUrl = URL.createObjectURL(blob);
            this.editorOpen = true;
            await this.$nextTick();

            this.editor = new FilerobotImageEditor(this.$refs.editorContainer, {
                source: this.objectUrl,
                tabsIds: [TABS.ADJUST, TABS.FINETUNE, TABS.FILTERS, TABS.RESIZE],
                defaultTabId: TABS.ADJUST,
                defaultToolId: TOOLS.CROP,
                Crop: {
                    ratio: 1,
                    ratioTitleKey: 'square',
                    presetsItems: [
                        { titleKey: 'square', ratio: 1 },
                        { titleKey: 'portrait', ratio: 3 / 4 },
                        { titleKey: 'landscape', ratio: 4 / 3 },
                    ],
                },
                Rotate: { angle: 90, componentType: 'buttons' },
                translations,
                useBackendTranslations: false,
                defaultSavedImageName: 'producto',
                defaultSavedImageType: 'png',
                savingPixelRatio: 1,
                previewPixelRatio: window.devicePixelRatio,
                closeAfterSave: true,
                avoidChangesNotSavedAlertOnLeave: true,
                theme: { palette: { 'accent-primary': '#2e3180', 'accent-primary-active': '#282a69' } },
                onBeforeSave: () => false,
                onSave: (image) => this.upload(dataUrlToFile(image.imageBase64, `${image.name || 'producto'}.png`)),
                onClose: () => this.closeEditor(),
            });

            this.editor.render();
        },

        closeEditor() {
            this.editor?.terminate();
            this.editor = null;
            this.editorOpen = false;

            if (this.objectUrl) {
                URL.revokeObjectURL(this.objectUrl);
                this.objectUrl = null;
            }
        },

        upload(file) {
            this.busy = true;
            this.status = 'Subiendo imagen...';

            this.$wire.upload(
                property,
                file,
                () => {
                    this.busy = false;
                    this.status = '';
                },
                () => {
                    this.busy = false;
                    this.status = 'No se pudo subir la imagen. Intenta de nuevo.';
                },
                (event) => {
                    this.progress = event.detail.progress;
                },
            );

            this.closeEditor();
        },
    };
}
