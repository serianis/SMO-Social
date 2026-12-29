const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const fs = require('node:fs/promises');

(async () => {
    const browser = await chromium.launch({ channel: 'chrome', headless: true });
    const origin = 'http://127.0.0.1:8888';
    const page = await browser.newPage({ baseURL: origin });
    await page.route('**/*', route =>
        new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    page.setDefaultTimeout(15000);
    const open = async slug => {
        const response = await page.goto('/wp-admin/admin.php?page=smo-social-' + slug);
        assert.equal(response.status(), 200);
        assert.doesNotMatch(await page.locator('body').innerText(), /Fatal error:|WordPress database error|Warning:/);
    };
    try {
        await page.goto('/wp-login.php');
        await page.fill('#user_login', 'admin');
        await page.fill('#user_pass', 'adminpass');
        await page.click('#wp-submit');
        await page.waitForSelector('#wpadminbar');
        await open('templates');
        const form = page.locator('.smo-workspace form').first();
        await form.locator('[name=name]').fill('Browser test');
        await form.locator('textarea').fill('Δοκιμή');
        await form.locator('button').click();
        const section = page.locator('.smo-workspace section').filter({ hasText: 'Browser test' });
        await section.locator('a').click();
        assert.equal(await page.inputValue('#post_content'), 'Δοκιμή');
        await page.click('.smo-utm summary');
        await page.fill('.smo-utm input[type=url]', 'https://example.org/?q=a#part');
        await page.fill('[data-param=utm_campaign]', 'browser test');
        await page.click('.smo-utm button');
        assert.match(await page.inputValue('#post_content'), /q=a&utm_campaign=browser\+test#part/);
        console.log('Template persistence, Unicode prefill and UTM form OK');
        await open('content-import');
        assert.match(await page.locator('.smo-workspace').innerText(), /News/);
        await open('reports');
        for (const format of ['csv', 'json']) {
            const download = page.waitForEvent('download');
            await page.click('.smo-workspace [value=' + format + ']');
            const file = await download;
            assert.equal(file.suggestedFilename(), 'smo-report.' + format);
            const data = await fs.readFile(await file.path(), 'utf8');
            assert.match(data, /published/);
            if (format === 'json') assert.ok(JSON.parse(data).length);
            else assert.ok(data.startsWith('day,status,platforms,posts'));
        }
        console.log('RSS draft and both downloads OK');
        const future = new Date(Date.now() + 2 * 86400000);
        await open('calendar&month=' + future.toISOString().slice(0, 7));
        const event = page.locator('.smo-month details').filter({hasText: 'Scheduled REST page'});
        await event.locator('summary').click();
        const when = new Date(Date.now() + 4 * 86400000).toISOString().slice(0, 16);
        await event.locator('[name=when]').fill(when);
        await event.locator('button').click();
        await page.waitForSelector('.smo-workspace [role=status]');
        assert.equal(await event.locator('[name=when]').inputValue(), when);
        console.log('Calendar reschedule persisted across redirect');
        await page.goto('/wp-admin/post-new.php');
        await page.waitForFunction(() => window.wp?.plugins?.getPlugin('smo-share') && window.smoShare?.platforms.includes('twitter'));
        console.log('Gutenberg panel registered with connected fixture');
    } catch (error) {
        console.error(page.url(), (await page.locator('body').innerText()).slice(-600));
        throw error;
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
