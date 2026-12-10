// The chat follows new content while the person is at the bottom, leaves them where they are once they
// scroll up to read, and goes back to the bottom when they send a request.
import { expect, test } from '@playwright/test';

const distanceFromBottom = (list) => list.evaluate((el) => el.scrollHeight - el.clientHeight - el.scrollTop);

const append = (list, lines) => list.evaluate((el, lines) => {
    const block = document.createElement('p');
    block.style.height = `${lines * 20}px`;
    el.appendChild(block);
}, lines);

test('the chat sticks to the bottom while content arrives and after a request is sent', async ({ page }) => {
    await page.setViewportSize({ width: 1300, height: 600 });
    await page.goto('/dev/login/1');
    await page.goto('/projects');
    await page.locator('[data-project-thumbnail]').first().click();
    await page.waitForURL(/\/projects\/[^?]+$/);

    const list = page.locator('#chat-messages');
    // Enough history to scroll, whatever the dev project holds.
    await list.evaluate((el) => el.prepend(Object.assign(document.createElement('div'), { style: 'height: 2000px' })));
    await list.evaluate((el) => { el.scrollTop = el.scrollHeight; });

    // A streamed answer grows a little at a time.
    for (let chunk = 0; chunk < 5; chunk++) {
        await append(list, 3);
        await expect.poll(() => distanceFromBottom(list)).toBeLessThan(2);
    }

    // Reading history: new content does not pull the person down.
    await list.evaluate((el) => { el.scrollTop = 0; });
    await list.dispatchEvent('scroll');
    await append(list, 10);
    await page.waitForTimeout(200);
    expect(await list.evaluate((el) => el.scrollTop)).toBe(0);

    // Sending goes back to the bottom. The request never reaches the server, so no agent runs.
    await page.route('**/livewire*/update', () => {});
    await page.locator('[data-flux-composer] textarea').fill('Teste de rolagem');
    await page.locator('[data-flux-composer] textarea').press('Enter');
    await expect.poll(() => distanceFromBottom(list)).toBeLessThan(2);
    await append(list, 5);
    await expect.poll(() => distanceFromBottom(list)).toBeLessThan(2);
});
