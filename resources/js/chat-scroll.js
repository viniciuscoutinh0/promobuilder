// The chat list follows new content (a sent request, streamed words, activity lines) while the person
// is at the bottom. Scrolling up to read stops it; sending a request or scrolling back down resumes it.
const NEAR_BOTTOM_PX = 48;

document.addEventListener('alpine:init', () => {
    window.Alpine.data('chatScroll', () => ({
        ready: false,
        pinned: true,

        init() {
            const keep = () => this.pinned && this.toBottom();

            new MutationObserver(keep).observe(this.$el, { childList: true, subtree: true, characterData: true });
            new ResizeObserver(keep).observe(this.$el);
            this.toBottom();
            this.$nextTick(() => (this.ready = true));
        },

        onScroll() {
            const el = this.$el;
            this.pinned = el.scrollHeight - el.clientHeight - el.scrollTop < NEAR_BOTTOM_PX;
        },

        follow() {
            this.pinned = true;
            this.toBottom();
        },

        toBottom() {
            this.$el.scrollTop = this.$el.scrollHeight;
        },
    }));
});
