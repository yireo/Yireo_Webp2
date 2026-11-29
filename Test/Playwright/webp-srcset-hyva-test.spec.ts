import {test, expect, configureHyvaWebp, gotoTestCase, getWebpSources} from '@yireo-webp2/webp';

/**
 * Hyva variant of webp-srcset-test.spec.ts
 */

test.describe('WebP srcset (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page);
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
