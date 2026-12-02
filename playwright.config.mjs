// Browser tests (tests/Browser), run against the local app in the Playwright image:
//   docker run --rm --network host -v "$PWD":/work -w /work mcr.microsoft.com/playwright:v1.65.0-noble npx playwright test
// They log in through the local-only /dev/login route and use the dev database (at least one project).
import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: 'tests/Browser',
    timeout: 60_000,
    use: {
        baseURL: process.env.PROMOBUILDER_URL ?? 'http://promobuilder.localhost',
        viewport: { width: 1300, height: 860 },
    },
});
