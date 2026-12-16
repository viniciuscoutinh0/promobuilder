// A dataset or query card dragged onto a folder (x-admin.source-card, x-admin.folder-drop). The
// browser's own drag image is a faded, often backgroundless snapshot; this hides it and moves a copy of
// the real card under the pointer instead, lifted a little, while the card left behind fades.
const BLANK = new Image();
BLANK.src = 'data:image/gif;base64,R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('sourceDrag', (id) => ({
        dragging: false,
        ghost: null,
        offset: { x: 0, y: 0 },
        follow: null,

        start(event) {
            event.dataTransfer.setData('application/x-source', String(id));
            event.dataTransfer.effectAllowed = 'move';
            event.dataTransfer.setDragImage(BLANK, 0, 0);

            const rect = this.$el.getBoundingClientRect();
            this.offset = { x: event.clientX - rect.left, y: event.clientY - rect.top };

            const ghost = this.$el.cloneNode(true);
            ghost.querySelector('[data-flux-dropdown]')?.remove();
            ghost.setAttribute('x-ignore', '');
            ghost.setAttribute('aria-hidden', 'true');
            ghost.removeAttribute('draggable');
            ghost.classList.remove('t-enter', 'opacity-40');
            ghost.classList.add('t-drag-ghost');
            Object.assign(ghost.style, { position: 'fixed', top: '0', left: '0', width: `${rect.width}px`, margin: '0', pointerEvents: 'none', zIndex: '60' });
            this.ghost = ghost;
            this.move(event);
            document.body.append(ghost);

            // dragover carries the pointer position in every browser (drag does not, in Firefox).
            this.follow = (e) => this.move(e);
            document.addEventListener('dragover', this.follow);
            this.dragging = true;
        },

        move(event) {
            if (this.ghost && (event.clientX || event.clientY)) {
                this.ghost.style.translate = `${event.clientX - this.offset.x}px ${event.clientY - this.offset.y}px`;
            }
        },

        end() {
            document.removeEventListener('dragover', this.follow);
            this.ghost?.remove();
            this.ghost = null;
            this.dragging = false;
        },
    }));
});
