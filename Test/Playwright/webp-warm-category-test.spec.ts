import {randomUUID} from 'node:crypto';
import {Page} from '@playwright/test';
import {configureWebp, expect, test} from '@yireo-webp2/webp';

const colors = {red: [224, 32, 32], blue: [32, 32, 224]};

async function jpeg(page: Page, rgb: number[]) {
    return page.evaluate(rgb => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 64;
        const ctx = canvas.getContext('2d')!;
        ctx.fillStyle = `rgb(${rgb.join(',')})`;
        ctx.fillRect(0, 0, 64, 64);
        return canvas.toDataURL('image/jpeg').split(',')[1];
    }, rgb);
}

async function inspectCategory(page: Page, categoryId: number, prefix: string) {
    const response = await page.goto(`/catalog/category/view/id/${categoryId}/`);
    expect(response?.status()).toBe(200);
    const urls = [];
    for (const [color, rgb] of Object.entries(colors)) {
        const name = `${prefix}-${color}`;
        const image = page.locator('.products.list .product-item').filter({
            has: page.getByRole('link', {name, exact: true}),
        }).locator('img.product-image-photo');
        await expect(image).toHaveCount(1);
        await image.scrollIntoViewIfNeeded();
        const selected = await image.evaluate(async (img: HTMLImageElement) => {
            await img.decode();
            const canvas = document.createElement('canvas');
            canvas.width = canvas.height = 1;
            const ctx = canvas.getContext('2d')!;
            ctx.drawImage(img, Math.floor(img.naturalWidth / 2), Math.floor(img.naturalHeight / 2), 1, 1, 0, 0, 1, 1);
            return {url: img.currentSrc, pixel: Array.from(ctx.getImageData(0, 0, 1, 1).data)};
        });
        const pathname = new URL(selected.url).pathname;
        expect(pathname).toMatch(new RegExp(`/${name}(?:_\\d+)?\\.jpg(?:\\.webp)?$`));
        const asset = await page.request.get(selected.url);
        expect(asset.status()).toBe(200);
        expect(asset.headers()['content-type']).toContain(pathname.endsWith('.webp') ? 'image/webp' : 'image/jpeg');
        rgb.forEach((value, i) => expect(Math.abs(selected.pixel[i] - value), name).toBeLessThan(20));
        urls.push(selected.url);
    }
    return urls;
}

test('each category tile retains its own decoded image on a warm visit', async ({page}) => {
    test.slow();
    const prefix = 'webp159-' + randomUUID().slice(0, 8);
    const password = randomUUID() + 'Aa1!';
    await configureWebp(page, {adminUser: {
        username: prefix, password, email: `${prefix}@example.com`,
        resources: ['Magento_Catalog::catalog', 'Magento_Catalog::products', 'Magento_Catalog::categories'],
    }});

    let token = '';
    async function api(method: string, path: string, data?: object) {
        const response = await page.request.fetch('/rest/V1/' + path, {
            method, data, headers: token ? {Authorization: 'Bearer ' + token} : {},
        });
        if (!response.ok()) {
            const body = await response.json().catch(() => null);
            const resource = body?.parameters?.resources;
            const detail = typeof resource === 'string' && /^Magento_Catalog::[a-z_]+$/.test(resource)
                ? ` (required ACL: ${resource})` : '';
            throw new Error(`${method} ${path}: ${response.status()}${detail}`);
        }
        return response.json();
    }

    let categoryId: number | undefined;
    const skus: string[] = [];
    try {
        token = await api('POST', 'integration/admin/token', {username: prefix, password});
        const root = await api('GET', 'categories?depth=0');
        const category = await api('POST', 'categories', {category: {
            name: prefix, parent_id: root.id, is_active: true, include_in_menu: false,
        }});
        categoryId = Number(category.id);
        for (const [color, rgb] of Object.entries(colors)) {
            const sku = `${prefix}-${color}`;
            await configureWebp(page, {product: {sku, name: sku, category_ids: categoryId}});
            skus.push(sku);
            await api('POST', `products/${sku}/media`, {entry: {
                media_type: 'image', label: sku, position: 1, disabled: false,
                types: ['image', 'small_image', 'thumbnail'],
                content: {base64_encoded_data: await jpeg(page, rgb), type: 'image/jpeg', name: `${sku}.jpg`},
            }});
        }

        const first = await inspectCategory(page, categoryId, prefix);
        expect(await inspectCategory(page, categoryId, prefix)).toEqual(first);
    } finally {
        try {
            for (const sku of skus) await api('DELETE', 'products/' + sku);
            if (categoryId) await api('DELETE', 'categories/' + categoryId);
        } finally {
            await configureWebp(page, {adminUser: {username: prefix, delete: true}});
        }
    }
});
