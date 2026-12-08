// The project's Mais panel: its sections and the link that opens one (ADR 0012).
import { expect, test } from '@playwright/test';

test('Mais opens its sections and keeps the open one in the address', async ({ page }) => {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));

    await page.goto('/dev/login/1');
    await page.goto('/projects');
    await page.locator('[data-project-thumbnail]').first().click();
    await page.waitForURL(/\/projects\/[^?]+$/);
    const project = page.url();

    await page.getByRole('button', { name: 'Mais', exact: true }).click();
    await expect(page).toHaveURL(/tab=mais&section=habilidades/);
    await expect(page.locator('[data-section="habilidades"]')).toHaveAttribute('aria-current', 'page');

    await page.locator('[data-section="dados"]').click();
    await expect(page).toHaveURL(/section=dados/);
    await expect(page.getByText('Tabelas e relatórios dos sistemas da casa')).toBeVisible();

    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page).toHaveURL(project);

    // A direct link opens the section; an unknown one falls back to the first.
    await page.goto(project + '?tab=mais&section=dados');
    await expect(page.getByText('Tabelas e relatórios dos sistemas da casa')).toBeVisible();
    await page.goto(project + '?tab=mais&section=nada');
    await expect(page.locator('[data-section="habilidades"]')).toHaveAttribute('aria-current', 'page');

    // The project menu opens Dados da empresa inside Mais.
    await page.goto(project);
    await page.getByRole('button', { name: 'Menu do projeto' }).click();
    await page.getByRole('menuitem', { name: 'Dados da empresa' }).click();
    await expect(page).toHaveURL(/section=dados/);

    expect(errors).toEqual([]);
});
