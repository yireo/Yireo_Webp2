import {randomUUID} from 'node:crypto';
import {Response} from '@playwright/test';
import {configureWebp, disableWebpSupport, expect, test} from '@yireo-webp2/webp';

for (const supported of [true, false]) {
    const mime = supported ? 'image/webp' : 'image/jpeg';
    test(`Hyva selects ${mime} for the active slide on the first visit`, async ({page, pageErrors}) => {
        test.slow();
        const sku = `gallery183-${randomUUID().slice(0, 8)}`;
        const password = randomUUID() + 'Aa1!';
        const theme = 'Hyva/default';
        try {
            await configureWebp(page, {theme});
        } catch (error) {
            test.skip(error instanceof Error && error.message === `Configure theme error: Theme "${theme}" not found`,
                `Stock theme "${theme}" is not installed`);
            throw error;
        }
        const responses = new Map<string, Response>();
        let token = '';
        try {
            await configureWebp(page, {
                theme,
                config: {'yireo_webp2/settings/skip_larger_webp': 0},
                product: {sku, name: sku},
                adminUser: {username: sku, password, email: `${sku}@example.com`, resources: ['Magento_Catalog::catalog', 'Magento_Catalog::products']},
            });
            const login = await page.request.post('/rest/V1/integration/admin/token', {data: {username: sku, password}});
            expect(login.status()).toBe(200);
            token = await login.json();
            const jpeg = await page.evaluate(() => {
                const canvas = document.createElement('canvas');
                canvas.width = canvas.height = 64;
                canvas.getContext('2d')!.fillRect(0, 0, 64, 64);
                return canvas.toDataURL('image/jpeg').split(',')[1];
            });
            const media = await page.request.post(`/rest/V1/products/${sku}/media`, {
                headers: {Authorization: `Bearer ${token}`},
                data: {entry: {
                    media_type: 'image', label: sku, position: 1, disabled: false,
                    types: ['image', 'small_image', 'thumbnail'],
                    content: {base64_encoded_data: jpeg, type: 'image/jpeg', name: `${sku}.jpg`},
                }},
            });
            expect(media.ok(), `Upload gallery JPEG (${media.status()})`).toBe(true);
            if (!supported) await disableWebpSupport(page);
            page.on('response', response => {
                if (response.request().resourceType() === 'image') responses.set(response.url(), response);
            });
            expect((await page.goto(`/${sku}.html`))?.status()).toBe(200);
            const slide = page.locator('#gallery-main').getByRole('img', {name: sku, exact: true});
            await expect(slide).toBeVisible();
            const selectedUrl = await slide.evaluate(async (img: HTMLImageElement) => {
                await img.decode();
                return img.currentSrc;
            });
            expect([`${sku}.jpg`, `${sku}.webp`, `${sku}.jpg.webp`]).toContain(
                new URL(selectedUrl).pathname.split('/').pop()
            );
            const response = responses.get(selectedUrl);
            expect(response?.status(), selectedUrl).toBe(200);
            expect(response?.headers()['content-type'], selectedUrl).toContain(mime);
            expect(pageErrors).toEqual([]);
        } finally {
            try {
                if (token) {
                    const deleted = await page.request.delete(`/rest/V1/products/${sku}`, {
                        headers: {Authorization: `Bearer ${token}`},
                    });
                    expect.soft(deleted.ok(), 'Delete fixture product').toBe(true);
                }
            } finally {
                await configureWebp(page, {theme, adminUser: {username: sku, delete: true},
                    config: {'yireo_webp2/settings/skip_larger_webp': 1}});
            }
        }
    });
}
