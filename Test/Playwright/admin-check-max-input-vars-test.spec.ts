import {test, LUMA_THEME} from './lib/admin-check-max-input-vars';
import {defineAdminCheckMaxInputVarsTests} from './lib/admin-check-max-input-vars-tests';

test.describe('Admin check max input vars (Luma)', function () {
    defineAdminCheckMaxInputVarsTests(LUMA_THEME);
});
