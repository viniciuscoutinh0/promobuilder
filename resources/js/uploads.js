// Upload guard for project files (docs/design.md, "Arquivos do projeto"). It sits on a wrapper
// around a Livewire file field (plain input or flux:file-upload) and takes over its `change` in the
// capture phase, before Livewire's own listener:
// - a file above the limit never leaves the browser: nginx would refuse it with a bare 413;
// - each file goes up in its own request. Livewire would send the whole selection in one body,
//   and a few files within the limit would add up past what nginx accepts.
// Livewire queues the uploads and appends each one to the array property.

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

        // One request per file. The upload events Livewire would fire on the field drive the
        // progress of flux:file-upload, so they are fired here too.
        send(field, property, files) {
            const emit = (name, detail = {}) => field?.dispatchEvent(new CustomEvent(name, { bubbles: true, detail }));
            let left = files.length;

            if (left === 0) {
                return;
            }

            emit('livewire-upload-start');
            files.forEach((file, index) => {
                this.$wire.uploadMultiple(
                    property,
                    [file],
                    () => --left === 0 && emit('livewire-upload-finish'),
                    () => emit('livewire-upload-error'),
                    (event) => emit('livewire-upload-progress', {
                        progress: Math.round(((index + event.detail.progress / 100) / files.length) * 100),
                    }),
                    () => emit('livewire-upload-cancel'),
                );
            });
        },

        guard(event) {
            const field = event.target;
            const property = [...(field.attributes ?? [])].find((attribute) => attribute.name.startsWith('wire:model'))?.value;
            const files = [...(field.files ?? [])];

            if (property === undefined || files.length === 0) {
                return;
            }

            event.stopImmediatePropagation();
            typeof field.clear === 'function' ? field.clear() : (field.value = '');
            this.send(field, property, this.keep(files));
        },

        // Ctrl+V: pasted images upload to `property`; other clipboard content pastes as text.
        paste(event, property) {
            const images = [...(event.clipboardData?.files ?? [])].filter((file) => file.type.startsWith('image/'));

            if (images.length === 0) {
                return;
            }

            event.preventDefault();
            this.send(null, property, this.keep(images));
        },
    }));
});
