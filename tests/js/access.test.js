import test from 'node:test';
import assert from 'node:assert/strict';
import { deactivationOptions, initializeAccess } from '../../public/js/access/access-page.js';

test('department choices follow college and program preview includes only linked programs', () => {
    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    const control = (value) => ({ value, addEventListener(type, callback) { this[type] = callback; } });
    const role = control('Department Chair');
    // The help line under the role field reads the selected option's description (Roles::DESCRIPTIONS).
    Object.defineProperty(role, 'selectedOptions', { get: () => [{ dataset: { description: `${role.value} description.` } }] });
    const college = control('agriculture');
    const department = control('agriculture:agri-management');
    const options = [
        { value: 'agriculture:agri-management', dataset: { college: 'agriculture' } },
        { value: 'engineering:information-technology', dataset: { college: 'engineering' } },
    ];
    department.querySelectorAll = () => options;
    Object.defineProperty(department, 'selectedOptions', { get: () => options.filter(option => option.value === department.value) });
    const programs = [
        { dataset: { programDepartments: '["agriculture:agri-management"]' } },
        { dataset: { programDepartments: '["engineering:information-technology"]' } },
    ];
    const assignments = {};
    const help = {};
    const empty = {};
    const elements = {
        '[name="role"]': role, '[data-program-assignments]': assignments,
        '[data-role-scope]': help, '[data-college-select]': college,
        '[data-department-select]': department, '[data-no-programs]': empty,
    };
    const form = { querySelector: selector => elements[selector], querySelectorAll: () => programs };
    globalThis.document = { querySelectorAll: () => [form], addEventListener() {} };
    globalThis.window = { addEventListener() {} };
    try {
        initializeAccess();
        assert.equal(programs[0].hidden, false);
        assert.equal(programs[1].hidden, true);
        assert.equal(department.required, true);
        college.value = 'engineering';
        college.change();
        assert.equal(department.value, '');
        assert.equal(options[0].disabled, true);
        assert.equal(programs[0].hidden, true);
        department.value = 'engineering:information-technology';
        department.change();
        assert.equal(programs[1].hidden, false);
        assert.equal(help.textContent, 'Department Chair description.');
        for (const value of ['OLOI Viewer', 'Super Admin']) {
            role.value = value;
            role.change();
            assert.equal(assignments.disabled, true);
            assert.equal(department.required, false);
            assert.equal(help.textContent, `${value} description.`);
        }
    } finally {
        globalThis.document = previousDocument;
        globalThis.window = previousWindow;
    }
});

test('deactivating asks for confirmation naming the user', () => {
    assert.deepEqual(deactivationOptions('Ana Cruz'), {
        action: 'deactivate', title: 'Deactivate this account?',
        message: 'They will be signed out and cannot sign in until you reactivate the account. Their name stays on approvals and change logs.',
        curriculum: 'Ana Cruz', subject: 'User', label: 'Deactivate',
    });
});
