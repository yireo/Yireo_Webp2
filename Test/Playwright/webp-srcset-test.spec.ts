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
});
