import {Page} from '@playwright/test';
import {
    test,
    expect,
    configureWebp,
    disableWebpSupport,
    expectBodyClass,
    addProductToCart,
    getCartSectionImages,
    gotoProduct,
    PRODUCT,
} from '@yireo-webp2/webp';

/**
 * The Luma minicart is rendered by KnockoutJS from the "cart" customer data section, so the HTML replacement
 * never sees its images (issue #124). Yireo_NextGenImages adds "product_image.src_webp" to that section and the
 * minicart mixin swaps it in when the browser supports WebP.
 */

test.describe('WebP minicart (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureWebp(page, {product: PRODUCT});
    });

    test('registers the minicart mixin', async function ({page, pageErrors}) {
        await gotoProduct(page);

        const mixins = await page.evaluate(() => (window as any).require.s.contexts._.config.config.mixins);
        expect(mixins['Magento_Checkout/js/view/minicart']).toHaveProperty(['Yireo_Webp2/js/minicart-mixin'], true);
        expect(pageErrors).toEqual([]);
    });

    test('replaces item images with their WebP variants without changing the original data', async function ({page, pageErrors}) {
        await gotoProduct(page);

        const result = await callMinicartMixin(page);

        expect(result.passedCart).toEqual({
            summary_count: 2,
            items: [
                {item_id: 1, product_image: {src: '/media/a.webp', src_webp: '/media/a.webp', alt: 'A'}},
                {item_id: 2, product_image: {src: '/media/b.jpg', alt: 'B'}},
                {item_id: 3},
                null,
            ],
        });
        expect(result.originalCart.items[0].product_image.src).toBe('/media/a.jpg');
        expect(result.sameObject).toBe(false);
        expect(pageErrors).toEqual([]);
    });

    test('keeps item images when the browser lacks WebP support', async function ({page, pageErrors}) {
        await disableWebpSupport(page);
        await gotoProduct(page);
        await expectBodyClass(page, 'no-webp');

        const result = await callMinicartMixin(page);

        expect(result.sameObject).toBe(true);
        expect(result.originalCart.items[0].product_image.src).toBe('/media/a.jpg');
        expect(pageErrors).toEqual([]);
    });

    test('ignores carts without items', async function ({page}) {
        await gotoProduct(page);

        const results = await page.evaluate(() => new Promise(resolve => {
            (window as any).require(['Yireo_Webp2/js/minicart-mixin'], (minicartMixin: any) => {
                const mixin = minicartMixin({extend: (object: any) => object});
                resolve([undefined, null, {}, {items: 'foo'}].map(cart => mixin._replaceItemImagesWithWebp(cart)));
            });
        }));

        expect(results).toEqual([undefined, null, {}, {items: 'foo'}]);
    });

    test('shows the WebP image in the minicart', async function ({page, pageErrors}) {
        await addProductToCart(page);

        const cartImages = await getCartSectionImages(page);
        expect(cartImages.length).toBeGreaterThan(0);
        expect(cartImages[0].src).toMatch(/\.(jpg|jpeg|png)$/);
        test.skip(!cartImages[0].src_webp, 'No WebP image could be generated for the minicart image');
        expect(cartImages[0].src_webp).toMatch(/\.webp$/);

        const response = await page.request.get(cartImages[0].src_webp);
        expect(response.status()).toBe(200);
        expect(response.headers()['content-type']).toContain('image/webp');

        await expect(await openMinicartImage(page)).toHaveAttribute('src', cartImages[0].src_webp);
        expect(pageErrors).toEqual([]);
    });

    test('shows the original image in the minicart when the browser lacks WebP support', async function ({page, pageErrors}) {
        await disableWebpSupport(page);
        await addProductToCart(page);

        const cartImages = await getCartSectionImages(page);
        expect(cartImages.length).toBeGreaterThan(0);

        await expect(await openMinicartImage(page)).toHaveAttribute('src', cartImages[0].src);
        expect(pageErrors).toEqual([]);
    });
});

test.describe('WebP minicart with module disabled (Luma)', function () {
    test('does not add WebP images to the cart section', async function ({page}) {
        await configureWebp(page, {
            product: PRODUCT,
            config: {'yireo_nextgenimages/settings/enabled': 0},
        });
        await addProductToCart(page);

        const cartImages = await getCartSectionImages(page);
        expect(cartImages.length).toBeGreaterThan(0);
        expect(cartImages[0]).not.toHaveProperty('src_webp');

        await expect(await openMinicartImage(page)).toHaveAttribute('src', cartImages[0].src);
    });
});

async function openMinicartImage(page: Page) {
    await page.locator('.minicart-wrapper .action.showcart').click();
    const image = page.locator('#mini-cart .product-image-photo').first();
    await expect(image).toBeVisible();
    return image;
}

/**
 * Call the update() method of the minicart mixin with a stubbed parent, so no real minicart is needed
 */
async function callMinicartMixin(page: Page) {
    return page.evaluate(() => new Promise<any>(resolve => {
        (window as any).require(['Yireo_Webp2/js/minicart-mixin'], (minicartMixin: any) => {
            const mixin = minicartMixin({extend: (object: any) => object});
            const originalCart = {
                summary_count: 2,
                items: [
                    {item_id: 1, product_image: {src: '/media/a.jpg', src_webp: '/media/a.webp', alt: 'A'}},
                    {item_id: 2, product_image: {src: '/media/b.jpg', alt: 'B'}},
                    {item_id: 3},
                    null,
                ],
            };
            let passedCart: any = null;
            const minicart = {
                ...mixin,
                _super: (cart: any) => {
                    passedCart = cart;
                },
            };
            minicart.update(originalCart);
            resolve({originalCart, passedCart, sameObject: passedCart === originalCart});
        });
    }));
}
