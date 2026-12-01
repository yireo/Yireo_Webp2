import {Page} from '@playwright/test';
import {test, expect, configureWebp} from '@yireo-webp2/webp';

const testCaseUrl = (): string => '/webp/test/images?case=pagebuilder_mobile_image&nocache=' + Date.now() + Math.random();

async function getBackgroundStyles(page: Page): Promise<string> {
    return (await page.locator('[data-content-type="banner"] style').allTextContents()).join('');
}

/**
 * Open the test page twice, so that the static background images (and their WebP versions) are published in developer mode
 */
async function gotoPageBuilderTestCase(page: Page) {
    await page.goto(testCaseUrl());
    const imageUrls = (await getBackgroundStyles(page)).match(/https?:\/\/[^)]+\.(jpg|jpeg|png|webp)/g) ?? [];
    for (const imageUrl of imageUrls) {
        await page.request.get(imageUrl);
        await page.request.get(imageUrl.replace(/\.(jpg|jpeg|png)$/, '.webp'));
    }

    await page.goto(testCaseUrl());
    test.skip(
        await page.locator('[data-content-type="banner"] style').count() === 0,
        'Magento_PageBuilder did not render background image styles'
    );
}

async function getBannerBackgroundImage(page: Page): Promise<string> {
    return page.locator('.pagebuilder-banner-wrapper').evaluate(
        (element: HTMLElement) => getComputedStyle(element).backgroundImage
    );
}

test.describe('WebP PageBuilder mobile image (Luma)', function () {
    test('converts the mobile background image when CSS backgrounds are converted', async function ({page, pageErrors}) {
        await configureWebp(page, {config: {'yireo_nextgenimages/settings/convert_css_backgrounds': 1}});
        await page.setViewportSize({width: 375, height: 800});
        await gotoPageBuilderTestCase(page);

        const styles = await getBackgroundStyles(page);
        expect(styles).toMatch(/@media[^{]+\{[^{]+\{background-image: url\([^)]+\/flowers\.webp\)/);
        expect(styles).not.toContain('flowers.jpg');

        const backgroundImage = await getBannerBackgroundImage(page);
        expect(backgroundImage).toMatch(/\/flowers\.webp"?\)$/);

        const webpUrl = backgroundImage.replace(/^url\("?|"?\)$/g, '');
        const response = await page.request.get(webpUrl);
        expect(response.status(), `Status of ${webpUrl}`).toBe(200);
        expect(response.headers()['content-type']).toContain('image/webp');
        expect(pageErrors).toEqual([]);
    });

    test('keeps the desktop background image for desktop viewports', async function ({page}) {
        await configureWebp(page, {config: {'yireo_nextgenimages/settings/convert_css_backgrounds': 1}});
        await page.setViewportSize({width: 1280, height: 800});
        await gotoPageBuilderTestCase(page);

        expect(await getBannerBackgroundImage(page)).toMatch(/\/goku\.(jpg|webp)"?\)$/);
    });

    test('leaves the background images alone when CSS backgrounds are not converted', async function ({page}) {
        await configureWebp(page, {config: {'yireo_nextgenimages/settings/convert_css_backgrounds': 0}});
        await page.setViewportSize({width: 375, height: 800});
        await gotoPageBuilderTestCase(page);

        const styles = await getBackgroundStyles(page);
        expect(styles).toContain('flowers.jpg');
        expect(styles).not.toContain('.webp');
        expect(await getBannerBackgroundImage(page)).toMatch(/\/flowers\.jpg"?\)$/);
    });
});
