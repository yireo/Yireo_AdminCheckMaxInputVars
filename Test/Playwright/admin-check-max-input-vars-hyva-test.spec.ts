import {test, HYVA_THEME} from './lib/admin-check-max-input-vars';
import {defineAdminCheckMaxInputVarsTests} from './lib/admin-check-max-input-vars-tests';

test.describe('Admin check max input vars (Hyva)', function () {
    defineAdminCheckMaxInputVarsTests(HYVA_THEME);
});
