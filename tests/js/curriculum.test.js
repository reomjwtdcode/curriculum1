import test from 'node:test';
import assert from 'node:assert/strict';
import {initializeExplorer} from '../../public/js/catalog/catalog-page.js';

test('course warning anchors navigate locally even when the URL includes pagination', () => {
    const previousDocument = globalThis.document;
    const previousWindow = globalThis.window;
    const listeners = {};
    const windowListeners = {};
    const root = {dataset: {state: '{}'}, contains: () => true, querySelector: () => null,
        querySelectorAll: () => [], setAttribute: () => assert.fail('Anchor navigation must not load catalog data')};
    globalThis.document = {querySelector: () => root, querySelectorAll: () => [], getElementById: () => null,
        addEventListener(type, listener) { (listeners[type] ??= []).push(listener); }};
    globalThis.window = {location: {href: 'http://example.test/?curriculum=test&page=2'},
        matchMedia: () => ({matches: true, addEventListener() {}}),
        addEventListener(type, listener) { windowListeners[type] = listener; }};
    try {
        initializeExplorer();
        const link = {href: `${window.location.href}#course-one`, getAttribute: () => '#course-one', hasAttribute: () => false};
        const event = {button: 0, target: {closest: selector => selector === 'a[href]' ? link : null},
            preventDefault: () => assert.fail('Keep native course anchor navigation')};
        listeners.click.forEach(listener => listener(event));
        window.location.href = link.href;
        windowListeners.popstate();
    } finally {
        globalThis.document = previousDocument;
        globalThis.window = previousWindow;
    }
});
import {registerHooks} from 'node:module';
import {defaultState, filterState, actionState, catalogUrl} from '../../public/js/catalog/catalog-state.js';
import {blankRow, checklistSummary, updateRow, calculatedUnits, validUnitInput, unitLimitError, zeroUnitWarning} from '../../public/js/entry/checklist.js';
import {request, RequestError, loading, showErrors} from '../../public/js/shared/http.js';
import {preparePrerequisites, earlierSubjects} from '../../public/js/entry/prerequisites.js';

test('loading skips fast requests and clears a slow request overlay', (context) => {
    const originalDocument = globalThis.document;
    const overlay = {hidden: true};
    const content = {inert: false, setAttribute() {}};
    const message = {textContent: ''};
    context.mock.timers.enable({apis: ['setTimeout']});
    globalThis.document = {
        getElementById: (id) => ({
            'request-loading': overlay, 'page-content': content,
            'request-loading-message': message,
        })[id],
        activeElement: null,
    };
    try {
        loading(true, 'Updating catalog');
        context.mock.timers.tick(300);
        assert.equal(overlay.hidden, true);
        loading(false);
        context.mock.timers.tick(1000);
        assert.equal(overlay.hidden, true);
        loading(true, 'Opening page...');
        context.mock.timers.tick(750);
        assert.equal(overlay.hidden, false);
        assert.equal(content.inert, true);
        assert.equal(message.textContent, 'Opening page...');
        loading(false);
        assert.equal(overlay.hidden, true);
        assert.equal(content.inert, false);
    } finally {
        loading(false);
        globalThis.document = originalDocument;
    }
});

test('public bootstrap lazy loads only the current screen using the Laravel asset base', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const requested = [];
    const initialized = [];
    const panel = {hidden: true};
    const hooks = registerHooks({
        resolve(specifier, context, nextResolve) {
            if (/\/(catalog\/catalog-page|entry\/entry-page)\.js$/.test(specifier)) {
                requested.push(specifier);
                return nextResolve(new URL(`../../public/js/${specifier.split('/').slice(-2).join('/')}`, import.meta.url).href, context);
            }
            return nextResolve(specifier, context);
        },
    });
    try {
        for (const [base, page, expected, screen] of [
            ['/js', 'http://localhost:8000/curricula/import', 'http://localhost:8000/js', 'entry'],
            ['/cais/js', 'https://example.test/cais/curricula/create', 'https://example.test/cais/js', 'entry'],
            ['https://assets.example.test/js', 'https://example.test/', 'https://assets.example.test/js', 'explorer'],
        ]) {
            requested.length = 0;
            initialized.length = 0;
            globalThis.window = {location: {href: page}};
            globalThis.document = {
                body: {dataset: {curriculumPage: screen}},
                querySelector(selector) {
                    if (selector === 'meta[name="curriculum-js-base"]') return {content: base};
                    initialized.push(selector);
                    return null;
                },
                getElementById: () => panel,
            };
            await import(`../../public/js/app.js?bootstrap=${encodeURIComponent(base)}`);
            assert.deepEqual(requested, [`${expected}/${screen === 'explorer' ? 'catalog/catalog-page' : 'entry/entry-page'}.js`]);
            assert.deepEqual(initialized, [`[data-${screen}]`]);
            assert.equal(panel.hidden, true);
        }
    } finally {
        hooks.deregister();
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});

test('bootstrap reports a module loading failure without exposing internal errors', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const panel = {hidden: true, textContent: ''};
    const hooks = registerHooks({
        resolve(specifier, context, nextResolve) {
            if (specifier === 'https://broken.example.test/js/catalog/catalog-page.js') {
                throw new Error('private deployment details');
            }
            return nextResolve(specifier, context);
        },
    });
    try {
        globalThis.window = {location: {href: 'https://example.test/'}};
        globalThis.document = {
            body: {dataset: {curriculumPage: 'explorer'}},
            querySelector: () => ({content: 'https://broken.example.test/js'}),
            getElementById: () => panel,
        };
        await import('../../public/js/app.js?bootstrap=failure');
        assert.equal(panel.hidden, false);
        assert.match(panel.textContent, /Refresh the page/);
        assert.doesNotMatch(panel.textContent, /private deployment/);
    } finally {
        hooks.deregister();
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});

test('non-catalog bootstrap initializes shared mobile navigation before the page module', async () => {
    const originalDocument = globalThis.document;
    const originalWindow = globalThis.window;
    const events = [];
    const requested = [];
    const workspace = {querySelector: () => null};
    const hooks = registerHooks({
        resolve(specifier, context, nextResolve) {
            if (/\/(shared\/sidebar|entry\/entry-page)\.js$/.test(specifier)) {
                requested.push(specifier);
                return nextResolve(new URL(`../../public/js/${specifier.split('/').slice(-2).join('/')}`, import.meta.url).href, context);
            }
            return nextResolve(specifier, context);
        },
    });
    try {
        globalThis.window = {location: {href: 'https://example.test/cais/curricula/create'},
            matchMedia: () => ({matches: false, addEventListener() {}})};
        globalThis.document = {
            body: {dataset: {curriculumPage: 'entry', workspaceNavigation: 'true'}},
            querySelector: selector => selector.startsWith('meta') ? {content: '/cais/js'}
                : selector === '[data-workspace]' ? workspace : null,
            addEventListener: type => events.push(type),
            getElementById: () => assert.fail('Navigation should initialize without a script error'),
        };
        await import('../../public/js/app.js?bootstrap=workspace');
        assert.deepEqual(requested, ['https://example.test/cais/js/shared/sidebar.js', 'https://example.test/cais/js/entry/entry-page.js']);
        assert.ok(events.includes('click'));
        assert.ok(events.includes('keydown'));
    } finally {
        hooks.deregister();
        globalThis.document = originalDocument;
        globalThis.window = originalWindow;
    }
});

test('dependent college/program filters clear stale choices and pagination', () => {
    const state = {...defaultState('catalog'), program: 'bsit', department: 'it', effectiveYear: '2024', history: 'subject', page: 12};
    const next = filterState(state, 'college', 'agriculture');
    assert.equal(next.program, ''); assert.equal(next.department, ''); assert.equal(next.page, 1);
    assert.equal(filterState(state, 'program', 'biology').effectiveYear, '');
    assert.equal(filterState(state, 'keyword', ' Computing ').keyword, ' Computing ');
    assert.equal(filterState(state, 'wholePhrase', true).similarSpellings, false);
    assert.equal(state.page, 12);
});

test('status and sort selections combine with filters, survive navigation, and reset together', () => {
    let state = filterState(defaultState(), 'status', 'submitted');
    state = filterState({...state, page: 5}, 'sort', 'created_desc');
    state = filterState(state, 'college', 'agriculture');
    assert.equal(state.status, 'submitted');
    assert.equal(state.sort, 'created_desc');
    assert.equal(state.page, 1);
    const url = catalogUrl(state, 'https://example.test/');
    assert.equal(url.searchParams.get('status'), 'submitted');
    assert.equal(url.searchParams.get('sort'), 'created_desc');
    state = actionState(state, 'resetFilters');
    assert.equal(state.status, '');
    assert.equal(state.sort, 'name_asc');
});

test('tabs, reset, curriculum/history actions and comparison retain correct scope', () => {
    const state = defaultState();
    assert.equal(actionState(state, 'switchTab', 'catalog').scope, 'all');
    assert.equal(actionState(state, 'compareCurriculum', 'bsit-checklist-baseline').right, '');
    assert.equal(actionState(state, 'compareCurriculum', 'manual-record').right, '');
    assert.equal(actionState(state, 'openCurriculum', 'manual-record').curriculum, 'manual-record');
    assert.equal(actionState(state, 'showHistory', 'identity:abc').history, 'identity:abc');
    assert.equal(actionState({...state, history: 'old'}, 'clear', '', 'history').history, '');
    assert.equal(actionState({...state, code: '101', page: 9}, 'resetFilters').code, '');
});

test('summary cards filter the curriculum list by status and reset paging', () => {
    const state = {...defaultState(), curriculum: 'open-record', page: 4};
    const approved = actionState(state, 'filterStatus', 'approved');
    assert.equal(approved.status, 'approved');
    assert.equal(approved.page, 1);
    assert.equal(approved.curriculum, '');
    assert.equal(actionState(approved, 'filterStatus', '').status, '');
});

test('catalog URL encodes literal titles without changing them', () => {
    const url = catalogUrl({...defaultState('catalog'), keyword: 'A&B <Title>  two spaces'}, 'https://example.test/?old=1');
    assert.equal(url.searchParams.get('keyword'), 'A&B <Title>  two spaces');
    assert.equal(url.searchParams.has('old'), false);
});

test('row edits preserve source text and summaries exclude invalid units and elective options', () => {
    const row = {...blankRow(), units: '2.5', title: ' Exact  Title ', prerequisites: '-', laboratory_units: null};
    const edited = updateRow(row, 'lecture_units', '');
    assert.equal(edited.laboratory_units, null); assert.equal(edited.lecture_units, ''); assert.equal(edited.title, ' Exact  Title ');
    assert.equal(updateRow(row, 'semester', '').semester, null);
    const summary = checklistSummary([row, {...blankRow(row), units: '3', semester: 3, entry_type: 'Elective slot'},
        {...row, units: '9', entry_type: 'Elective option'}, {...row, units: ''}]);
    assert.equal(summary.count, 3); assert.equal(summary.units, 3); assert.equal(summary.options, 1); assert.equal(summary.missing, 2);
    assert.equal(summary.semesters.get('Year 1 / Mid Year/Summer'), 3);
});

test('unit inputs reject decimals, text, signs, three digits, and values above twelve', () => {
    for (const value of ['0', '1', '9', '10', '12', 0, 12]) assert.equal(validUnitInput(value), true);
    for (const value of ['', '1.5', '1.0', 'abc', '+1', '-1', '-', '<>', '1e1', '001', '100', '13', ' 3 ', true, null]) {
        assert.equal(validUnitInput(value), false, String(value));
    }
});

test('manual row totals accept only integers through twelve and support clearing', () => {
    let row = updateRow(blankRow(), 'lecture_units', '3');
    assert.equal(row.units, '');
    row = updateRow(row, 'laboratory_units', '1');
    assert.equal(row.units, '4');
    assert.equal(checklistSummary([row]).units, 4);
    row = updateRow(row, 'lecture_units', '');
    assert.equal(row.units, '');
    row = updateRow(row, 'laboratory_units', '');
    assert.equal(row.units, '');
    for (const [lecture, laboratory, expected] of [
        ['0', '', ''], ['', '2', ''], [' 2.5 ', '-', ''], [null, '-', ''],
        ['0.1', '0.2', ''], ['100', '0', ''], ['99', '2', ''],
        ['12', '0', '12'], ['11', '2', ''], ['-1', '2', ''], ['NaN', '2', ''], ['3 hours', '1', ''], ['0x10', '0', ''],
    ]) {
        assert.equal(calculatedUnits({lecture_units: lecture, laboratory_units: laboratory}), expected);
    }
});

test('editing lecture or laboratory units recalculates an extracted PDF total too', () => {
    // NSTP-style row: the PDF printed no lab units and no total.
    const extracted = {lecture_units: '3', laboratory_units: '', units: null, title: 'National Service Training'};
    assert.equal(updateRow(extracted, 'laboratory_units', '0').units, '3');
    assert.equal(updateRow({lecture_units: '2', laboratory_units: '1', units: '3'}, 'lecture_units', '3').units, '4');
    // Editing any other field leaves the printed total as it is, even when it is not lecture + laboratory.
    assert.equal(updateRow({lecture_units: '3', laboratory_units: '1', units: '3'}, 'title', 'Renamed').units, '3');
});

test('combined units remain invalid when the calculated total is empty, and clear after correction', () => {
    let row = updateRow(blankRow(), 'lecture_units', '12');
    row = updateRow(row, 'laboratory_units', '1');
    assert.equal(row.units, '');
    assert.match(unitLimitError(row), /Maximum total is 12 units/);
    row = updateRow(row, 'laboratory_units', '0');
    assert.equal(row.units, '12');
    assert.equal(unitLimitError(row), '');
    assert.match(unitLimitError({...row, laboratory_units: '13'}), /0 to 12/);
    assert.equal(unitLimitError({...row, lecture_units: '11', laboratory_units: '1'}), '');
});

test('blank unit fields block applying and explicit zero has a nonblocking warning', () => {
    const zero = {lecture_units: '0', laboratory_units: '0', units: '0'};
    for (const field of ['lecture_units', 'laboratory_units', 'units']) {
        for (const blank of ['', null, undefined]) {
            assert.match(unitLimitError({...zero, [field]: blank}), /required/);
        }
    }
    assert.equal(unitLimitError(zero), '');
    assert.match(zeroUnitWarning(zero), /zero is intentional/);
    // Lecture-only and laboratory-only subjects are normal and get no warning.
    assert.equal(zeroUnitWarning({lecture_units: '3', laboratory_units: '0', units: '3'}), '');
    assert.equal(zeroUnitWarning({lecture_units: '0', laboratory_units: '3', units: '3'}), '');
    assert.equal(unitLimitError({lecture_units: '0', laboratory_units: '3', units: '3'}), '');
    assert.equal(zeroUnitWarning({lecture_units: '2', laboratory_units: '1', units: '3'}), '');
    assert.equal(zeroUnitWarning(blankRow()), '');
});

test('prerequisite choices use earlier academic placement and stable row identities', () => {
    const subject = (code, year, semester, extra = {}) => preparePrerequisites({
        ...blankRow(), code, title: `${code} title`, year_level: year, semester, ...extra,
    });
    const first = subject('A', 1, 4);
    const second = subject('B', 2, 1);
    const current = subject('C', 2, 2);
    const same = subject('D', 2, 2);
    const future = subject('E', 2, 3);
    const unplaced = subject('F', null, null);
    const option = subject('G', 1, 1, {entry_type: 'Elective option'});
    const incomplete = subject('', 1, 1);
    const rows = [current, future, first, same, unplaced, second, option, incomplete];
    assert.deepEqual(earlierSubjects(rows, current).map(row => row.code), ['A', 'B']);
    assert.deepEqual(earlierSubjects(rows, unplaced), []);
    current.prerequisite_subjects = [first.row_key, second.row_key];
    const afterRemoval = rows.filter(row => row.row_key !== first.row_key);
    assert.deepEqual(current.prerequisite_subjects, [first.row_key, second.row_key]);
    assert.deepEqual(earlierSubjects(afterRemoval, current).map(row => row.code), ['B']);
    assert.equal(preparePrerequisites(current).row_key, current.row_key);
    first.year_level = 3;
    assert.deepEqual(earlierSubjects(rows, current).map(row => row.code), ['B']);
    for (const text of ['', '-', null, '  Third-year standing  ', 'IT 101 OR IT 102']) {
        const prepared = preparePrerequisites({...blankRow(), prerequisites: text});
        assert.equal(prepared.prerequisite_text, text);
        assert.equal(prepared.prerequisites, text);
        assert.deepEqual(prepared.prerequisite_subjects, []);
    }
});

test('fetch wrapper sends CSRF, JSON, credentials and returns only successful data', async () => {
    globalThis.document = {querySelector: () => ({content: 'csrf-token'})};
    globalThis.fetch = async (url, options) => {
        assert.equal(options.headers['X-CSRF-TOKEN'], 'csrf-token');
        assert.equal(options.credentials, 'same-origin');
        assert.equal(JSON.parse(options.body).title, ' Exact ');
        return {ok: true, json: async () => ({success: true, data: {id: 'saved'}})};
    };
    assert.deepEqual(await request('/curricula/manual', {method: 'POST', body: {title: ' Exact '}}), {id: 'saved'});
});

test('upload wrapper leaves FormData boundary to browser', async () => {
    const body = new FormData(); body.set('title', 'PDF');
    globalThis.fetch = async (url, options) => {
        assert.equal(options.body, body);
        assert.equal(options.headers['Content-Type'], undefined);
        return {ok: true, json: async () => ({success: true, data: {token: 'draft'}})};
    };
    assert.equal((await request('/curricula/extract', {method: 'POST', body})).token, 'draft');
});

test('validation, offline, non-JSON session errors and cancellation are distinct', async () => {
    globalThis.fetch = async () => ({ok: false, status: 422, json: async () => ({success: false, message: 'Check fields', errors: {'rows.0.units': ['Required']}})});
    await assert.rejects(request('/'), error => error instanceof RequestError && error.status === 422 && error.errors['rows.0.units'][0] === 'Required');
    globalThis.fetch = async () => { throw new TypeError('offline'); };
    await assert.rejects(request('/'), /could not be reached/);
    globalThis.fetch = async () => ({status: 419, json: async () => { throw new Error('HTML'); }});
    await assert.rejects(request('/'), /session expired/);
    globalThis.fetch = async () => { throw new DOMException('cancelled', 'AbortError'); };
    await assert.rejects(request('/'), error => error.name === 'AbortError');
});


test('comparison excludes itself and preserves valid selections', () => {
    const state = {...defaultState('compare'), left: 'one', right: 'two'};
    assert.equal(filterState(state, 'left', 'two').right, '');
    assert.equal(filterState(state, 'right', 'one').right, '');
    assert.equal(filterState(state, 'left', 'three').right, 'two');
    assert.equal(filterState(state, 'right', 'three').left, 'one');
});

test('totals follow course edits, deletions and elective type changes', () => {
    const course = {...blankRow(), code: 'TEST 1100', lecture_units: '3', laboratory_units: '0', units: '3'};
    const option = {...course, entry_type: 'Elective option', units: '12'};
    assert.equal(checklistSummary([course, option]).units, 3);
    assert.equal(checklistSummary([course, option]).options, 1);
    const edited = updateRow(course, 'lecture_units', '4');
    assert.equal(checklistSummary([edited, option]).units, 4);
    assert.equal(checklistSummary([option]).units, 0);
    assert.equal(checklistSummary([{...edited, entry_type: 'Elective option'}, option]).units, 0);
    assert.equal(checklistSummary([{...course, entry_type: 'Elective slot'}, option]).count, 1);
});


test('validation summary identifies placement and links to the affected course', () => {
    const original = globalThis.document;
    const element = () => ({
        children: [], listeners: {}, hidden: false,
        append(child) { this.children.push(child); },
        replaceChildren(...children) { this.children = children; },
        addEventListener(type, handler) { this.listeners[type] = handler; },
    });
    const panel = element();
    const values = {code: 'COMSCI 1100', title: 'Computing', year_level: '2', semester: '3'};
    const subject = {querySelector(selector) {
        return {value: values[/data-row-field="([^"]+)"/.exec(selector)[1]]};
    }};
    let navigation;
    const root = {
        querySelectorAll: () => [],
        querySelector: selector => selector.startsWith('[data-row]') ? subject : null,
        dispatchEvent: event => { navigation = event.detail; },
    };
    globalThis.document = {getElementById: () => panel, createElement: element};
    try {
        showErrors(root, {errors: {'rows.7.title': ['The rows.7.title field is required.']}});
        const button = panel.children.at(-1).children[0].children[0];
        assert.match(button.textContent, /COMSCI 1100.*Year 2.*Mid Year\/Summer/);
        assert.doesNotMatch(button.textContent, /rows\.7|Subject 8/);
        button.listeners.click();
        assert.deepEqual(navigation, {field: 'rows.7.title'});
    } finally {
        globalThis.document = original;
    }
});
