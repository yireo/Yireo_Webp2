import {Page} from '@playwright/test';
import {test, expect, configureWebp, disableWebpSupport, expectBodyClass} from '@yireo-webp2/webp';

/**
 * The swatch-renderer mixin is tested via the prototype of the (mixed in) widget mage.SwatchRenderer, so no
 * configurable product with swatches is needed
 */

test.describe('WebP swatch renderer (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureWebp(page);
    });

    test('replaces image data with the WebP variants', async function ({page, pageErrors}) {
        await page.goto('/');

        const result = await page.evaluate(() => new Promise(resolve => {
            (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
                const prototype = $.mage.SwatchRenderer.prototype;
                resolve({
                    replaced: prototype._replaceImageData({img: 'a.jpg', img_webp: 'a.webp', full: 'b.jpg', thumb: 'c.jpg', thumb_webp: 'c.webp'}),
                    empty: prototype._replaceImageData({}),
                });
            });
        }));

        expect(result).toEqual({
            replaced: {img: 'a.webp', img_webp: 'a.webp', full: 'b.jpg', thumb: 'c.webp', thumb_webp: 'c.webp'},
            empty: {},
        });
        expect(pageErrors).toEqual([]);
    });

    test('replaces media callback images and removes the picture sources', async function ({page, pageErrors}) {
        await page.goto('/');
        await expectBodyClass(page, 'webp');

        const result: any = await callProductMediaCallback(page);

        expect(result.response).toEqual({
            large: 'a.webp',
            large_webp: 'a.webp',
            gallery: [{img: 'b.webp', img_webp: 'b.webp', full: 'c.jpg'}],
        });
        expect(result.sources).toBe(0);
        expect(pageErrors).toEqual([]);
    });

    test('keeps media callback images when the browser lacks WebP support', async function ({page}) {
        await disableWebpSupport(page);
        await page.goto('/');
        await expectBodyClass(page, 'no-webp');

        const result: any = await callProductMediaCallback(page);

        expect(result.response).toEqual({
            large: 'a.jpg',
            large_webp: 'a.webp',
            gallery: [{img: 'b.jpg', img_webp: 'b.webp', full: 'c.jpg'}],
        });
        expect(result.sources).toBe(0);
    });
});

/**
 * Call _ProductMediaCallback() of the mixin, while the original method of Magento_Swatches is stubbed
 */
async function callProductMediaCallback(page: Page) {
    return page.evaluate(() => new Promise(resolve => {
        (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
            const prototype = $.mage.SwatchRenderer.prototype;
            const parentPrototype = Object.getPrototypeOf(prototype);
            const originalCallback = parentPrototype._ProductMediaCallback;

            let parentResponse: any = null;
            parentPrototype._ProductMediaCallback = function ($this: any, response: any) {
                parentResponse = JSON.parse(JSON.stringify(response));
            };

            const container = document.createElement('div');
            container.className = 'product-image-container-42';
            container.innerHTML = '<picture><source type="image/webp" srcset="/media/a.webp"><img src="/media/a.jpg" alt=""></picture>';
            document.body.appendChild(container);

            const widget = Object.create(prototype);
            widget._determineProductData = () => ({productId: '42'});

            try {
                widget._ProductMediaCallback($(container), {
                    large: 'a.jpg',
                    large_webp: 'a.webp',
                    gallery: [{img: 'b.jpg', img_webp: 'b.webp', full: 'c.jpg'}],
                }, false);
            } finally {
                parentPrototype._ProductMediaCallback = originalCallback;
            }

            resolve({response: parentResponse, sources: container.querySelectorAll('source').length});
        });
    }));
}
