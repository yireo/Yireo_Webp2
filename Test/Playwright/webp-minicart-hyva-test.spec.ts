import {Page} from '@playwright/test';
import {
    test,
    expect,
    configureHyvaWebp,
    disableWebpSupport,
    expectBodyClass,
    addProductToCart,
    getCartSectionImages,
    gotoProduct,
    PRODUCT,
} from '@yireo-webp2/webp';

/**
 * Hyva variant of webp-minicart-test.spec.ts: The Hyva cart drawer reads the "cart" section from the
 * "private-content-loaded" event, in which the WebP image is swapped in (issue #124)
 */

test.describe('WebP minicart (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
    });

    test('replaces item images with their WebP variants on "private-content-loaded"', async function ({page}) {
        await gotoProduct(page);

        expect(await dispatchPrivateContentLoaded(page)).toEqual({
            items: [
                {item_id: 1, product_image: {src: '/media/a.webp', src_webp: '/media/a.webp'}},
                {item_id: 2, product_image: {src: '/media/b.jpg'}},
            ],
        });
    });

    test('ignores "private-content-loaded" events without a cart', async function ({page, pageErrors}) {
        await gotoProduct(page);

        await page.evaluate(() => {
            window.dispatchEvent(new CustomEvent('private-content-loaded', {detail: {data: {}}}));
        });
        expect(pageErrors).toEqual([]);
    });

    test('only renders the minicart script once', async function ({page}) {
        const response = await page.request.get('/');
        const html = await response.text();
        expect(html.match(/item\.product_image\.src = item\.product_image\.src_webp/g)?.length).toBe(1);
    });

    test('shows the WebP image in the cart drawer', async function ({page, pageErrors}) {
        await addProductToCart(page);

        const cartImages = await getCartSectionImages(page);
        expect(cartImages.length).toBeGreaterThan(0);
        test.skip(!cartImages[0].src_webp, 'No WebP image could be generated for the minicart image');
        expect(cartImages[0].src_webp).toMatch(/\.webp$/);

        await expect(await openCartDrawerImage(page)).toHaveAttribute('src', cartImages[0].src_webp);
        expect(pageErrors).toEqual([]);
    });
});

test.describe('WebP minicart without WebP support (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
        await disableWebpSupport(page);
    });

    test('keeps item images on "private-content-loaded"', async function ({page}) {
        await gotoProduct(page);
        await expectBodyClass(page, 'no-webp');

        expect(await dispatchPrivateContentLoaded(page)).toEqual({
            items: [
                {item_id: 1, product_image: {src: '/media/a.jpg', src_webp: '/media/a.webp'}},
                {item_id: 2, product_image: {src: '/media/b.jpg'}},
            ],
        });
    });

    test('shows the original image in the cart drawer', async function ({page, pageErrors}) {
        await addProductToCart(page);

        const cartImages = await getCartSectionImages(page);
        expect(cartImages.length).toBeGreaterThan(0);

        await expect(await openCartDrawerImage(page)).toHaveAttribute('src', cartImages[0].src);
        expect(pageErrors).toEqual([]);
    });
});

async function openCartDrawerImage(page: Page) {
    await page.evaluate(() => window.dispatchEvent(new CustomEvent('toggle-cart', {detail: {isOpen: true}})));
    const image = page.locator('#cart-drawer li img').first();
    await expect(image).toBeVisible();
    return image;
}

async function dispatchPrivateContentLoaded(page: Page) {
    return page.evaluate(() => {
        const cart = {
            items: [
                {item_id: 1, product_image: {src: '/media/a.jpg', src_webp: '/media/a.webp'}},
                {item_id: 2, product_image: {src: '/media/b.jpg'}},
            ],
        };
        window.dispatchEvent(new CustomEvent('private-content-loaded', {detail: {data: {cart}}}));
        return cart;
    });
}
