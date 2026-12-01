import {Page} from '@playwright/test';
import {
    test,
    expect,
    configureHyvaWebp,
    disableWebpSupport,
    expectBodyClass,
    PRODUCT,
    gotoProduct,
} from '@yireo-webp2/webp';

/**
 * Hyva variant of webp-gallery-test.spec.ts: With Hyva, the gallery data is changed via the events
 * dispatched by the Hyva gallery and configurable options
 */

test.describe('WebP gallery (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
        await gotoProduct(page);
        expect(await page.evaluate(() => typeof (window as any).hasWebP)).toBe('function');
    });

    test('replaces gallery images with their WebP variants on "gallery-init"', async function ({page, pageErrors}) {
        const galleryData = await page.evaluate(() => {
            const detail = {
                images: [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg', thumb_webp: 'c.webp'}],
                initialImages: [{full: 'd.jpg', full_webp: 'd.webp', img: 'e.jpg', thumb: 'f.jpg'}],
            };
            document.dispatchEvent(new CustomEvent('gallery-init', {detail}));
            return detail;
        });

        expect(galleryData).toEqual({
            images: [{full: 'a.webp', img: 'b.webp', thumb: 'c.webp'}],
            initialImages: [{full: 'd.webp', img: 'e.jpg', thumb: 'f.jpg'}],
        });
        expect(pageErrors).toEqual([]);
    });

    test('replaces configurable images with their WebP variants on "configurable-options-init"', async function ({page, pageErrors}) {
        const optionConfig = await page.evaluate(() => {
            const detail = {
                images: {
                    '42': [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg'}],
                },
            };
            document.dispatchEvent(new CustomEvent('configurable-options-init', {detail}));
            return detail;
        });

        expect(optionConfig).toEqual({
            images: {
                '42': [{full: 'a.webp', img: 'b.webp', thumb: 'c.jpg'}],
            },
        });
        expect(pageErrors).toEqual([]);
    });

    test('updates the WebP source on "after-product-item-image-update"', async function ({page, pageErrors}) {
        const srcset = await page.evaluate(() => {
            const picture = document.createElement('picture');
            picture.innerHTML = '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.jpg" alt="">';
            document.body.appendChild(picture);

            const image = picture.querySelector('img')!;
            document.dispatchEvent(new CustomEvent('after-product-item-image-update', {detail: image}));
            return picture.querySelector('source')!.srcset;
        });

        expect(srcset).toMatch(/\/media\/new\.jpg$/);
        expect(pageErrors).toEqual([]);
    });

    test('does not guess a WebP URL on "after-product-item-image-update"', async function ({page}) {
        for (const imageUrl of ['/media/new.png', '/media/new.jpeg', '/media/new.jpg']) {
            const result = await updateProductItemImage(page, `<source type="image/webp" srcset="/media/old.webp"><img src="${imageUrl}" alt="">`);
            expect(result.errors, `Errors for ${imageUrl}`).toEqual([]);
            expect(result.srcset, `WebP source for ${imageUrl}`).toMatch(new RegExp(imageUrl.replace(/\./g, '\\.') + '$'));
        }
    });

    test('does not fail on "after-product-item-image-update" without a picture or WebP source', async function ({page, pageErrors}) {
        const withoutPicture = await page.evaluate(() => {
            const errors: string[] = [];
            const onError = (event: ErrorEvent) => errors.push(event.message);
            window.addEventListener('error', onError);

            const image = document.createElement('img');
            image.src = '/media/new.jpg';
            document.body.appendChild(image);
            document.dispatchEvent(new CustomEvent('after-product-item-image-update', {detail: image}));

            window.removeEventListener('error', onError);
            return errors;
        });
        expect(withoutPicture).toEqual([]);

        const withoutSource = await updateProductItemImage(page, '<img src="/media/new.jpg" alt="">');
        expect(withoutSource.errors).toEqual([]);
        expect(withoutSource.srcset).toBeNull();
        expect(pageErrors).toEqual([]);
    });

    test('only loads the gallery additions on product and category pages', async function ({page}) {
        expect(await page.evaluate('typeof yireoWebp2ReplaceImage')).toBe('function');

        await page.goto('/');
        expect(await page.evaluate('typeof yireoWebp2ReplaceImage')).toBe('undefined');
        expect(await page.evaluate(() => typeof (window as any).hasWebP)).toBe('function');
    });
});

test.describe('WebP gallery without WebP support (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
        await disableWebpSupport(page);
        await gotoProduct(page);
        await expectBodyClass(page, 'no-webp');
    });

    test('keeps gallery images on "gallery-init"', async function ({page, pageErrors}) {
        const galleryData = await page.evaluate(() => {
            const detail = {
                images: [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg', thumb_webp: 'c.webp'}],
                initialImages: [{full: 'd.jpg', full_webp: 'd.webp', img: 'e.jpg', thumb: 'f.jpg'}],
            };
            document.dispatchEvent(new CustomEvent('gallery-init', {detail}));
            return detail;
        });

        expect(galleryData).toEqual({
            images: [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', img_webp: 'b.webp', thumb: 'c.jpg', thumb_webp: 'c.webp'}],
            initialImages: [{full: 'd.jpg', full_webp: 'd.webp', img: 'e.jpg', thumb: 'f.jpg'}],
        });
        expect(pageErrors).toEqual([]);
    });

    test('keeps configurable images on "configurable-options-init"', async function ({page, pageErrors}) {
        const optionConfig = await page.evaluate(() => {
            const detail = {
                images: {
                    '42': [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', thumb: 'c.jpg'}],
                },
            };
            document.dispatchEvent(new CustomEvent('configurable-options-init', {detail}));
            return detail;
        });

        expect(optionConfig).toEqual({
            images: {
                '42': [{full: 'a.jpg', full_webp: 'a.webp', img: 'b.jpg', thumb: 'c.jpg'}],
            },
        });
        expect(pageErrors).toEqual([]);
    });

    test('keeps the WebP source on "after-product-item-image-update"', async function ({page}) {
        const result = await updateProductItemImage(page, '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.jpg" alt="">');

        expect(result.errors).toEqual([]);
        expect(result.srcset).toMatch(/\/media\/old\.webp$/);
    });
});

/**
 * Dispatch "after-product-item-image-update" for the image inside a new picture element, and return the
 * resulting WebP srcset plus any errors thrown by event listeners
 */
async function updateProductItemImage(page: Page, pictureHtml: string): Promise<{srcset: string | null, errors: string[]}> {
    return page.evaluate((html: string) => {
        const errors: string[] = [];
        const onError = (event: ErrorEvent) => errors.push(event.message);
        window.addEventListener('error', onError);

        const picture = document.createElement('picture');
        picture.innerHTML = html;
        document.body.appendChild(picture);

        const image = picture.querySelector('img')!;
        document.dispatchEvent(new CustomEvent('after-product-item-image-update', {detail: image}));

        window.removeEventListener('error', onError);
        const source = picture.querySelector('source[type="image/webp"]') as HTMLSourceElement | null;
        return {srcset: source ? source.srcset : null, errors};
    }, pictureHtml);
}
