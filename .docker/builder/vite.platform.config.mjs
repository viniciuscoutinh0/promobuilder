// The only Vite config the builder runs. Projects never execute their own config: it is
// untrusted code (see server.mjs). Lives in /template so plugin imports resolve there.
import path from "node:path";
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";
import { buildGuard } from "/app/build-guard.mjs";
import { visualSourcePlugin } from "/app/visual/source-plugin.mjs";

const root = process.env.BUILD_ROOT;
// Preview builds only: data-src marks for Visual Edits. The published build stays clean.
const visualEdits = process.env.PB_VISUAL_EDITS === "1";
const kind = process.env.PB_PROJECT_KIND;

export default defineConfig({
  root,
  base: "/",
  plugins: [buildGuard([root, path.join(import.meta.dirname, "node_modules")]), ...(visualEdits ? [visualSourcePlugin(root, kind)] : []), react(), tailwindcss()],
  // Decks mark their texts with data-deck-field only in the preview (src/deck/fields.ts).
  define: { "import.meta.env.VITE_PB_VISUAL_EDITS": JSON.stringify(visualEdits ? "1" : "") },
  resolve: {
    alias: { "@": path.resolve(root, "src") },
  },
  // An inline (empty) PostCSS config stops Vite from loading postcss.config.* from the project.
  css: { postcss: {} },
  logLevel: "warn",
});
