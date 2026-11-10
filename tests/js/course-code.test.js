import test from 'node:test';
import assert from 'node:assert/strict';
import {splitCourseCode, combineCourseCode, courseCodeError, CATALOG_NUMBER_ERROR} from '../../public/js/entry/course-code.js';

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

test('PATHFIT accepts one to four digits while retaining the existing prefix lock', () => {
    assert.equal(courseCodeError('PATHFIT 1'), '');
    assert.equal(courseCodeError('PATHFit 2', 'PATHFit 1'), '');
    assert.equal(combineCourseCode('PATHFit', '2', 'PATHFit 1'), 'PATHFit 2');
    for (const code of ['PATHFIT 12', 'PATHFIT 123', 'PATHFIT 1100']) assert.equal(courseCodeError(code), '');
    for (const code of ['PATHFIT 12345', 'PATHFIT 1.5', 'PATHFIT -1']) assert.ok(courseCodeError(code));
    assert.match(courseCodeError('MATH 1100', 'PATHFIT 1'), /locked/);
});

test('NSTP accepts one to four digits while retaining the existing prefix and suffix locks', () => {
    assert.equal(courseCodeError('NSTP 1'), '');
    assert.equal(courseCodeError('NSTP 1100'), '');
    assert.equal(courseCodeError('NSTP 0010'), '');
    assert.equal(courseCodeError('NSTP 12'), '');
    assert.equal(courseCodeError('NSTP 123'), '');
    assert.equal(courseCodeError('Nstp 2', 'Nstp 1'), '');
    assert.equal(courseCodeError('Nstp 1100', 'Nstp 1'), '');
    assert.equal(courseCodeError('Nstp 2', 'Nstp 1100'), '');
    assert.equal(courseCodeError('Nstp 1101B', 'Nstp 1100B'), '');
    assert.match(courseCodeError('Nstp 1101C', 'Nstp 1100B'), /locked/);
    assert.equal(combineCourseCode('Nstp', '2', 'Nstp 1'), 'Nstp 2');
    assert.equal(combineCourseCode('Nstp', '1100', 'Nstp 1'), 'Nstp 1100');
    for (const code of ['NSTP 12345', 'NSTP 1.5', 'NSTP -1']) assert.ok(courseCodeError(code));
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
    for (const number of ['12345', '123456']) {
        assert.equal(courseCodeError(`COMM ${number}`), CATALOG_NUMBER_ERROR);
        assert.equal(courseCodeError(`COMM ${number}`, 'COMM 1100'), CATALOG_NUMBER_ERROR);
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

test('all prefixes support one to four digits, including three-digit graduate codes and leading zeros', () => {
    for (const prefix of ['GEELC', 'COMM', 'MS', 'NSTP', 'PATHFIT']) {
        for (const number of ['1', '12', '123', '1234', '0', '00', '001', '0010']) {
            const code = `${prefix} ${number}`;
            assert.equal(courseCodeError(code), '');
            assert.equal(courseCodeError(code, `${prefix} 1100`), '');
            assert.equal(combineCourseCode(prefix, number), code);
        }
        assert.equal(courseCodeError(`${prefix} 12345`), CATALOG_NUMBER_ERROR);
    }
});
