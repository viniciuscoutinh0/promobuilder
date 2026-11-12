// The only Vite config the builder runs. Projects never execute their own config: it is
// untrusted code (see server.mjs). Lives in /template so plugin imports resolve there.
import path from "node:path";
import tailwindcss from "@tailwindcss/vite";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vite";

const root = process.env.BUILD_ROOT;

export default defineConfig({
  root,
  base: "/",
  plugins: [react(), tailwindcss()],
  resolve: {
    alias: { "@": path.resolve(root, "src") },
  },
  // An inline (empty) PostCSS config stops Vite from loading postcss.config.* from the project.
  css: { postcss: {} },
  logLevel: "warn",
});
