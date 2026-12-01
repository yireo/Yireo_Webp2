import {Page, Response} from '@playwright/test';
import {
    test,
    expect,
    configureHyvaWebp,
    addProductToCart,
    expectBodyClass,
    PRODUCT,
    PRODUCT_URL,
} from '@yireo-webp2/webp';

/**
 * Issue #178: The inline scripts of the Hyva templates must be allowed by a strict Content Security Policy. They are
 * whitelisted by hash (etc/csp_whitelist.xml) instead of a nonce, so that pages served from the Full Page Cache keep
 * working.
 */

const SCRIPTS = {
    bodyClass: 'function hasWebP()',
    minicart: 'item.product_image.src = item.product_image.src_webp',
    productList: 'yireoWebp2BindProductListImages',
    gallery: 'yireoWebp2ReplaceImage',
};

const DEFAULT_SCRIPTS = [SCRIPTS.bodyClass, SCRIPTS.minicart, SCRIPTS.productList];

test.describe('WebP inline scripts with a strict CSP (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {
            product: PRODUCT,
            config: {'csp/policies/storefront/scripts/inline': 0},
        });
    });

    for (const [url, scripts] of [
        ['/', DEFAULT_SCRIPTS],
        [PRODUCT_URL, [...DEFAULT_SCRIPTS, SCRIPTS.gallery]],
        ['/checkout/cart/', DEFAULT_SCRIPTS],
    ] as [string, string[]][]) {
        test(`allows the inline scripts on ${url} via a hash`, async function ({page, pageErrors}) {
            const response = await page.goto(url);
            await expectScriptsAllowedByHash(page, response, scripts);
            await expectBodyClass(page, 'webp');
            expect(pageErrors).toEqual([]);
        });
    }
});

test.describe('WebP inline scripts in the checkout (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {product: PRODUCT});
    });

    test('runs the body class script under the enforced checkout CSP', async function ({page, pageErrors}) {
        await addProductToCart(page);
        const violations = collectInlineScriptViolations(page);

        const response = await page.goto('/checkout/');
        expect(response?.status(), 'Status of checkout page').toBe(200);
        test.skip(!new URL(page.url()).pathname.startsWith('/checkout'), 'Checkout redirects elsewhere: ' + page.url());

        const headers = await response!.allHeaders();
        expect(headers['content-security-policy'], 'Magento enforces the CSP on the checkout').toBeDefined();

        await expectScriptsAllowedByHash(page, response, [SCRIPTS.bodyClass]);
        await expectBodyClass(page, 'webp');
        expect(violations).toEqual([]);
        expect(pageErrors).toEqual([]);
    });
});

async function expectScriptsAllowedByHash(page: Page, response: Response | null, scripts: string[]) {
    expect(response, 'Response of ' + page.url()).not.toBeNull();
    const headers = await response!.allHeaders();
    const policy = headers['content-security-policy'] ?? headers['content-security-policy-report-only'] ?? '';
    const scriptSrc = getDirective(policy, 'script-src');
    expect(scriptSrc, 'script-src of ' + page.url()).not.toContain("'unsafe-inline'");

    for (const script of scripts) {
        const hashes = await page.locator('script').evaluateAll(
            (elements: HTMLScriptElement[], marker: string) => Promise.all(elements
                .filter(element => (element.textContent ?? '').includes(marker))
                .map(async element => {
                    const content = new TextEncoder().encode(element.textContent ?? '');
                    const digest = await crypto.subtle.digest('SHA-256', content);
                    return btoa(String.fromCharCode(...new Uint8Array(digest)));
                })),
            script
        );

        expect(hashes, `Inline scripts containing "${script}"`).toHaveLength(1);
        expect(scriptSrc, `Hash of the inline script containing "${script}"`).toContain(`'sha256-${hashes[0]}'`);
    }
}

function getDirective(policy: string, directive: string): string {
    return policy.split(';').map(part => part.trim()).find(part => part.startsWith(directive + ' ')) ?? '';
}

/**
 * Collect the inline scripts blocked by the CSP, like "Refused to execute inline script" in the console
 */
function collectInlineScriptViolations(page: Page): string[] {
    const violations: string[] = [];
    page.on('console', message => {
        if (message.type() === 'error' && message.text().includes('Refused to execute inline script')) {
            violations.push(message.text());
        }
    });

    return violations;
}
