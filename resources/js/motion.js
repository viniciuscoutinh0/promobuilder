// Alpine pieces behind the t-* transitions in resources/css/transitions.css
// (docs/design.md, "Movimento e ícones"). Timings come from the CSS tokens.

const cssMs = (name, fallback) => {
    const value = parseFloat(getComputedStyle(document.documentElement).getPropertyValue(name));

    return Number.isFinite(value) ? value : fallback;
};

const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

document.addEventListener('alpine:init', () => {
    // Thinking states: the line shimmers while a state holds and swaps when the label changes.
    window.Alpine.data('thinkingLine', () => ({
        current: null,

        init() {
            this.current = this.$el.querySelector('.t-think-text');
        },

        show(label) {
            if (this.current === null || this.current.dataset.text === label) {
                return;
            }

            const sizer = this.$el.querySelector('.t-think-sizer');

            if (sizer.textContent.length < label.length) {
                sizer.textContent = label;
            }

            if (reducedMotion()) {
                this.current.textContent = label;
                this.current.dataset.text = label;

                return;
            }

            const swap = cssMs('--think-swap', 150);
            const gap = cssMs('--think-gap', 50);
            const leaving = this.current;
            const next = document.createElement('span');

            next.className = 't-think-text is-enter-start';
            next.textContent = label;
            next.dataset.text = label;
            leaving.classList.add('is-exit');
            this.$el.appendChild(next);
            this.current = next;

            setTimeout(() => {
                void next.offsetWidth;
                next.classList.remove('is-enter-start');
            }, gap);
            setTimeout(() => leaving.remove(), swap + gap);
        },
    }));

    // Streaming text: only the words appended since the last update resolve through a blur.
    window.Alpine.data('streamText', () => ({
        shown: '',

        sync(text) {
            if (!text.startsWith(this.shown)) {
                this.$el.textContent = '';
                this.shown = '';
            }

            const added = text.slice(this.shown.length);

            if (added === '') {
                return;
            }

            this.shown = text;

            if (reducedMotion()) {
                this.$el.append(added);

                return;
            }

            const gap = cssMs('--stream-gap', 60);
            const words = [];

            for (const part of added.split(/(\s+)/)) {
                if (part === '') {
                    continue;
                }

                if (/^\s+$/.test(part)) {
                    this.$el.append(part);
                    continue;
                }

                const word = document.createElement('span');
                word.className = 't-stream-w';
                word.textContent = part;
                this.$el.appendChild(word);
                words.push(word);
            }

            void this.$el.offsetWidth;
            words.forEach((word, index) => setTimeout(() => word.classList.add('is-in'), index * gap));
        },
    }));
});

document.addEventListener('alpine:init', () => {
    // Copy and listen under an agent answer (components/chat/answer-actions).
    window.Alpine.data('answerActions', (text) => ({
        copied: false,
        speaking: false,

        async copy() {
            try {
                await navigator.clipboard.writeText(text);
            } catch {
                const field = Object.assign(document.createElement('textarea'), { value: text });
                document.body.appendChild(field);
                field.select();
                document.execCommand('copy');
                field.remove();
            }

            this.copied = true;
            setTimeout(() => (this.copied = false), 1500);
        },

        toggleSpeech() {
            if (!('speechSynthesis' in window)) {
                return;
            }

            window.speechSynthesis.cancel();

            if (this.speaking) {
                this.speaking = false;

                return;
            }

            // Read the words, not the markdown: drop code blocks and formatting marks.
            const plain = text
                .replace(/```[\s\S]*?```/g, ' ')
                .replace(/[*_`#>]/g, '')
                .replace(/\[([^\]]+)\]\([^)]*\)/g, '$1');
            const utterance = new SpeechSynthesisUtterance(plain);
            utterance.lang = 'pt-BR';
            utterance.onend = () => (this.speaking = false);
            utterance.onerror = () => (this.speaking = false);
            this.speaking = true;
            window.speechSynthesis.speak(utterance);
        },
    }));
});
