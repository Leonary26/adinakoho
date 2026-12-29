export function coverPicker(existingUrl = '') {
    return {
        existingUrl,
        previewUrl: '',
        filename: '',
        error: '',
        get imageUrl() { return this.previewUrl || this.existingUrl; },
        get imageName() { return this.filename || (this.existingUrl ? 'Image actuellement enregistrée' : 'Aucune image sélectionnée'); },
        resetSelection() {
            if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
            this.previewUrl = '';
            this.filename = '';
        },
        choose(file) {
            this.error = '';
            if (!file) return;
            const allowed = ['image/jpeg', 'image/png', 'image/webp'];
            if (!allowed.includes(file.type) || ! /\.(jpe?g|png|webp)$/i.test(file.name)) {
                this.error = 'Choisissez un fichier JPG, JPEG, PNG ou WEBP.';
                this.resetSelection();
                this.$refs.input.value = '';
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                this.error = 'L’image doit faire 5 Mo maximum.';
                this.resetSelection();
                this.$refs.input.value = '';
                return;
            }
            this.resetSelection();
            this.previewUrl = URL.createObjectURL(file);
            this.filename = file.name;
        },
        dropped(event) {
            const file = event.dataTransfer?.files?.[0];
            if (!file) return;
            const transfer = new DataTransfer();
            transfer.items.add(file);
            this.$refs.input.files = transfer.files;
            this.choose(file);
        },
        clear() {
            this.$refs.input.value = '';
            this.resetSelection();
            this.error = '';
        },
        destroy() { this.resetSelection(); },
    };
}
