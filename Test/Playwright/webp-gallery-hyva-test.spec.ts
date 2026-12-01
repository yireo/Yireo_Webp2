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

        expect(srcset).toMatch(/\/media\/new\.webp$/);
        expect(pageErrors).toEqual([]);
    });

    test('rewrites PNG and JPEG images to WebP on "after-product-item-image-update"', async function ({page}) {
        for (const imageUrl of ['/media/new.png', '/media/new.jpeg', '/media/new.jpg']) {
            const result = await updateProductItemImage(page, `<source type="image/webp" srcset="/media/old.webp"><img src="${imageUrl}" alt="">`);
            expect(result.errors, `Errors for ${imageUrl}`).toEqual([]);
            expect(result.srcset, `WebP source for ${imageUrl}`).toMatch(/\/media\/new\.webp$/);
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

    test('updates the WebP source with medium_webp on "yireo-nextgenimages-product-item-image-update"', async function ({page, pageErrors}) {
        const result = await updateProductItemImageWithData(page, '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.jpg" alt="">', {medium: '/media/new.jpg', medium_webp: '/media/webp/new.webp?v=1'});

        expect(result.errors).toEqual([]);
        expect(result.srcset).toMatch(/\/media\/webp\/new\.webp\?v=1$/);
        expect(pageErrors).toEqual([]);
    });

    test('removes the WebP source without medium_webp on "yireo-nextgenimages-product-item-image-update"', async function ({page}) {
        const result = await updateProductItemImageWithData(page, '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.gif" alt="">', {medium: '/media/new.gif'});

        expect(result.errors).toEqual([]);
        expect(result.srcset).toBeNull();
    });

    test('adds a WebP source before the image on "yireo-nextgenimages-product-item-image-update"', async function ({page}) {
        const result = await updateProductItemImageWithData(page, '<source type="image/avif" srcset="/media/old.avif"><img src="/media/new.jpg" alt="">', {medium: '/media/new.jpg', medium_webp: '/media/new.webp'});

        expect(result.errors).toEqual([]);
        expect(result.srcset).toMatch(/\/media\/new\.webp$/);
        expect(result.children).toEqual(['SOURCE:image/avif', 'SOURCE:image/webp', 'IMG:']);
    });

    test('ignores "after-product-item-image-update" once image data has been received', async function ({page}) {
        const srcset = await page.evaluate(() => {
            const picture = document.createElement('picture');
            picture.innerHTML = '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.jpg" alt="">';
            document.body.appendChild(picture);

            const element = picture.querySelector('img')!;
            const image = {medium: '/media/new.jpg', medium_webp: '/media/cache/new.webp'};
            document.dispatchEvent(new CustomEvent('yireo-nextgenimages-product-item-image-update', {detail: {element, image}}));
            document.dispatchEvent(new CustomEvent('after-product-item-image-update', {detail: element}));
            return picture.querySelector('source')!.srcset;
        });

        expect(srcset).toMatch(/\/media\/cache\/new\.webp$/);
    });

    test('ignores invalid event details', async function ({page, pageErrors}) {
        await page.evaluate(() => {
            document.dispatchEvent(new CustomEvent('yireo-nextgenimages-product-item-image-update', {detail: null}));
            document.dispatchEvent(new CustomEvent('yireo-nextgenimages-product-item-image-update', {detail: {element: null, image: {}}}));
            document.dispatchEvent(new CustomEvent('after-product-item-image-update', {detail: {element: null}}));
        });

        expect(pageErrors).toEqual([]);
    });

    test('loads the gallery additions on all Hyva pages', async function ({page}) {
        expect(await page.evaluate('typeof yireoWebp2ReplaceImage')).toBe('function');

        for (const url of ['/', '/catalogsearch/result/?q=webp']) {
            await page.goto(url);
            expect(await page.evaluate('typeof yireoWebp2ReplaceImage'), url).toBe('function');
            expect(await page.evaluate(() => typeof (window as any).hasWebP), url).toBe('function');
        }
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

    test('keeps the WebP source on "yireo-nextgenimages-product-item-image-update"', async function ({page}) {
        const result = await updateProductItemImageWithData(page, '<source type="image/webp" srcset="/media/old.webp"><img src="/media/new.jpg" alt="">', {medium: '/media/new.jpg', medium_webp: '/media/new.webp'});

        expect(result.errors).toEqual([]);
        expect(result.srcset).toMatch(/\/media\/old\.webp$/);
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

/**
 * Dispatch "yireo-nextgenimages-product-item-image-update" for the image inside a new picture element, and return
 * the resulting WebP srcset, the picture children plus any errors thrown by event listeners
 */
async function updateProductItemImageWithData(page: Page, pictureHtml: string, image: object): Promise<{srcset: string | null, children: string[], errors: string[]}> {
    return page.evaluate(([html, image]: [string, object]) => {
        const errors: string[] = [];
        const onError = (event: ErrorEvent) => errors.push(event.message);
        window.addEventListener('error', onError);

        const picture = document.createElement('picture');
        picture.innerHTML = html;
        document.body.appendChild(picture);

        const element = picture.querySelector('img')!;
        document.dispatchEvent(new CustomEvent('yireo-nextgenimages-product-item-image-update', {detail: {element, image}}));

        window.removeEventListener('error', onError);
        const source = picture.querySelector('source[type="image/webp"]') as HTMLSourceElement | null;
        const children = Array.from(picture.children).map(child => child.tagName + ':' + (child.getAttribute('type') || ''));
        return {srcset: source ? source.srcset : null, children, errors};
    }, [pictureHtml, image] as [string, object]);
}
