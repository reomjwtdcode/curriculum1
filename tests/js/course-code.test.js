import test from 'node:test';
import assert from 'node:assert/strict';
import {splitCourseCode, combineCourseCode, courseCodeError} from '../../public/js/entry/course-code.js';

test('elective placeholders retain separate parts and require slot entry type', () => {
    assert.deepEqual(splitCourseCode('ITELEC 4____'), {prefix: 'ITELEC', number: '4____', suffix: ''});
    assert.equal(combineCourseCode('ITELEC', '4____'), 'ITELEC 4____');
    assert.equal(courseCodeError('ITELEC 4____', null, 'Elective slot'), '');
    assert.equal(courseCodeError('ITELEC ____', null, 'Elective slot'), '');
    for (const type of ['Checklist course', 'Elective option']) {
        assert.match(courseCodeError('ITELEC 4____', 'ITELEC 4____', type), /only for elective slots/);
    }
    assert.match(courseCodeError('MATH 4____', 'ITELEC 4____', 'Elective slot'), /locked/);
    for (const code of ['ITELEC 4_5', 'ITELEC 4____________', 'ITELEC 4____B']) {
        assert.ok(courseCodeError(code, null, 'Elective slot'));
    }
});

test('PATHFIT uses one digit while retaining the existing prefix lock', () => {
    assert.equal(courseCodeError('PATHFIT 1'), '');
    assert.equal(courseCodeError('PATHFit 2', 'PATHFit 1'), '');
    assert.equal(combineCourseCode('PATHFit', '2', 'PATHFit 1'), 'PATHFit 2');
    for (const code of ['PATHFIT 12', 'PATHFIT 1100', 'PATHFIT 1.5', 'PATHFIT -1']) assert.ok(courseCodeError(code));
    assert.match(courseCodeError('MATH 1100', 'PATHFIT 1'), /locked/);
});

test('NSTP uses one digit while retaining the existing prefix lock', () => {
    assert.equal(courseCodeError('NSTP 1'), '');
    assert.equal(courseCodeError('Nstp 2', 'Nstp 1'), '');
    assert.equal(combineCourseCode('Nstp', '2', 'Nstp 1'), 'Nstp 2');
    for (const code of ['NSTP 12', 'NSTP 1100', 'NSTP 1.5', 'NSTP -1']) assert.ok(courseCodeError(code));
    assert.match(courseCodeError('MATH 1100', 'NSTP 1'), /locked/);
});

test('editor separates prefix and number and combines them for the checklist', () => {
    assert.deepEqual(splitCourseCode('COMSCI 1100'), {prefix: 'COMSCI', number: '1100', suffix: ''});
    assert.equal(combineCourseCode('COMSCI', '1200', 'COMSCI 1100'), 'COMSCI 1200');
    assert.equal(combineCourseCode('FTECH', '4401', 'FTECH 4400B'), 'FTECH 4401B');
    assert.equal(combineCourseCode('IT', '001', 'IT001'), 'IT001');
    assert.equal(combineCourseCode('MATH', '1100'), 'MATH 1100');
});

test('identity validation flags prefix/suffix changes, malformed numbers, and missing parts', () => {
    for (const number of ['1', '123', '12345']) {
        assert.match(courseCodeError(`COMM ${number}`), /exactly 4 digits/);
        assert.match(courseCodeError(`COMM ${number}`, 'COMM 1100'), /exactly 4 digits/);
    }
    assert.equal(courseCodeError('COMM 0010'), '');
    assert.equal(courseCodeError('COMSCI 1200', 'COMSCI 1100'), '');
    assert.match(courseCodeError('MATH 1100', 'COMSCI 1100'), /locked/);
    assert.match(courseCodeError('FTECH 4400C', 'FTECH 4400B'), /locked/);
    for (const code of ['', 'MATH', '1100', 'MATH 1.5', 'MATH -1']) assert.ok(courseCodeError(code));
    assert.equal(courseCodeError('NSTP I', 'NSTP I'), '');
    assert.ok(courseCodeError('NSTP II', 'NSTP I'));
    assert.equal(combineCourseCode('NSTP', '1', 'NSTP I'), 'NSTP I');
});
