import {test, expect, Page, Request} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

export const MAX_INPUT_VARS_MESSAGE = 'Increase the PHP value "max_input_vars"';

const env = (name: string): string => (process.env[name] ?? '').trim();

export const adminPath = (): string => env('ADMIN_PATH').replace(/^\/+|\/+$/g, '') || 'admin';

export const ACCOUNT_PATH = 'admin/system_account/index';
export const ACCOUNT_SAVE_PATH = 'admin/system_account/save';

export type AdminUser = {username: string, password: string, email: string, firstname: string, lastname: string};

function getAdminUser(theme: string): AdminUser {
    const slug = theme.replace(/[^a-z0-9]+/gi, '_').toLowerCase();
    return {
        username: `admincheck_${slug}`,
        password: env('ADMIN_CHECK_ADMIN_PASSWORD') || 'P@ssw0rd1234x',
        email: `admincheck_${slug}@example.com`,
        firstname: 'AdminCheck',
        lastname: slug,
    };
}

/**
 * Configure the storefront theme and a dedicated admin user per theme, so tests of both themes can run in parallel
 *
 * The Loki_FunctionalTests configure endpoint resets the theme to Magento/luma when `theme` is missing,
 * so the theme is passed with every call.
 */
export async function configure(page: Page, theme: string): Promise<AdminUser> {
    const adminUser = getAdminUser(theme);
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + env('TEST_TOKEN'), {
        form: {
            config: JSON.stringify({
                theme,
                adminUser: {...adminUser, resources: ['Magento_Backend::admin', 'Magento_Backend::myaccount']},
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);
    expect(data.result?.adminUser?.[0]?.errors ?? [], 'Configure admin user errors').toEqual([]);

    return adminUser;
}

export async function loginAsAdmin(page: Page, adminUser: AdminUser) {
    await page.goto('/' + adminPath() + '/');

    const usernameField = page.locator('#username');
    if (await usernameField.count() === 0) {
        return;
    }

    await usernameField.fill(adminUser.username);
    await page.locator('#login').fill(adminUser.password);
    await page.locator('.action-login').click();
    await expect(page.locator('#login'), 'Admin login failed').toHaveCount(0);
}

/**
 * Open the account form via its link in the admin header, so that this works with "Add Secret Key to URLs" enabled
 */
export async function openAccountForm(page: Page) {
    if (!page.url().includes('/' + adminPath() + '/')) {
        await page.goto('/' + adminPath() + '/');
    }

    const accountLink = page.locator(`a[href*="${ACCOUNT_PATH}"]`).first();
    await expect(accountLink, 'Account link not found').toBeAttached();
    await page.goto((await accountLink.getAttribute('href'))!);
    await expect(page.locator('#edit_form'), 'Account form').toBeVisible();
}

/**
 * Submit the account form with a changed first name and wait for the page after the redirect
 */
export async function submitAccountForm(page: Page, adminUser: AdminUser, firstname: string) {
    const form = page.locator('#edit_form');
    await form.locator('input[name="firstname"]').fill(firstname);
    await form.locator('input[name="current_password"]').fill(adminUser.password);
    await Promise.all([
        page.waitForURL(url => !url.pathname.includes(ACCOUNT_SAVE_PATH)),
        page.locator('#save').click(),
    ]);
}

const PROBE_INPUT_VARS = 50000;

let maxInputVars: number | undefined;

const extraFields = (count: number): string[] => Array(Math.max(count, 0)).fill('x[]');

const urlEncode = (fields: string[], values: Record<string, string> = {}): string => [
    ...Object.entries(values).map(([name, value]) => `${encodeURIComponent(name)}=${encodeURIComponent(value)}`),
    ...fields.map(field => `${encodeURIComponent(field)}=1`),
].join('&');

/**
 * Determine the PHP max_input_vars value of the server, by posting far too many fields as a logged-in admin
 *
 * With display_errors enabled, PHP prints its own warning before the response. Otherwise the module answers with
 * its JSON error. Both contain the limit.
 */
export async function getMaxInputVars(page: Page): Promise<number> {
    if (env('ADMIN_CHECK_MAX_INPUT_VARS')) {
        return parseInt(env('ADMIN_CHECK_MAX_INPUT_VARS'), 10);
    }

    if (maxInputVars !== undefined) {
        return maxInputVars;
    }

    const response = await postUrlEncoded(page, `/${adminPath()}/${ACCOUNT_SAVE_PATH}/?isAjax=true`,
        urlEncode(extraFields(PROBE_INPUT_VARS), {form_key: await getFormKey(page)}));
    const body = await response.text();
    const match = body.match(/Input variables exceeded (\d+)/) ?? body.match(/Current value (\d+) is too low/);
    expect(match, `PHP max_input_vars could not be determined: ${body.slice(0, 500)}`).not.toBeNull();

    maxInputVars = parseInt(match![1], 10);
    return maxInputVars;
}

/**
 * Return fields that fill up the given request body to exactly max_input_vars
 *
 * PHP prints a warning and drops fields when sending more, so exactly the limit is sent: That is the moment that
 * PHP would silently truncate a bigger form.
 */
function getFillUpFields(limit: number, body: string): string[] {
    return extraFields(limit - countFields(body));
}

function countFields(body: string): number {
    const parts = body.match(/Content-Disposition: form-data; name="/g);
    if (parts) {
        return parts.length;
    }

    return body.split('&').filter(pair => pair !== '').length;
}

/**
 * Fill up the next POST body to the given path to exactly max_input_vars, like a huge form would do
 */
export async function fillUpNextPost(page: Page, path: string, limit: number) {
    await page.route(url => url.pathname.includes(path), async (route, request) => {
        if (request.method() !== 'POST') {
            return route.continue();
        }

        const body = request.postData() ?? '';
        await route.continue({postData: appendFields(request, body, getFillUpFields(limit, body))});
    }, {times: 1});
}

function appendFields(request: Request, body: string, fields: string[]): string {
    const contentType = request.headers()['content-type'] ?? '';
    const boundary = contentType.match(/boundary=(.+)$/)?.[1];
    if (!boundary) {
        return body + (body ? '&' : '') + urlEncode(fields);
    }

    const parts = fields
        .map(field => `--${boundary}\r\nContent-Disposition: form-data; name="${field}"\r\n\r\n1\r\n`)
        .join('');
    return body.replace(`--${boundary}--`, parts + `--${boundary}--`);
}

export async function postUrlEncoded(page: Page, url: string, body: string, headers: Record<string, string> = {}) {
    return page.request.post(url, {
        headers: {'Content-Type': 'application/x-www-form-urlencoded', ...headers},
        data: body,
        maxRedirects: 0,
    });
}

export async function getFormKey(page: Page): Promise<string> {
    const formKey = await page.evaluate(() => (window as any).FORM_KEY as string | undefined);
    expect(formKey, 'Admin form key').toBeTruthy();
    return formKey!;
}

export function getFillUpBody(limit: number, values: Record<string, string>): string {
    return urlEncode(extraFields(limit - Object.keys(values).length), values);
}

export {test, expect};
