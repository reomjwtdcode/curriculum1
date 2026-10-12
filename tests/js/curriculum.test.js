import test from 'node:test';
import assert from 'node:assert/strict';
import {defaultState, filterState, actionState, catalogUrl} from '../../resources/js/catalog-state.js';
import {blankRow, checklistSummary, updateRow} from '../../resources/js/checklist.js';
import {request, RequestError} from '../../resources/js/http.js';

test('dependent college/program filters clear stale choices and pagination', () => {
    const state = {...defaultState('catalog'), program: 'bsit', department: 'it', effectiveYear: '2024', history: 'subject', page: 12};
    const next = filterState(state, 'college', 'agriculture');
    assert.equal(next.program, ''); assert.equal(next.department, ''); assert.equal(next.page, 1);
    assert.equal(filterState(state, 'program', 'biology').effectiveYear, '');
    assert.equal(filterState(state, 'keyword', ' Computing ').keyword, ' Computing ');
    assert.equal(filterState(state, 'wholePhrase', true).similarSpellings, false);
    assert.equal(state.page, 12);
});

test('tabs, reset, curriculum/history actions and comparison retain correct scope', () => {
    const state = defaultState();
    assert.equal(actionState(state, 'switchTab', 'catalog').scope, 'all');
    assert.equal(actionState(state, 'compareCurriculum', 'bsit-checklist-baseline').right, 'bsit-fictional-revision');
    assert.equal(actionState(state, 'compareCurriculum', 'manual-record').right, '');
    assert.equal(actionState(state, 'openCurriculum', 'manual-record').curriculum, 'manual-record');
    assert.equal(actionState(state, 'showHistory', 'identity:abc').history, 'identity:abc');
    assert.equal(actionState({...state, history: 'old'}, 'clear', '', 'history').history, '');
    assert.equal(actionState({...state, code: '101', page: 9}, 'resetFilters').code, '');
});

test('catalog URL encodes literal titles without changing them', () => {
    const url = catalogUrl({...defaultState('catalog'), keyword: 'A&B <Title>  two spaces'}, 'https://example.test/?old=1');
    assert.equal(url.searchParams.get('keyword'), 'A&B <Title>  two spaces');
    assert.equal(url.searchParams.has('old'), false);
});

test('row edits preserve blank/null/dash cells and fractional totals exclude elective options', () => {
    const row = {...blankRow(), units: '2.5', title: ' Exact  Title ', prerequisites: '-', laboratory_units: null};
    const edited = updateRow(row, 'lecture_units', '');
    assert.equal(edited.laboratory_units, null); assert.equal(edited.lecture_units, ''); assert.equal(edited.title, ' Exact  Title ');
    assert.equal(updateRow(row, 'semester', '').semester, null);
    const summary = checklistSummary([row, {...blankRow(row), units: '3', semester: 3, entry_type: 'Elective slot'},
        {...row, units: '9', entry_type: 'Elective option'}, {...row, units: ''}]);
    assert.equal(summary.count, 3); assert.equal(summary.units, 5.5); assert.equal(summary.options, 1); assert.equal(summary.missing, 1);
    assert.equal(summary.semesters.get('Year 1 / Semester 3'), 3);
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
