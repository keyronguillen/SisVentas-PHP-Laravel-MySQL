// Lado mayor de las fotos, igual que en app/Support/Photo.php.
const PHOTO_SIDE = 600;

// Reducir la foto aquí evita el límite de subida de PHP y respeta la orientación del móvil.
async function shrink(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, PHOTO_SIDE / Math.max(bitmap.width, bitmap.height));
    const canvas = document.createElement('canvas');
    canvas.width = Math.max(1, Math.round(bitmap.width * scale));
    canvas.height = Math.max(1, Math.round(bitmap.height * scale));
    const context = canvas.getContext('2d');
    context.imageSmoothingQuality = 'high';
    context.drawImage(bitmap, 0, 0, canvas.width, canvas.height);
    bitmap.close();

    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/webp', 0.92));

    // Los navegadores que no crean WebP devuelven PNG.
    return new File([blob], `foto.${blob.type.split('/')[1]}`, { type: blob.type });
}

document.addEventListener('alpine:init', () => {
    // Formulario de Livewire con las propiedades photo, currentPhoto y removePhoto.
    window.Alpine.data('photoForm', () => ({
        busy: false,
        error: '',
        preview: '',

        get url() {
            if (this.$wire.photo) return this.preview;

            return this.$wire.removePhoto ? '' : this.$wire.currentPhoto;
        },

        async choose(event) {
            const [file] = event.target.files;
            event.target.value = '';
            if (!file) return;

            this.busy = true;
            this.error = '';

            try {
                const photo = await shrink(file).catch(() => {
                    throw new Error('No se puede abrir esa imagen. Usa una JPG, PNG o WebP.');
                });
                await new Promise((resolve, reject) => {
                    this.$wire.upload('photo', photo, resolve, () => reject(new Error('No se pudo subir la foto. Inténtalo de nuevo.')));
                });
                URL.revokeObjectURL(this.preview);
                this.preview = URL.createObjectURL(photo);
            } catch (error) {
                this.error = error.message;
            } finally {
                this.busy = false;
            }
        },

        remove() {
            this.error = '';
            this.$wire.photo = null;
            this.$wire.removePhoto = true;
        },
    }));
});
