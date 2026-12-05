// docs/design.md, "Movimento e ícones": with prefers-reduced-motion the flows work without motion.
import { expect, test } from '@playwright/test';

test.use({ reducedMotion: 'reduce' });

const motionOf = (page, selector) =>
    page.locator(selector).evaluateAll((elements) =>
        elements.map((element) => {
            const style = getComputedStyle(element);

            return { transition: style.transitionDuration, animation: style.animationName };
        }),
    );

test('the main flows work and nothing moves', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto('/dev/login/1');

    // New project screen: the plus menu opens and the Planejar pill toggles.
    await page.goto('/new');
    const plan = page.getByRole('button', { name: 'Planejar' });
    const before = await plan.getAttribute('aria-pressed');
    await plan.click();
    await expect(plan).not.toHaveAttribute('aria-pressed', before ?? '');
    await page.getByRole('button', { name: 'Mais ações' }).click();
    await expect(page.getByRole('menuitem').first()).toBeVisible();
    await page.keyboard.press('Escape');

    // Project grid: search filters the cards.
    await page.goto('/projects');
    const cards = page.locator('[data-project-thumbnail]');
    await expect(cards.first()).toBeVisible();
    await page.locator('[data-flux-main] input').first().fill('zzzz-nenhum-projeto');
    await expect(page.getByText('Nenhum projeto encontrado', { exact: true })).toBeVisible();

    // Project page: the canvas tabs switch and the preview frames do not animate.
    await page.goto('/projects');
    await cards.first().click();
    await page.waitForURL(/\/projects\/.+/);
    await page.getByRole('button', { name: 'Código', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Código', exact: true })).toHaveAttribute('aria-pressed', 'true');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();

    for (const motion of await motionOf(page, '.t-preview-frame, .t-skel-content, .t-skel-skeleton')) {
        expect(motion.transition.split(',').every((duration) => parseFloat(duration) === 0)).toBe(true);
    }

    for (const motion of await motionOf(page, '.t-matrix i, .t-build-bar')) {
        expect(motion.animation).not.toMatch(/t-matrix-pulse|t-build-bar/);
    }

    // Reduced motion is gentler, not zero: an entrance keeps its fade and drops the rise and the blur.
    for (const motion of await motionOf(page, '.t-enter')) {
        expect(motion.animation).toBe('t-fade');
    }

    expect(errors).toEqual([]);
});
