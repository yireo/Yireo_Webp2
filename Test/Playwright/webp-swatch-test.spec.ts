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

    test('replaces media callback images before calling the parent', async function ({page, pageErrors}) {
        await page.goto('/');
        await expectBodyClass(page, 'webp');

        const result: any = await callProductMediaCallback(page);

        expect(result.response).toEqual({
            large: 'a.webp',
            large_webp: 'a.webp',
            gallery: [{img: 'b.webp', img_webp: 'b.webp', full: 'c.jpg'}],
        });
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
    });

    test('replaces the jsonConfig images before the parent _init runs', async function ({page, pageErrors}) {
        await page.goto('/');
        await expectBodyClass(page, 'webp');

        expect(await initWithStubbedParent(page)).toEqual({img: 'b.webp', img_webp: 'b.webp', thumb: 'c.jpg'});
        expect(pageErrors).toEqual([]);
    });

    test('shows the WebP image of a selected swatch in a listing without ajax', async function ({page, pageErrors}) {
        await page.goto('/');
        await addListingFixture(page);

        const result = await page.evaluate(() => new Promise(resolve => {
            (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
                const widget = Object.create($.mage.SwatchRenderer.prototype);
                widget.element = $('#webp-tile-1 .swatch');
                widget.options = $.extend(true, {}, $.mage.SwatchRenderer.prototype.options);
                widget.updateBaseImage([{img: '/media/child.webp'}], $('#webp-tile-1'), false);

                resolve({
                    src: $('#webp-tile-1 .product-image-photo').attr('src'),
                    srcset: $('#webp-tile-1 source').attr('srcset'),
                    sources: $('#webp-tile-1 source').length,
                    otherSrcset: $('#webp-tile-2 source').attr('srcset'),
                });
            });
        }));

        expect(result).toEqual({
            src: '/media/child.webp',
            srcset: '/media/child.webp',
            sources: 1,
            otherSrcset: '/media/tile-2.webp 1x, /media/tile-2-2x.webp 2x',
        });
        expect(pageErrors).toEqual([]);
    });

    test('removes the WebP source in a listing when the selected swatch image is no WebP', async function ({page, pageErrors}) {
        await page.goto('/');
        await addListingFixture(page);

        const result = await page.evaluate(() => new Promise(resolve => {
            (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
                const widget = Object.create($.mage.SwatchRenderer.prototype);
                widget.element = $('#webp-tile-1 .swatch');
                widget.options = $.extend(true, {}, $.mage.SwatchRenderer.prototype.options);
                widget.updateBaseImage([{img: '/media/child.jpg'}], $('#webp-tile-1'), false);
                widget.updateBaseImage([], $('#webp-tile-2'), false);

                resolve({
                    src: $('#webp-tile-1 .product-image-photo').attr('src'),
                    sources: $('#webp-tile-1 source').length,
                    otherSources: $('#webp-tile-2 source').length,
                });
            });
        }));

        expect(result).toEqual({src: '/media/child.jpg', sources: 0, otherSources: 1});
        expect(pageErrors).toEqual([]);
    });

    test('restores the original WebP image when a swatch is deselected', async function ({page, pageErrors}) {
        await page.goto('/');
        await expectBodyClass(page, 'webp');
        await addListingFixture(page);

        expect(await createListingWidget(page)).toEqual({
            initial: [{img: '/media/tile-1.webp'}],
            src: '/media/tile-1.webp',
            srcset: '/media/tile-1.webp 1x, /media/tile-1-2x.webp 2x',
        });
        expect(pageErrors).toEqual([]);
    });

    test('keeps the original images in a listing when the browser lacks WebP support', async function ({page, pageErrors}) {
        await disableWebpSupport(page);
        await page.goto('/');
        await expectBodyClass(page, 'no-webp');
        await addListingFixture(page);

        expect(await initWithStubbedParent(page)).toEqual({img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg'});
        expect(await createListingWidget(page)).toEqual({
            initial: [{img: '/media/tile-1.jpg'}],
            src: '/media/tile-1.jpg',
            srcset: undefined,
        });
        expect(pageErrors).toEqual([]);
    });
});

/**
 * Add two product tiles, like in a category listing, each with a WebP picture
 */
async function addListingFixture(page: Page) {
    await page.evaluate(() => {
        const tile = (id: number) => `
            <div class="product-item-info" id="webp-tile-${id}">
                <picture>
                    <source type="image/webp" srcset="/media/tile-${id}.webp 1x, /media/tile-${id}-2x.webp 2x">
                    <img class="product-image-photo" src="/media/tile-${id}.jpg" alt="">
                </picture>
                <div class="product-item-details">
                    <div class="price-box price-final_price" data-product-id="${1000 + id}"></div>
                    <div class="swatch"></div>
                </div>
            </div>`;
        const fixture = document.createElement('div');
        fixture.innerHTML = tile(1) + tile(2);
        document.body.appendChild(fixture);
    });
}

/**
 * Run _create() for the first tile and restore its initial image, like deselecting a swatch does
 */
async function createListingWidget(page: Page) {
    return page.evaluate(() => new Promise(resolve => {
        (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
            const widget = Object.create($.mage.SwatchRenderer.prototype);
            widget.element = $('#webp-tile-1 .swatch');
            widget.options = $.extend(true, {}, $.mage.SwatchRenderer.prototype.options);

            widget._create();
            widget.updateBaseImage([{img: '/media/child.webp'}], $('#webp-tile-1'), false);
            widget.updateBaseImage(widget.options.mediaGalleryInitial, $('#webp-tile-1'), false);

            resolve({
                initial: widget.options.mediaGalleryInitial,
                src: $('#webp-tile-1 .product-image-photo').attr('src'),
                srcset: $('#webp-tile-1 source').attr('srcset'),
            });
        });
    }));
}

/**
 * Call _init() of the mixin, while the original method of Magento_Swatches is stubbed
 */
async function initWithStubbedParent(page: Page) {
    return page.evaluate(() => new Promise(resolve => {
        (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
            const prototype = $.mage.SwatchRenderer.prototype;
            const parentPrototype = Object.getPrototypeOf(prototype);
            const originalInit = parentPrototype._init;

            let parentImages: any = null;
            parentPrototype._init = function () {
                parentImages = JSON.parse(JSON.stringify(this.options.jsonConfig.images[1][0]));
            };

            const widget = Object.create(prototype);
            widget.options = {jsonConfig: {images: {1: [{img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg'}]}}};

            try {
                widget._init();
            } finally {
                parentPrototype._init = originalInit;
            }

            resolve(parentImages);
        });
    }));
}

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
