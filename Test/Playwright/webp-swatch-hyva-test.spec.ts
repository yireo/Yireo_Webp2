import {Page} from '@playwright/test';
import {
    test,
    expect,
    configureHyvaWebp,
    disableWebpSupport,
    expectBodyClass,
    gotoProduct,
    PRODUCT,
} from '@yireo-webp2/webp';

/**
 * Hyva variant of webp-swatch-test.spec.ts: A swatch in a Hyva product list dispatches "update-gallery-<productId>"
 * on window, upon which the product image only changes its src. The WebP source of the picture is updated by
 * hyva/product-list-image-webp.phtml (issue #177). Product list images are added to the page, so no configurable
 * product with swatches is needed.
 */

const OLD_WEBP = '<source type="image/webp" srcset="/media/old.webp">';
const listImage = (productId: number) =>
    `<img src="/media/old.jpg" alt="" @update-gallery-${productId}.window="updateImage">`;

test.describe('WebP product list swatches (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
        await gotoProduct(page);
        await expectBodyClass(page, 'webp');
    });

    test('uses the WebP image of the swatch response', async function ({page, pageErrors}) {
        const result = await updateGallery(page, OLD_WEBP + listImage(9001), 9001, {
            medium: '/media/new.jpg',
            medium_webp: '/media/new.jpg.webp',
        });

        expect(result.srcset).toMatch(/\/media\/new\.jpg\.webp$/);
        expect(result.errors).toEqual([]);
        expect(pageErrors).toEqual([]);
    });

    test('falls back to the original image without a WebP image', async function ({page}) {
        const result = await updateGallery(page, OLD_WEBP + listImage(9002), 9002, {medium: '/media/new.png'});

        expect(result.srcset).toMatch(/\/media\/new\.png$/);
        expect(result.errors).toEqual([]);
    });

    test('supports an image URL as event detail (Hyva 1.3)', async function ({page}) {
        const result = await updateGallery(page, OLD_WEBP + listImage(9003), 9003, '/media/new.jpg');

        expect(result.srcset).toMatch(/\/media\/new\.jpg$/);
        expect(result.errors).toEqual([]);
    });

    test('keeps the WebP source on an empty event detail', async function ({page}) {
        for (const detail of [null, {}, {medium: ''}]) {
            const result = await updateGallery(page, OLD_WEBP + listImage(9004), 9004, detail);

            expect(result.srcset, `WebP source for ${JSON.stringify(detail)}`).toMatch(/\/media\/old\.webp$/);
            expect(result.errors).toEqual([]);
        }
    });

    test('does not fail without a WebP source', async function ({page}) {
        const result = await updateGallery(page, listImage(9005), 9005, {medium: '/media/new.jpg'});

        expect(result.srcset).toBeNull();
        expect(result.errors).toEqual([]);
    });

    test('only updates the images of the given product', async function ({page}) {
        await updateGallery(page, OLD_WEBP + listImage(9006), 9006, null);
        const result = await updateGallery(page, OLD_WEBP + listImage(9007), 9006, {medium: '/media/new.jpg'});

        expect(result.srcset).toMatch(/\/media\/old\.webp$/);
    });

    test('supports the x-on syntax and binding the same image twice', async function ({page}) {
        const html = OLD_WEBP + '<img src="/media/old.jpg" alt="" x-on:update-gallery-9008.window="updateImage">';
        const result = await updateGallery(page, html, 9008, {medium: '/media/new.jpg'}, 2);

        expect(result.srcset).toMatch(/\/media\/new\.jpg$/);
        expect(result.errors).toEqual([]);
    });

    test('is loaded on all Hyva pages', async function ({page}) {
        expect(await page.evaluate(() => typeof (window as any).yireoWebp2BindProductListImages)).toBe('function');

        await page.goto('/');
        expect(await page.evaluate(() => typeof (window as any).yireoWebp2BindProductListImages)).toBe('function');
    });
});

test.describe('WebP product list swatches without WebP support (Hyva)', function () {
    test('does not bind product list images', async function ({page, pageErrors}) {
        await configureHyvaWebp(page, {product: PRODUCT});
        await disableWebpSupport(page);
        await gotoProduct(page);
        await expectBodyClass(page, 'no-webp');

        expect(await page.evaluate(() => typeof (window as any).yireoWebp2BindProductListImages)).toBe('undefined');
        expect(pageErrors).toEqual([]);
    });
});

/**
 * Add a picture with the given HTML, bind it (bindCount times), dispatch "update-gallery-<productId>" on window
 * and return the resulting WebP srcset plus any errors thrown by event listeners
 */
async function updateGallery(
    page: Page,
    pictureHtml: string,
    productId: number,
    detail: unknown,
    bindCount = 1
): Promise<{srcset: string | null, errors: string[]}> {
    return page.evaluate(({html, productId, detail, bindCount}) => {
        const errors: string[] = [];
        const onError = (event: ErrorEvent) => errors.push(event.message);
        window.addEventListener('error', onError);

        const picture = document.createElement('picture');
        picture.innerHTML = html;
        document.body.appendChild(picture);

        for (let i = 0; i < bindCount; i++) {
            (window as any).yireoWebp2BindProductListImages(picture.parentElement);
        }
        window.dispatchEvent(new CustomEvent('update-gallery-' + productId, {detail}));

        window.removeEventListener('error', onError);
        const source = picture.querySelector('source[type="image/webp"]') as HTMLSourceElement | null;
        return {srcset: source ? source.srcset : null, errors};
    }, {html: pictureHtml, productId, detail, bindCount});
}
