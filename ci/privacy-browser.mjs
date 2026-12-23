// Run after the GitHub build, only against the temporary Core server in this job.
import assert from 'node:assert/strict';
import { mkdir } from 'node:fs/promises';
import { chromium } from 'playwright-core';

const origin = 'http://127.0.0.1:8137';
const output = process.env.KAMPILO_PUBLIC_SCREENS;
if (output) await mkdir(output, { recursive: true });
const browser = await chromium.launch({ executablePath: process.env.CHROME_PATH });
const keys = ['appearance', 'kampilo.palette'];
try {
    for (const width of [320, 360, 1280]) {
        const mobile = width < 600;
        const context = await browser.newContext({
            viewport: { width, height: mobile ? 740 : 900 },
            hasTouch: mobile, colorScheme: width === 360 ? 'dark' : 'light',
        });
        const page = await context.newPage();
        const capture = async (label, fullPage = false) => {
            if (!output) return;
            assert.equal(page.url().startsWith(origin + '/'), true);
            await page.screenshot({ path: output + '/' + label + '-' + width + '.png', fullPage, animations: 'disabled' });
        };
        const errors = [];
        page.on('pageerror', e => errors.push(e.name));
        page.setDefaultTimeout(8000);
        const button = name => page.getByRole('button', { name, exact: true });
        const press = async target => mobile ? target.tap() : target.click();
        const fits = async label => {
            await page.evaluate(() => document.fonts.ready);
            const overflow = await page.evaluate(() => document.documentElement.scrollWidth - innerWidth);
            assert.ok(overflow <= 0, label + ' has horizontal overflow at ' + width);
        };
        const visit = async path => {
            const response = await page.goto(origin + path);
            assert.equal(response.status(), 200, path);
            await page.getByRole('main').first().waitFor();
            await fits(path);
        };
        await visit('/login');
        await page.locator('[aria-label="Cookiekeuze"]').waitFor();
        await fits('banner');
        // Autofocus must not scroll the first-visit notice out of view.
        const firstChoice = await page.locator('[aria-label="Cookiekeuze"]').boundingBox();
        assert.ok(firstChoice && firstChoice.y >= 0 && firstChoice.y + firstChoice.height <= page.viewportSize().height,
            'First visit must show both cookie actions without scrolling at ' + width);
        assert.equal(await page.evaluate(() => document.activeElement?.id === 'email'), false);
        await capture('keuze');
        await press(button('Donker'));
        assert.equal(await page.evaluate(() => localStorage.getItem('appearance')), null);
        assert.equal((await context.cookies()).some(c => c.name === 'appearance'), false);
        await press(button('Alleen noodzakelijk'));
        await page.locator('[aria-label="Cookiekeuze"]').waitFor({ state: 'detached' });
        await visit('/privacy');
        await capture('privacy', true);
        const nav = page.locator('nav[aria-label="Privacy en cookies"]');
        assert.equal(await nav.locator('[aria-current="page"]').getAttribute('href'), '/privacy');
        await press(nav.getByRole('link', { name: 'Cookies', exact: true }));
        await page.waitForURL(origin + '/cookies');
        const trigger = button('Cookiekeuze wijzigen');
        await trigger.waitFor();
        await fits('cookies');
        await capture('cookies', true);
        await trigger.focus();
        await page.keyboard.press('Enter');
        const dialog = page.getByRole('dialog');
        await dialog.waitFor();
        await fits('dialog');
        await capture('instellingen');
        assert.equal(await dialog.evaluate(el => el.scrollWidth <= el.clientWidth + 1), true);
        await page.keyboard.press('Escape');
        await dialog.waitFor({ state: 'hidden' });
        await page.waitForFunction(() => document.activeElement?.textContent?.trim() === 'Cookiekeuze wijzigen');
        await press(trigger);
        await press(button('Voorkeuren toestaan'));
        await dialog.waitFor({state:'hidden'});
        await visit('/login');
        assert.equal(await page.locator('[aria-label="Cookiekeuze"]').count(), 0);
        assert.equal(await page.evaluate(() => document.activeElement?.id), 'email');
        await fits('login after choice');
        await press(button('Donker'));
        await page.reload();
        await button('Donker').waitFor();
        assert.equal(await page.evaluate(() => document.documentElement.classList.contains('dark')), true);
        assert.equal(await page.evaluate(() => localStorage.getItem('appearance')), 'dark');
        await page.evaluate(() => localStorage.setItem('kampilo.palette', 'seaside'));
        await visit('/cookies');
        assert.equal(await page.evaluate(() => document.documentElement.dataset.palette), 'seaside');
        await press(trigger);
        await press(button('Alleen noodzakelijk'));
        await dialog.waitFor({state:'hidden'});
        assert.deepEqual(await page.evaluate(list => list.map(k => localStorage.getItem(k)), keys), [null,null]);
        const cookies = await context.cookies();
        assert.equal(cookies.find(c => c.name === 'kampilo_choice')?.value, 'v1.essential');
        assert.equal(cookies.some(c => c.name === 'appearance'), false);
        await page.reload();
        await trigger.waitFor();
        assert.equal(await page.evaluate(() => document.documentElement.dataset.palette), 'campfire');
        assert.equal(await page.locator('[aria-label="Cookiekeuze"]').count(), 0);
        await press(trigger);
        await press(dialog.getByText('Per doel kiezen', { exact: true }));
        await press(dialog.getByRole('checkbox', { name: 'Eerdere stappen in dit tabblad' }));
        await fits('consent purposes');
        await press(button('Selectie bewaren'));
        await dialog.waitFor({state:'hidden'});
        assert.equal((await context.cookies()).find(c => c.name === 'kampilo_choice')?.value, 'v1.n');
        await page.reload();
        await page.getByText('Je geeft toestemming voor eerdere stappen.', {exact:true}).waitFor();
        await press(trigger);
        await press(button('Alleen noodzakelijk'));
        await dialog.waitFor({state:'hidden'});
        assert.deepEqual(errors, []);
        console.log('Privacy and cookie choices passed at ' + width + 'px, ' + (mobile ? 'touch' : 'mouse') + ' and keyboard');
        await context.close();
    }
} finally {
    await browser.close();
}
