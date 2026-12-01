import {test, expect, configureWebp, gotoTestCase, getWebpSources} from '@yireo-webp2/webp';

test.describe('WebP srcset (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureWebp(page);
    });

    test('does not let an invalid srcset descriptor break out of the source attribute', async function ({page, pageErrors}) {
        const dialogs: string[] = [];
        page.on('dialog', async dialog => {
            dialogs.push(dialog.message());
            await dialog.dismiss();
        });

        await gotoTestCase(page, 'srcset_with_invalid_descriptor');

        expect((await getWebpSources(page)).length).toBeGreaterThan(0);
        await expect(page.locator('picture source[onerror]')).toHaveCount(0);
        await expect(page.locator('picture script')).toHaveCount(0);
        expect(dialogs).toEqual([]);
        expect(pageErrors).toEqual([]);
    });

    test('preserves image resize query parameters in the WebP source', async function ({page}) {
        await gotoTestCase(page, 'srcset_with_resize_query');

        const img = page.locator('picture img').first();
        await expect(img).toHaveAttribute('src', /\.jpg\?width=100&height=100&image-type=small_image$/);

        const sources = await getWebpSources(page);
        expect(sources).toHaveLength(1);
        expect(sources[0]).toMatch(/\.webp\?width=100&height=100&image-type=small_image 1x/);
        expect(sources[0]).toMatch(/\.webp\?width=200&height=200&image-type=small_image 2x/);

        const webpUrl = sources[0].split(' ')[0];
        const response = await page.request.get(webpUrl);
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('image/webp');
    });
});
