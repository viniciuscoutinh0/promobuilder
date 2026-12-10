// The composer grows with its text and shrinks back when the server clears it (a sent request).
import { expect, test } from '@playwright/test';

test('the composer returns to its starting height when the prompt is cleared', async ({ page }) => {
    await page.goto('/dev/login/1');
    await page.goto('/projects');
    await page.locator('[data-project-thumbnail]').first().click();
    await page.waitForURL(/\/projects\/[^?]+$/);

    const field = page.locator('[data-flux-composer] textarea');
    const start = (await field.boundingBox()).height;

    await field.fill(Array.from({ length: 8 }, (_, line) => `linha ${line}`).join('\n'));
    await expect.poll(async () => (await field.boundingBox()).height).toBeGreaterThan(start);

    // What send() does after a request is queued.
    await field.evaluate((textarea) => {
        const id = textarea.closest('[wire\\:id]').getAttribute('wire:id');
        return window.Livewire.find(id).set('prompt', '');
    });

    await expect(field).toHaveValue('');
    await expect.poll(async () => (await field.boundingBox()).height).toBe(start);
});
