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

    test('replaces the Hyva 1.5 "initImages" with their WebP variants on "gallery-init"', async function ({page, pageErrors}) {
        const galleryData = await page.evaluate(() => {
            const detail = {
                initImages: [{full: 'a.png', full_webp: 'a.webp', img: 'b.png', img_webp: 'b.webp', thumb: 'c.png'}],
                newImages: [],
                maxDisplay: 4,
            };
            document.dispatchEvent(new CustomEvent('gallery-init', {detail}));
            return detail;
        });

        expect(galleryData).toEqual({
            initImages: [{full: 'a.webp', img: 'b.webp', thumb: 'c.png'}],
            newImages: [],
            maxDisplay: 4,
        });
        expect(pageErrors).toEqual([]);
    });

    test('does not fail on "gallery-init" without gallery data', async function ({page, pageErrors}) {
        const errors = await page.evaluate(() => {
            const errors: string[] = [];
            const onError = (event: ErrorEvent) => errors.push(event.message);
            window.addEventListener('error', onError);
            document.dispatchEvent(new CustomEvent('gallery-init'));
            document.dispatchEvent(new CustomEvent('gallery-init', {detail: {images: 'invalid'}}));
            window.removeEventListener('error', onError);
            return errors;
        });

        expect(errors).toEqual([]);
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

    test('does not register gallery handlers again when the script is reinserted', async function ({page, pageErrors}) {
        const registrations = await page.evaluate(() => {
            const script = Array.from(document.scripts).find(script => script.textContent?.includes('yireoWebp2ReplaceImage'));
            if (!script) {
                throw new Error('WebP gallery script not found');
            }

            const addEventListener = document.addEventListener;
            const registrations: string[] = [];
            document.addEventListener = new Proxy(addEventListener, {
                apply(target, receiver, args) {
                    registrations.push(args[0]);
                    return Reflect.apply(target, receiver, args);
                },
            });

            try {
                const duplicate = document.createElement('script');
                duplicate.textContent = script.textContent;
                document.head.appendChild(duplicate);
                duplicate.remove();
            } finally {
                document.addEventListener = addEventListener;
            }
            return registrations;
        });

        expect(pageErrors).toEqual([]);
        expect(registrations).toEqual([]);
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
 * Issue #183: The Hyva gallery renders its images via Alpine.js bindings like :src="image.img", which the server-side
 * HTML replacer can not convert. Instead, the gallery data must contain WebP URLs before Alpine.js renders it.
 * Requires a product with a gallery image (Loki sample data), because the configure endpoint creates products
 * without images.
 */
const GALLERY_PRODUCT_URL = '/loki-sample-rocket-blaster.html';

test.describe('WebP gallery on a real product page (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page);
    });

    test('uses WebP images in the Alpine.js gallery data', async function ({page, pageErrors}) {
        await gotoGalleryProduct(page);
        await expectBodyClass(page, 'webp');

        const images = await getGalleryImages(page);
        expect(images.length).toBeGreaterThan(0);
        for (const image of images) {
            expect(image.img, 'Gallery image').toMatch(/\.webp$/);
            expect(image.full, 'Fullscreen image').toMatch(/\.webp$/);
            expect(image.thumb, 'Thumbnail image').toMatch(/\.webp$/);
            expect(image).not.toHaveProperty('img_webp');
        }

        expect(pageErrors).toEqual([]);
    });

    test('loads the main gallery image as WebP', async function ({page, pageErrors}) {
        await gotoGalleryProduct(page);

        const mainImage = page.locator('#gallery-main img').first();
        await expect(mainImage).toBeVisible();
        await expect.poll(
            () => mainImage.evaluate((element: HTMLImageElement) => element.complete ? element.currentSrc : ''),
            {message: 'Browser picks the WebP image for the main gallery image'}
        ).toMatch(/\.webp$/);

        const webpUrl = await mainImage.evaluate((element: HTMLImageElement) => element.currentSrc);
        const response = await page.request.get(webpUrl);
        expect(response.status(), `Status of ${webpUrl}`).toBe(200);
        expect(response.headers()['content-type']).toContain('image/webp');
        expect(pageErrors).toEqual([]);
    });
});

test.describe('WebP gallery on a real product page without WebP support (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page);
        await disableWebpSupport(page);
    });

    test('keeps the original images in the Alpine.js gallery data', async function ({page, pageErrors}) {
        await gotoGalleryProduct(page);
        await expectBodyClass(page, 'no-webp');

        const images = await getGalleryImages(page);
        expect(images.length).toBeGreaterThan(0);
        for (const image of images) {
            expect(image.img, 'Gallery image').toMatch(/\.(png|jpe?g)$/);
            expect(image.img_webp, 'WebP variant of gallery image').toMatch(/\.webp$/);
        }

        expect(pageErrors).toEqual([]);
    });
});

/**
 * Open the product page with gallery images. On the first visit, the resized product images might not exist yet,
 * so no WebP images can be generated for them. So all product images are requested once and the page is opened
 * again. A unique parameter bypasses the Full Page Cache. When the image files are missing on disk (while the database
 * still refers to them), Magento serves a placeholder instead and the test is skipped.
 */
async function gotoGalleryProduct(page: Page) {
    const url = (): string => GALLERY_PRODUCT_URL + '?nocache=' + Date.now() + Math.random();

    const response = await page.goto(url());
    test.skip(response?.status() !== 200, 'Product with gallery images not found (Loki sample data is not installed)');

    const html = (await page.content()).replace(/\\\//g, '/');
    const imageUrls = new Set(html.match(/https?:\/\/[^"'\s]+\/media\/catalog\/product\/[^"'\s]+\.(?:png|jpe?g)/g) ?? []);
    for (const imageUrl of imageUrls) {
        const imageResponse = await page.request.get(imageUrl);
        const expectedType = imageUrl.endsWith('.png') ? 'image/png' : 'image/jpeg';
        test.skip(
            !(imageResponse.headers()['content-type'] ?? '').includes(expectedType),
            `Image ${imageUrl} is missing on disk, so a placeholder is served`
        );
    }

    await page.goto(url());
    await expect(page.locator('#gallery')).toBeAttached();
}

/**
 * Return the initial images of the Alpine.js gallery component (initImages since Hyva 1.5, images before)
 */
async function getGalleryImages(page: Page): Promise<Record<string, string>[]> {
    await page.waitForFunction(() => {
        const gallery = document.querySelector('#gallery');
        return gallery && (window as any).Alpine && (window as any).Alpine.$data(gallery);
    });

    return page.evaluate(() => {
        const data = (window as any).Alpine.$data(document.querySelector('#gallery'));
        return JSON.parse(JSON.stringify(data.initImages ?? data.images ?? []));
    });
}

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
