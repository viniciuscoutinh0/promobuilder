// Size guard for project uploads (docs/design.md, "Arquivos do projeto"). A file above the limit
// never leaves the browser: nginx would refuse it with a bare 413 before Livewire could explain.
// The guard sits on a wrapper around a Livewire file field (plain input or flux:file-upload) and
// listens to `change` in the capture phase, so it runs before Livewire's own listener.

const megabytes = (bytes) => (bytes / 1024 / 1024).toLocaleString('pt-BR', { maximumFractionDigits: 1 });

document.addEventListener('alpine:init', () => {
    window.Alpine.data('uploadGuard', (maxBytes) => ({
        // Files within the limit; a toast names each file left out.
        keep(files) {
            return [...files].filter((file) => {
                if (file.size <= maxBytes) {
                    return true;
                }

                window.Flux.toast({
                    text: `${file.name} tem ${megabytes(file.size)} MB; o limite é ${megabytes(maxBytes)} MB por arquivo.`,
                    variant: 'danger',
                });

                return false;
            });
        },

        guard(event) {
            const field = event.target;
            const property = [...(field.attributes ?? [])].find((attribute) => attribute.name.startsWith('wire:model'))?.value;
            const files = [...(field.files ?? [])];

            if (property === undefined || files.every((file) => file.size <= maxBytes)) {
                return;
            }

            // Livewire never sees this change: the files that fit go up on their own.
            event.stopImmediatePropagation();
            const kept = this.keep(files);
            typeof field.clear === 'function' ? field.clear() : (field.value = '');

            if (kept.length > 0) {
                this.$wire.uploadMultiple(property, kept);
            }
        },

        // Ctrl+V: pasted images upload to `property`; other clipboard content pastes as text.
        paste(event, property) {
            const images = [...(event.clipboardData?.files ?? [])].filter((file) => file.type.startsWith('image/'));

            if (images.length === 0) {
                return;
            }

            event.preventDefault();
            const kept = this.keep(images);

            if (kept.length > 0) {
                this.$wire.uploadMultiple(property, kept);
            }
        },
    }));
});
