import {
    test,
    expect,
    configure,
    loginAsAdmin,
    openAccountForm,
    submitAccountForm,
    fillUpNextPost,
    getMaxInputVars,
    getFillUpBody,
    getFormKey,
    postUrlEncoded,
    adminPath,
    ACCOUNT_SAVE_PATH,
    MAX_INPUT_VARS_MESSAGE,
} from './admin-check-max-input-vars';

const uniqueName = (prefix: string): string => `${prefix} ${Date.now()}`;

/**
 * Shared test cases for Luma and Hyva, so both storefront themes are covered with the very same assertions
 */
export function defineAdminCheckMaxInputVarsTests(theme: string) {
    test('saves an admin form within the PHP input limits', async function ({page}) {
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
        await openAccountForm(page);

        const firstname = uniqueName('Within Limits');
        await submitAccountForm(page, adminUser, firstname);

        await expect(page.locator('#messages')).toContainText('The firstname of this account has been modified');
        await expect(page.locator('#messages')).not.toContainText(MAX_INPUT_VARS_MESSAGE);

        await openAccountForm(page);
        await expect(page.locator('#edit_form input[name="firstname"]')).toHaveValue(firstname);
    });

    test('blocks an admin form that reaches max_input_vars', async function ({page}) {
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
        await openAccountForm(page);
        const maxInputVars = await getMaxInputVars(page);
        const originalFirstname = await page.locator('#edit_form input[name="firstname"]').inputValue();

        await fillUpNextPost(page, ACCOUNT_SAVE_PATH, maxInputVars);
        await submitAccountForm(page, adminUser, uniqueName('Too Many Vars'));

        await expect(page.locator('#messages')).toContainText(
            `${MAX_INPUT_VARS_MESSAGE}. Current value ${maxInputVars} is too low.`
        );

        await openAccountForm(page);
        await expect(page.locator('#edit_form input[name="firstname"]')).toHaveValue(originalFirstname);
    });

    test('returns a JSON error for an AJAX request that reaches max_input_vars', async function ({page}) {
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
        await openAccountForm(page);
        const maxInputVars = await getMaxInputVars(page);

        const response = await postUrlEncoded(
            page,
            `/${adminPath()}/${ACCOUNT_SAVE_PATH}/?isAjax=true`,
            getFillUpBody(maxInputVars, {form_key: await getFormKey(page)}),
            {'X-Requested-With': 'XMLHttpRequest'}
        );

        const data = JSON.parse(await response.text());
        expect(data.error).toBe(true);
        expect(data.message).toContain(MAX_INPUT_VARS_MESSAGE);
    });

    test('does not check admin POST requests without a logged-in admin', async function ({page}) {
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
        await openAccountForm(page);
        const maxInputVars = await getMaxInputVars(page);
        await page.context().clearCookies();

        const response = await postUrlEncoded(
            page,
            `/${adminPath()}/${ACCOUNT_SAVE_PATH}/`,
            getFillUpBody(maxInputVars, {})
        );

        const body = await response.text();
        expect(body).toContain('id="login"');
        expect(body).not.toContain(MAX_INPUT_VARS_MESSAGE);
    });

    test('does not block a storefront form that reaches max_input_vars', async function ({page}) {
        const adminUser = await configure(page, theme);
        await loginAsAdmin(page, adminUser);
        await openAccountForm(page);
        const maxInputVars = await getMaxInputVars(page);

        await page.goto('/');
        const form = page.locator('form[action*="newsletter/subscriber/new"]').first();
        await expect(form, 'Newsletter form').toBeVisible();
        await form.locator('input[name="email"]').fill(`admincheck-${Date.now()}@example.com`);

        await fillUpNextPost(page, 'newsletter/subscriber/new', maxInputVars);
        await Promise.all([
            page.waitForResponse(response => response.url().includes('newsletter/subscriber/new')),
            form.getByRole('button', {name: 'Subscribe'}).click(),
        ]);
        await page.waitForLoadState('load');

        await expect(page.getByText('Thank you for your subscription.')).toBeVisible();
        await expect(page.locator('body')).not.toContainText(MAX_INPUT_VARS_MESSAGE);
    });
}
