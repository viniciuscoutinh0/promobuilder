// The only Vitest config the checker runs (see checker.mjs). Projects never execute their own
// config. Lives in /template so imports resolve against the template's node_modules.
import path from "node:path";
import react from "@vitejs/plugin-react";
import { defineConfig } from "vitest/config";

const root = process.env.BUILD_ROOT;

export default defineConfig({
  root,
  plugins: [react()],
  resolve: {
    alias: { "@": path.resolve(root, "src") },
  },
  css: { postcss: {} },
  // node_modules is read-only in the checker.
  cacheDir: path.join(process.env.TMPDIR ?? "/tmp", "vitest-cache"),
  test: {
    // Every check starts from scratch; the default cache lives in the read-only node_modules.
    fsModuleCache: false,
    environment: "jsdom",
    include: ["src/**/*.test.{ts,tsx}"],
    setupFiles: ["/template/vitest.setup.mjs"],
    restoreMocks: true,
    testTimeout: 10_000,
    passWithNoTests: true,
    reporters: ["default"],
    watch: false,
  },
});
