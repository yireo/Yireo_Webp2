import {Page} from '@playwright/test';
import {test, expect, configureWebp, disableWebpSupport, expectBodyClass} from '@yireo-webp2/webp';

/**
 * Issue #62: clicking a swatch in a category listing only changed the img src, while the WebP <source> kept showing
 * the parent image. The real widget mage.SwatchRenderer is initialized on a product tile and its swatches are clicked,
 * so the full flow of Magento_Swatches (without ajax) is covered, without requiring a configurable product in the
 * catalog.
 */

const PARENT_SRCSET = '/media/parent.webp 1x, /media/parent-2x.webp 2x';

test.describe('WebP swatches in a product listing (Luma)', function () {
    test.beforeEach(async function ({page}) {
        await configureWebp(page);
    });

    test('shows the WebP image of each clicked swatch and restores the parent image', async function ({page, pageErrors}) {
        await page.goto('/');
        await expectBodyClass(page, 'webp');
        await initSwatchTile(page);

        await clickSwatch(page, 'Red');
        expect(await getTileImage(page)).toEqual({src: '/media/red.webp', srcset: '/media/red.webp'});

        await clickSwatch(page, 'Blue');
        expect(await getTileImage(page)).toEqual({src: '/media/blue.webp', srcset: '/media/blue.webp'});

        await clickSwatch(page, 'Blue');
        expect(await getTileImage(page)).toEqual({src: '/media/parent.webp', srcset: PARENT_SRCSET});

        expect(pageErrors).toEqual([]);
    });

    test('shows the original image of each clicked swatch when the browser lacks WebP support', async function ({page, pageErrors}) {
        await disableWebpSupport(page);
        await page.goto('/');
        await expectBodyClass(page, 'no-webp');
        await initSwatchTile(page);

        await clickSwatch(page, 'Red');
        expect(await getTileImage(page)).toEqual({src: '/media/red.jpg', srcset: undefined});

        await clickSwatch(page, 'Red');
        expect(await getTileImage(page)).toEqual({src: '/media/parent.jpg', srcset: undefined});

        expect(pageErrors).toEqual([]);
    });
});

/**
 * Add a product tile, like in a category listing, and initialize the swatch renderer on it
 */
async function initSwatchTile(page: Page) {
    await page.evaluate((parentSrcset: string) => new Promise<void>(resolve => {
        const fixture = document.createElement('ol');
        fixture.innerHTML = `
            <li class="product-item">
                <div class="product-item-info" id="webp-swatch-tile">
                    <picture>
                        <source type="image/webp" srcset="${parentSrcset}">
                        <img class="product-image-photo" src="/media/parent.jpg" alt="">
                    </picture>
                    <div class="product-item-details">
                        <div class="price-box price-final_price" data-product-id="10"></div>
                        <div class="swatch-opt-10"></div>
                        <form data-role="tocart-form"></form>
                    </div>
                </div>
            </li>`;
        document.body.appendChild(fixture);

        (window as any).require(['jquery', 'Magento_Swatches/js/swatch-renderer'], ($: any) => {
            const price = {amount: 10};
            const optionPrice = {oldPrice: price, basePrice: price, finalPrice: price, tierPrices: []};

            $('.swatch-opt-10').SwatchRenderer({
                selectorProduct: '.product-item-details',
                onlySwatches: true,
                enableControlLabel: false,
                showTooltip: 0,
                jsonConfig: {
                    attributes: {
                        93: {
                            id: '93',
                            code: 'color',
                            label: 'Color',
                            position: '0',
                            options: [
                                {id: '1', label: 'Red', products: ['11']},
                                {id: '2', label: 'Blue', products: ['12']},
                            ],
                        },
                    },
                    index: {11: {93: '1'}, 12: {93: '2'}},
                    images: {
                        11: [{img: '/media/red.jpg', img_webp: '/media/red.webp', position: '1', isMain: true}],
                        12: [{img: '/media/blue.jpg', img_webp: '/media/blue.webp', position: '1', isMain: true}],
                    },
                    optionPrices: {11: optionPrice, 12: optionPrice},
                    sku: {11: 'webp-swatch-red', 12: 'webp-swatch-blue'},
                    channel: 'website',
                    salesChannelCode: 'base',
                    prices: optionPrice,
                    productId: '10',
                    chooseText: 'Choose an Option...',
                },
                jsonSwatchConfig: {
                    93: {
                        1: {type: '1', value: '#ff0000', label: 'Red'},
                        2: {type: '1', value: '#0000ff', label: 'Blue'},
                        additional_data: JSON.stringify({update_product_preview_image: '1'}),
                    },
                },
            });

            resolve();
        });
    }), PARENT_SRCSET);
}

async function clickSwatch(page: Page, label: string) {
    await page.locator(`#webp-swatch-tile .swatch-option[data-option-label="${label}"]`).click();
}

async function getTileImage(page: Page) {
    return page.evaluate(() => ({
        src: document.querySelector('#webp-swatch-tile .product-image-photo')?.getAttribute('src'),
        srcset: document.querySelector('#webp-swatch-tile source')?.getAttribute('srcset') ?? undefined,
    }));
}
