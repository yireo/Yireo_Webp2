import {test, expect, configureHyvaWebp} from '@yireo-webp2/webp';

/**
 * Hyva variant of webp-test-pages-test.spec.ts
 */

test.describe('WebP test pages (Hyva)', function () {
    test('are not found when the test pages are disabled', async function ({page}) {
        await configureHyvaWebp(page, {config: {'yireo_webp2/settings/test_pages': 0}});

        const response = await page.goto('/webp/test/images?case=multiple_images&nocache=' + Date.now());
        expect(response?.status()).toBe(404);
        await expect(page.locator('img[src*="/Yireo_Webp2/images/test/"]')).toHaveCount(0);
    });

    test('are available when the test pages are enabled', async function ({page}) {
        await configureHyvaWebp(page);

        const response = await page.goto('/webp/test/images?case=multiple_images&nocache=' + Date.now());
        expect(response?.status()).toBe(200);
    });
});
