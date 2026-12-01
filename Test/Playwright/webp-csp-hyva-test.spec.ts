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
 * Issue #178: The inline scripts of the Hyva templates must be allowed by a strict Content Security Policy
 */

const SCRIPTS = {
    bodyClass: 'function hasWebP()',
    minicart: 'item.product_image.src = item.product_image.src_webp',
    gallery: 'yireoWebp2ReplaceImage',
};

test.describe('WebP inline scripts with a strict CSP (Hyva)', function () {
    test.beforeEach(async function ({page}) {
        await configureHyvaWebp(page, {
            product: PRODUCT,
            config: {'csp/policies/storefront/scripts/inline': 0},
        });
    });

    for (const [url, scripts] of [
        ['/', [SCRIPTS.bodyClass, SCRIPTS.minicart]],
        [PRODUCT_URL, [SCRIPTS.bodyClass, SCRIPTS.minicart, SCRIPTS.gallery]],
        ['/checkout/cart/', [SCRIPTS.bodyClass, SCRIPTS.minicart]],
    ] as [string, string[]][]) {
        test(`allows the inline scripts on ${url} via a nonce`, async function ({page, pageErrors}) {
            const response = await page.goto(url);
            await expectScriptsAllowedByNonce(page, response, scripts);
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

        const policy = (await response!.allHeaders())['content-security-policy'] ?? '';
        expect(policy, 'Magento enforces a strict CSP on the checkout').toMatch(/script-src [^;]*'nonce-/);
        expect(getDirective(policy, 'script-src')).not.toContain("'unsafe-inline'");

        await expectScriptsAllowedByNonce(page, response, [SCRIPTS.bodyClass]);
        await expectBodyClass(page, 'webp');
        expect(violations).toEqual([]);
        expect(pageErrors).toEqual([]);
    });
});

async function expectScriptsAllowedByNonce(page: Page, response: Response | null, scripts: string[]) {
    expect(response, 'Response of ' + page.url()).not.toBeNull();
    const headers = await response!.allHeaders();
    const policy = headers['content-security-policy'] ?? headers['content-security-policy-report-only'] ?? '';
    const scriptSrc = getDirective(policy, 'script-src');
    expect(scriptSrc, 'script-src of ' + page.url()).not.toContain("'unsafe-inline'");

    const allowedNonces = [...scriptSrc.matchAll(/'nonce-([^']+)'/g)].map(match => match[1]);
    expect(allowedNonces.length, 'Nonces in script-src of ' + page.url()).toBeGreaterThan(0);

    for (const script of scripts) {
        const nonces = await page.locator('script').evaluateAll(
            (elements: HTMLScriptElement[], marker: string) => elements
                .filter(element => (element.textContent ?? '').includes(marker))
                .map(element => element.nonce),
            script
        );

        expect(nonces, `Inline scripts containing "${script}"`).toHaveLength(1);
        expect(allowedNonces, `Nonce of the inline script containing "${script}"`).toContain(nonces[0]);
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
