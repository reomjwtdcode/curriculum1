import test from 'node:test';
import assert from 'node:assert/strict';
import {EditorSections, groupSubjects, sectionState, subjectComplete, nextYear, remainingSemesters, semesterNoteKey, notesForSave, subjectCells, groupCountText, firstRowErrorField} from '../../public/js/entry/editor-sections.js';
import {reviewWarnings, courseLocation} from '../../public/js/entry/review.js';
import {checklistSummary, updateRow} from '../../public/js/entry/checklist.js';
import {revealDisclosure} from '../../public/js/shared/disclosures.js';
import {restoredCollege, selectionMessage, UNSELECTED_MAJOR} from '../../public/js/entry/program-selection.js';

test('builder stays locked until college, program and applicable track choice are resolved', () => {
    const selection = {revision: false, college: 'science', program: 'biology', major: 'botany',
        loading: false, ready: true, programs: [{id: 'biology', college_id: 'science'}]};
    assert.equal(selectionMessage(selection), '');
    assert.match(selectionMessage({...selection, college: ''}), /Select a college/);
    assert.match(selectionMessage({...selection, program: ''}), /Select a program/);
    assert.match(selectionMessage({...selection, college: 'engineering'}), /from this college/);
    assert.match(selectionMessage({...selection, loading: true}), /Loading/);
    assert.match(selectionMessage({...selection, ready: false}), /could not be loaded/);
    assert.match(selectionMessage({...selection, major: UNSELECTED_MAJOR}), /Choose a major/);
    assert.equal(selectionMessage({...selection, major: ''}), ''); // Explicit no major, or program has no majors.
    assert.equal(selectionMessage({...selection, revision: true, college: undefined}), '');
});

test('before a program is chosen the lock message asks only for the program', () => {
    const message = selectionMessage({revision: false, college: 'education', program: '', major: '',
        loading: false, ready: true, programs: [{id: 'secondary-education', college_id: 'education'}]});
    assert.match(message, /^Select a program before building the checklist\.$/);
    assert.doesNotMatch(message, /college/);
});

test('each lock message names what its own step is for', () => {
    const selection = {revision: false, college: '', program: '', major: '', loading: false, ready: true,
        programs: [{id: 'biology', college_id: 'science'}]};
    // No step name such as "Curriculum details": the Import page has no step called that.
    assert.equal(selectionMessage(selection), 'Select a college and program before building the checklist.');
    assert.equal(selectionMessage({...selection, purpose: 'extracting the checklist'}),
        'Select a college and program before extracting the checklist.');
    assert.equal(selectionMessage({...selection, college: 'science', purpose: 'preparing the map'}),
        'Select a program before preparing the map.');
    assert.equal(selectionMessage({...selection, college: 'agriculture', program: 'biology', purpose: 'entering program components'}),
        'Select a program from this college before entering program components.');
    assert.equal(selectionMessage({...selection, college: 'science', program: 'biology', ready: false, purpose: 'extracting the checklist'}),
        'Majors and tracks could not be loaded. Retry before extracting the checklist.');
});

const draftPrograms =[{id: 'biology', college_id: 'science'}, {id: 'agriculture', college_id: 'agriculture'}];

test('a reopened draft selects its program\'s college when the chair chooses the college', () => {
    assert.equal(restoredCollege({fixed: false, current: '', program: 'agriculture', programs: draftPrograms}), 'agriculture');
    assert.equal(restoredCollege({fixed: false, current: 'science', program: 'retired-program', programs: draftPrograms}), '');
});

test('a reopened draft keeps a one-college chair\'s fixed college, even for a program no longer listed', () => {
    assert.equal(restoredCollege({fixed: true, current: 'science', program: 'agriculture', programs: draftPrograms}), 'science');
    assert.equal(restoredCollege({fixed: true, current: 'science', program: 'retired-program', programs: draftPrograms}), 'science');
});

const subject = (changes = {}) => ({row_key: 'one', code: 'COMM 1100', title: 'Communication',
    lecture_units: '3', laboratory_units: '0', units: '3', year_level: 1, semester: 1,
    entry_type: 'Checklist course', ...changes});

test('years and empty semesters can be added without dummy subjects, with no duplicates or out-of-range sections', () => {
    const rows = [];
    const editor = new EditorSections(null, () => rows, subjectComplete, false, true);
    assert.deepEqual(remainingSemesters(editor.layout, 1), [2, 3]);
    assert.equal(editor.addSemester(1, 2), true);
    assert.equal(editor.addSemester(1, 2), false);
    assert.equal(editor.addSemester(1, 3), true);
    assert.equal(editor.addSemester(1, 4), false);
    assert.equal(editor.addSemester(7, 1), false);
    assert.deepEqual(remainingSemesters(editor.layout, 1), []);
    const groups = groupSubjects(rows, subjectComplete, editor.layout);
    assert.equal(groups.length, 3);
    assert.ok(groups.every(group => group.entries.length === 0));
    assert.equal(rows.length, 0);
    const open = sectionState(groups, new Map([[groups[0].key, true]]), groups[1].key);
    assert.equal(open.get(groups[0].key), false);
    assert.equal(open.get(groups[1].key), true);
    for (const year of [2, 3, 4, 5, 6]) assert.equal(editor.addYear(), year);
    assert.equal(editor.addYear(), null);
    assert.equal(nextYear(editor.layout), null);
    assert.equal(editor.addSemester(2, 1), true);
    assert.deepEqual(remainingSemesters(editor.layout, 2), [2, 3]);
});

test('moving a subject regroups its stable identity and retains its values, including summer and electives', () => {
    const row = subject({row_key: 'moving', year_level: 2, semester: 3});
    const other = subject({row_key: 'other'});
    const option = subject({row_key: 'option', entry_type: 'Elective option', year_level: null, semester: null, elective_group: 'Science'});
    const before = JSON.stringify([row, other, option]);
    const groups = groupSubjects([row, other, option], subjectComplete);
    assert.deepEqual(groups.map(group => group.label), ['Semester 1', 'Mid Year/Summer', 'Science']);
    assert.equal(groups[1].entries[0].row, row);
    assert.equal(JSON.stringify([row, other, option]), before);
    row.year_level = 3;
    row.semester = 2;
    const moved = groupSubjects([row, other, option], subjectComplete);
    assert.equal(moved[1].key, 'year:3|2');
    assert.equal(moved[1].entries[0].row.row_key, 'moving');
    assert.equal(moved[1].entries[0].row.units, '3');
});

test('activating a semester closes completed sections and retains incomplete open work', () => {
    const groups = groupSubjects([
        subject(), subject({row_key: 'two', semester: 2, title: ''}),
        subject({row_key: 'three', year_level: 2}),
    ], subjectComplete);
    const state = sectionState(groups, new Map(groups.map(group => [group.key, true])), groups[2].key);
    assert.equal(state.get(groups[0].key), false);
    assert.equal(state.get(groups[1].key), true);
    assert.equal(state.get(groups[2].key), true);
    assert.equal(subjectComplete(subject({units: '', lecture_units: ''})), false);
    assert.equal(subjectComplete(subject({code: 'COMM 11'})), true);
    assert.equal(subjectComplete(subject({code: 'COMM 12345678'})), false);
    assert.equal(subjectComplete(subject({code: 'MATH 1100'}), 'COMM 1100'), false);
    assert.equal(subjectComplete(subject()), true);
});

test('validation reveals a hidden row and every collapsed containing semester and year', () => {
    const year = {tagName: 'DETAILS', open: false, hidden: true, parentElement: null};
    const semester = {tagName: 'DETAILS', open: false, hidden: true, parentElement: year};
    const row = {tagName: 'DETAILS', open: false, hidden: true, parentElement: semester};
    revealDisclosure({tagName: 'INPUT', parentElement: row});
    for (const node of [year, semester, row]) {
        assert.equal(node.open, true);
        assert.equal(node.hidden, false);
    }
});


test('specializations sharing an elective slot remain distinct choice groups', () => {
    const rows = ['Track Alpha', 'Track Beta'].map((specialization, index) => subject({
        row_key: String(index), entry_type: 'Elective option', elective_group: 'Professional Elective One', specialization,
    }));
    const groups = groupSubjects(rows, subjectComplete);
    assert.equal(groups.length, 2);
    assert.notEqual(groups[0].key, groups[1].key);
    assert.match(groups[0].label, /Major \/ Specialization: Track Alpha/);
    assert.match(groups[1].label, /Major \/ Specialization: Track Beta/);
    assert.ok(groups.every(group => group.yearKey === 'options'));
});

const slot = {code: 'ITELEC 4____', title: 'IT Elective 1', entry_type: 'Elective slot',
    year_level: 4, semester: 1, units: '3', lecture_units: '3', laboratory_units: '0'};

test('repeated slots count independently while specialization options never add to totals', () => {
    const rows = [slot, {...slot, title: 'IT Elective 2', semester: 2},
        {...slot, code: 'ITELEC 4100', entry_type: 'Elective option', specialization: 'Software', elective_group: 'Professional'},
        {...slot, code: 'ITELEC 4100', entry_type: 'Elective option', specialization: 'Networks', elective_group: 'Professional'}];
    assert.equal(checklistSummary(rows).units, 6);
    assert.equal(checklistSummary(rows).options, 2);
    assert.equal(groupSubjects(rows, subjectComplete).length, 4);
    rows[2] = updateRow(rows[2], 'lecture_units', '5');
    assert.equal(checklistSummary(rows).units, 6);
    rows[0] = updateRow(rows[0], 'lecture_units', '4');
    assert.equal(checklistSummary(rows).units, 7);
    rows.splice(1, 1);
    assert.equal(checklistSummary(rows).units, 4);
});

test('review warnings identify fields and placements, clear after corrections, and preserve source values', () => {
    const rows = [{...slot, code: 'COMSCI 2101', entry_type: 'Checklist course', source_page: 2,
        units: '3', laboratory_units: '1', prerequisite_text: 'ComSci 1210; Senior standing'},
        {...slot, code: 'COMM 1100', lecture_units: '', laboratory_units: '-', title: ''}];
    const snapshot = structuredClone(rows);
    const notes = reviewWarnings(rows);
    assert.deepEqual(rows, snapshot);
    assert.deepEqual(notes.map(note => [note.index, note.field]), [[0, 'units'], [0, 'prerequisite_text'], [1, 'title'], [1, 'units']]);
    assert.match(courseLocation(rows[0]), /COMSCI 2101.*Year 4.*Semester 1.*PDF page 2/);
    rows[0].units = '4';
    rows[0].prerequisite_text = 'comm1100; Senior standing';
    assert.equal(reviewWarnings(rows).length, 2);
    assert.equal(subjectComplete({...slot, entry_type: 'Elective option', code: 'ITELEC 4100', elective_group: ''}), false);
});

test('semester notes are keyed by year and semester and sent trimmed, without empty ones', () => {
    assert.equal(semesterNoteKey('2', 3), '2-3');
    assert.deepEqual(notesForSave({'1-1': '  Units follow CMO No. 25.  ', '1-2': '   ', '2-1': '', '2-2': null}),
        {'1-1': 'Units follow CMO No. 25.'});
    assert.deepEqual(notesForSave(undefined), {});
    assert.deepEqual(notesForSave([]), {}, 'An empty PHP array arrives as [].');
});

test('table cells show the subject as entered, with dashes for blank units and prerequisites', () => {
    const rows = [subject({row_key: 'pre', code: 'MATH 1100'})];
    assert.deepEqual(subjectCells(subject({prerequisite_subjects: ['pre'], prerequisite_text: '', laboratory_units: '0'}), rows),
        {code: 'COMM 1100', title: 'Communication', lecture_units: '3', laboratory_units: '0', units: '3', prerequisites: 'MATH 1100', slot: false});
    assert.deepEqual(subjectCells(subject({code: '  ', title: '', lecture_units: '', laboratory_units: null, units: undefined,
        prerequisite_subjects: [], prerequisite_text: '', entry_type: 'Elective slot'}), rows),
        {code: null, title: null, lecture_units: '—', laboratory_units: '—', units: '—', prerequisites: '—', slot: true});
});

test('semester headers count subjects and unfinished ones with a middle dot', () => {
    assert.equal(groupCountText({yearKey: 'year:1', entries: [{}, {}], incomplete: 1}), '2 subjects · 1 unfinished');
    assert.equal(groupCountText({yearKey: 'year:1', entries: [{}], incomplete: 0}), '1 subjects');
    assert.equal(groupCountText({yearKey: 'options', entries: [{}, {}], incomplete: 0}), '2 elective options');
});

test('a refused save points at the error on the earliest subject', () => {
    assert.equal(firstRowErrorField({'title': ['x'], 'rows.4.code': ['x'], 'rows.2.units': ['x'], 'rows.2.title': ['y']}), 'rows.2.units');
    assert.equal(firstRowErrorField({'rows.10.code': ['x'], 'rows.9.code': ['x']}), 'rows.9.code');
    assert.equal(firstRowErrorField({'title': ['x']}), null);
    assert.equal(firstRowErrorField(undefined), null);
});

test('revealing a field opens its cards but never shows a hidden step: the stepper chooses the step', () => {
    const step = {tagName: 'SECTION', hidden: true, dataset: {step: '3'}, parentElement: null};
    const semester = {tagName: 'DETAILS', open: false, hidden: true, dataset: {}, parentElement: step};
    revealDisclosure({tagName: 'INPUT', dataset: {}, parentElement: semester});
    assert.equal(step.hidden, true);
    assert.equal(semester.open, true);
    assert.equal(semester.hidden, false);
});
