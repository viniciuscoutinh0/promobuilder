// Runs before every test file of a project (vitest.platform.config.mjs).
import "@testing-library/jest-dom/vitest";
import { cleanup } from "@testing-library/react";
import { afterEach } from "vitest";

afterEach(async () => {
  cleanup();
  // The SDK fake is loaded from the project (src/lib/promobuilder-fake.ts), when a test used it.
  const fake = globalThis.__pbRestoreFake;
  if (typeof fake === "function") fake();
});
