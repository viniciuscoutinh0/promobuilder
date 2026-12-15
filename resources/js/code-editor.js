// Monaco editors: the project code tab and the SQL field of the admin queries. Loaded lazily: the
// bundle is large and most visits never open either.
let monacoPromise = null;

function loadMonaco() {
    monacoPromise ??= Promise.all([
        import('monaco-editor'),
        import('monaco-editor/editor/editor.worker?worker'),
        import('monaco-editor/language/typescript/ts.worker?worker'),
        import('monaco-editor/language/json/json.worker?worker'),
        import('monaco-editor/language/css/css.worker?worker'),
        import('monaco-editor/language/html/html.worker?worker'),
    ]).then(([monaco, editorWorker, tsWorker, jsonWorker, cssWorker, htmlWorker]) => {
        self.MonacoEnvironment = {
            getWorker(_, label) {
                if (label === 'typescript' || label === 'javascript') return new tsWorker.default();
                if (label === 'json') return new jsonWorker.default();
                if (label === 'css') return new cssWorker.default();
                if (label === 'html') return new htmlWorker.default();
                return new editorWorker.default();
            },
        };

        // Generated projects resolve imports through Vite; without their node_modules the
        // TypeScript service would flag every import, so keep only syntax diagnostics.
        const ts = monaco.typescript ?? monaco.languages.typescript;
        for (const defaults of [ts.typescriptDefaults, ts.javascriptDefaults]) {
            defaults.setDiagnosticsOptions({ noSemanticValidation: true, noSyntaxValidation: false });
            defaults.setCompilerOptions({ jsx: ts.JsxEmit.ReactJSX, target: ts.ScriptTarget.ESNext, allowJs: true });
        }

        return monaco;
    });

    return monacoPromise;
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('codeEditor', ($wire) => {
        // Monaco objects stay outside Alpine's reactive state: proxying them freezes the page.
        let editor = null;
        let monaco = null;

        return {
            path: null,
            readOnly: true,
            dirty: false,
            savedContent: '',

            init() {
                window.addEventListener('code-open', (event) => this.show(event.detail));
                window.addEventListener('code-saved', (event) => {
                    if (event.detail.path === this.path) {
                        this.savedContent = editor?.getValue() ?? '';
                        this.dirty = false;
                    }
                });
            },

            async show({ path, content, language, read_only }) {
                monaco ??= await loadMonaco();
                const dark = document.documentElement.classList.contains('dark');

                if (! editor) {
                    editor = monaco.editor.create(this.$refs.editor, {
                        automaticLayout: true,
                        minimap: { enabled: false },
                        fontSize: 13,
                        fontFamily: getComputedStyle(document.documentElement).getPropertyValue('--font-mono').trim() || 'monospace',
                        tabSize: 2,
                        theme: dark ? 'vs-dark' : 'vs',
                    });
                    editor.onDidChangeModelContent(() => {
                        this.dirty = editor.getValue() !== this.savedContent;
                    });
                    editor.addCommand(monaco.KeyMod.CtrlCmd | monaco.KeyCode.KeyS, () => this.save());
                }

                const uri = monaco.Uri.parse('file:///' + path);
                monaco.editor.getModel(uri)?.dispose();
                editor.setModel(monaco.editor.createModel(content, language, uri));
                editor.updateOptions({ readOnly: read_only });

                this.path = path;
                this.readOnly = read_only;
                this.savedContent = content;
                this.dirty = false;
            },

            save() {
                if (! editor || this.readOnly || ! this.dirty) return;

                $wire.save(this.path, editor.getValue());
            },
        };
    });

    // A SQL field bound with wire:model through x-modelable. The editor's DOM sits under wire:ignore,
    // so Livewire's morph leaves it alone; a value set from the server (open another query) is pushed in.
    // start() runs the first time the field shows (x-intersect.once): the form lives in a closed flyout,
    // and most visits to the page never open it.
    window.Alpine.data('sqlEditor', () => {
        let editor = null;
        let themeObserver = null;

        return {
            value: '',

            async start() {
                const monaco = await loadMonaco();
                // Transparent, so the field wears the same surface as the Flux inputs around it.
                for (const [name, base] of [['sql-light', 'vs'], ['sql-dark', 'vs-dark']]) {
                    monaco.editor.defineTheme(name, { base, inherit: true, rules: [], colors: { 'editor.background': '#00000000', 'editorGutter.background': '#00000000' } });
                }
                const theme = () => (document.documentElement.classList.contains('dark') ? 'sql-dark' : 'sql-light');

                editor = monaco.editor.create(this.$refs.editor, {
                    value: this.value ?? '',
                    language: 'sql',
                    ariaLabel: 'SQL',
                    // Tab moves to the next field, so the form stays usable from the keyboard.
                    tabFocusMode: true,
                    automaticLayout: true,
                    minimap: { enabled: false },
                    // Its pinned lines take the editor's background, transparent here, and would overlap the text.
                    stickyScroll: { enabled: false },
                    wordWrap: 'on',
                    scrollBeyondLastLine: false,
                    fontSize: 13,
                    fontFamily: getComputedStyle(document.documentElement).getPropertyValue('--font-mono').trim() || 'monospace',
                    tabSize: 4,
                    padding: { top: 8, bottom: 8 },
                    theme: theme(),
                });
                editor.onDidChangeModelContent(() => {
                    this.value = editor.getValue();
                });
                this.$watch('value', (value) => {
                    if (editor.getValue() !== (value ?? '')) editor.setValue(value ?? '');
                });

                // The user menu switches the theme without a reload.
                themeObserver = new MutationObserver(() => monaco.editor.setTheme(theme()));
                themeObserver.observe(document.documentElement, { attributes: true, attributeFilter: ['class'] });
            },

            destroy() {
                themeObserver?.disconnect();
                editor?.dispose();
            },
        };
    });
});
