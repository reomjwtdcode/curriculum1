import test from 'node:test';
import assert from 'node:assert/strict';
import {splitCourseCode, splitTypedPrefix, catalogNumberField, combineCourseCode, courseCodeError, catalogNumberCanBeTyped, CATALOG_NUMBER_ERROR, CATALOG_NUMBER_PATTERN, ROMAN_NUMBER_PATTERN, SLOT_NUMBER_PATTERN, SLOT_NUMBER_ERROR} from '../../public/js/entry/course-code.js';

test('the catalog number box has one short label and an example that fits the box', () => {
    assert.deepEqual(catalogNumberField(true), {label: 'Catalog number', placeholder: 'e.g. 44_1'});
    assert.deepEqual(catalogNumberField(false), {label: 'Catalog number', placeholder: 'e.g. 1100'});
});

test('the prefix box takes a whole code, underscores included, and hands its number to the number box', () => {
    assert.deepEqual(splitTypedPrefix('CENGR 44_4'), {prefix: 'CENGR', number: '44_4'});
    assert.deepEqual(splitTypedPrefix('ITELEC 4____'), {prefix: 'ITELEC', number: '4____'});
    assert.deepEqual(splitTypedPrefix('ITELEC ____'), {prefix: 'ITELEC', number: '____'});
    assert.deepEqual(splitTypedPrefix('ENSCI 1100'), {prefix: 'ENSCI', number: '1100'});
    assert.deepEqual(splitTypedPrefix('SOC SCI 1100'), {prefix: 'SOC SCI', number: '1100'});
    // Typed one key at a time, the code splits at its first digit or underscore.
    assert.deepEqual(splitTypedPrefix('CENGR 4'), {prefix: 'CENGR', number: '4'});
    assert.deepEqual(splitTypedPrefix('CENGR _'), {prefix: 'CENGR', number: '_'});
    // Letters only stay in the prefix box; a code that is not a prefix and a number is not split.
    for (const value of ['', 'CENGR', 'CENGR ', 'SOC SCI', '44_4', 'CENGR 44 _4', 'CENGR 4_5_6', 'BAFIL 4400 A']) {
        assert.equal(splitTypedPrefix(value), null, value);
    }
});

test('elective placeholders retain separate parts and require slot entry type', () => {
    assert.deepEqual(splitCourseCode('ITELEC 4____'), {prefix: 'ITELEC', number: '4____', suffix: ''});
    assert.equal(combineCourseCode('ITELEC', '4____'), 'ITELEC 4____');
    assert.equal(courseCodeError('ITELEC 4____', null, 'Elective slot'), '');
    assert.equal(courseCodeError('ITELEC ____', null, 'Elective slot'), '');
    for (const type of ['Checklist course', 'Elective option']) {
        assert.match(courseCodeError('ITELEC 4____', 'ITELEC 4____', type), /only for elective slots/);
    }
    assert.match(courseCodeError('MATH 4____', 'ITELEC 4____', 'Elective slot'), /locked/);
    for (const code of ['ITELEC 4____________', 'ITELEC 4____B']) {
        assert.ok(courseCodeError(code, null, 'Elective slot'));
    }
});

test('elective slots accept digits after the underscores, as in CENGR 44_1', () => {
    assert.deepEqual(splitCourseCode('CENGR 44_1'), {prefix: 'CENGR', number: '44_1', suffix: ''});
    assert.equal(combineCourseCode('CENGR', '44_1'), 'CENGR 44_1');
    for (const code of ['CENGR 44_1', 'CENGR 44_4', 'ITELEC 4_5']) {
        assert.equal(courseCodeError(code, null, 'Elective slot'), '', code);
    }
    // Read from a PDF, the number can still be corrected.
    assert.equal(courseCodeError('CENGR 44_2', 'CENGR 44_1', 'Elective slot', false), '');
    for (const type of ['Checklist course', 'Elective option']) {
        assert.match(courseCodeError('CENGR 44_1', null, type), /only for elective slots/);
    }
    for (const code of ['CENGR 44_A', 'CENGR 44_1 B', 'CENGR 44_1234567890', 'CENGR 4_5_6']) {
        assert.ok(courseCodeError(code, null, 'Elective slot'), code);
    }
});

test('the number box lets each character of a slot code like 44_1 be typed', () => {
    for (const value of ['', '4', '44', '44_', '44_1', '4____', '____']) {
        assert.equal(catalogNumberCanBeTyped(value, true), true, value);
    }
    for (const value of ['44_A', '4_5_', '4_5_6', '_'.repeat(13)]) {
        assert.equal(catalogNumberCanBeTyped(value, true), false, value);
    }
    assert.equal(catalogNumberCanBeTyped('44_1', false), false);
    assert.equal(catalogNumberCanBeTyped('1100A', false), true);
});

test('PATHFIT accepts one to seven characters while retaining the existing prefix lock', () => {
    assert.equal(courseCodeError('PATHFIT 1'), '');
    assert.equal(courseCodeError('PATHFit 2', 'PATHFit 1'), '');
    assert.equal(combineCourseCode('PATHFit', '2', 'PATHFit 1'), 'PATHFit 2');
    for (const code of ['PATHFIT 12', 'PATHFIT 123', 'PATHFIT 1100']) assert.equal(courseCodeError(code), '');
    for (const code of ['PATHFIT 12345678', 'PATHFIT 1.5', 'PATHFIT -1']) assert.ok(courseCodeError(code));
    assert.match(courseCodeError('MATH 1100', 'PATHFIT 1'), /locked/);
});

test('NSTP accepts one to seven characters while retaining the existing prefix lock', () => {
    assert.equal(courseCodeError('NSTP 1'), '');
    assert.equal(courseCodeError('NSTP 1100'), '');
    assert.equal(courseCodeError('NSTP 0010'), '');
    assert.equal(courseCodeError('NSTP 12'), '');
    assert.equal(courseCodeError('NSTP 123'), '');
    assert.equal(courseCodeError('Nstp 2', 'Nstp 1'), '');
    assert.equal(courseCodeError('Nstp 1100', 'Nstp 1'), '');
    assert.equal(courseCodeError('Nstp 2', 'Nstp 1100'), '');
    assert.equal(courseCodeError('Nstp 1101B', 'Nstp 1100B'), '');
    assert.equal(courseCodeError('Nstp 1101C', 'Nstp 1100B'), '');
    assert.equal(combineCourseCode('Nstp', '2', 'Nstp 1'), 'Nstp 2');
    assert.equal(combineCourseCode('Nstp', '1100', 'Nstp 1'), 'Nstp 1100');
    for (const code of ['NSTP 12345678', 'NSTP 1.5', 'NSTP -1']) assert.ok(courseCodeError(code));
    assert.match(courseCodeError('MATH 1100', 'NSTP 1'), /locked/);
});

test('editor separates prefix and number and combines them for the checklist', () => {
    assert.deepEqual(splitCourseCode('COMSCI 1100'), {prefix: 'COMSCI', number: '1100', suffix: ''});
    assert.equal(combineCourseCode('COMSCI', '1200', 'COMSCI 1100'), 'COMSCI 1200');
    assert.deepEqual(splitCourseCode('FTECH 4400B'), {prefix: 'FTECH', number: '4400B', suffix: ''});
    assert.deepEqual(splitCourseCode('BAFIL 4400 A'), {prefix: 'BAFIL', number: '4400', suffix: ' A'});
    assert.equal(combineCourseCode('FTECH', '4401B', 'FTECH 4400B'), 'FTECH 4401B');
    assert.equal(combineCourseCode('FTECH', '4401', 'FTECH 4400B'), 'FTECH 4401');
    assert.equal(combineCourseCode('BAFIL', '4401', 'BAFIL 4400 A'), 'BAFIL 4401 A');
    assert.equal(combineCourseCode('COMSCI', '1100A'), 'COMSCI 1100A');
    assert.equal(combineCourseCode('IT', '001', 'IT001'), 'IT001');
    assert.equal(combineCourseCode('MATH', '1100'), 'MATH 1100');
});

test('identity validation flags prefix/suffix changes, malformed numbers, and missing parts', () => {
    for (const number of ['12345678', '1100ABCD']) {
        assert.equal(courseCodeError(`COMM ${number}`), CATALOG_NUMBER_ERROR);
        assert.equal(courseCodeError(`COMM ${number}`, 'COMM 1100'), CATALOG_NUMBER_ERROR);
    }
    assert.equal(courseCodeError('COMM 0010'), '');
    assert.equal(courseCodeError('COMSCI 1200', 'COMSCI 1100'), '');
    assert.match(courseCodeError('MATH 1100', 'COMSCI 1100'), /locked/);
    assert.equal(courseCodeError('FTECH 4400C', 'FTECH 4400B'), '');
    assert.match(courseCodeError('BAFIL 4400 B', 'BAFIL 4400 A'), /locked/);
    for (const code of ['', 'MATH', '1100', 'MATH 1.5', 'MATH -1']) assert.ok(courseCodeError(code));
    assert.equal(courseCodeError('NSTP I', 'NSTP I'), '');
    assert.equal(courseCodeError('NSTP II', 'NSTP I'), '');
    assert.equal(combineCourseCode('NSTP', '1', 'NSTP I'), 'NSTP 1');
});

test('an unusual source code is kept as printed or replaced by a valid code, even when locked', () => {
    // The boxes start empty for an unusual code: left empty they keep it, typed they replace it.
    assert.equal(combineCourseCode('', '', 'CENGR 44 _4'), 'CENGR 44 _4');
    assert.equal(combineCourseCode('CENGR', '44_4', 'CENGR 44 _4'), 'CENGR 44_4');
    assert.equal(combineCourseCode('ENSCI', '1100', 'EN 5CI 1100'), 'ENSCI 1100');
    for (const locked of [true, false]) {
        assert.equal(courseCodeError('CENGR 44 _4', 'CENGR 44 _4', 'Elective slot', locked), '');
        assert.equal(courseCodeError('CENGR 44_4', 'CENGR 44 _4', 'Elective slot', locked), '');
        assert.equal(courseCodeError('ENSCI 1100', 'EN 5CI 1100', 'Checklist course', locked), '');
        assert.match(courseCodeError('CENGR 44 _5', 'CENGR 44 _4', 'Elective slot', locked), /unusual format/);
        assert.match(courseCodeError('ENSCI', 'EN 5CI 1100', 'Checklist course', locked), /unusual format/);
        assert.equal(courseCodeError('ENSCI 12345678', 'EN 5CI 1100', 'Checklist course', locked), CATALOG_NUMBER_ERROR);
        assert.match(courseCodeError('ENSCI 44_1', 'EN 5CI 1100', 'Checklist course', locked), /only for elective slots/);
    }
});

test('a prefix not yet approved can be corrected, and an unusual source code changes only to a valid code', () => {
    assert.equal(courseCodeError('ENTREP 1105', 'ENTREF 1105', 'Checklist course', false), '');
    assert.equal(courseCodeError('BAFIL 4401 B', 'BAFIL 4400 A', 'Checklist course', false), '');
    assert.equal(courseCodeError('ENTREP', 'ENTREF 1105', 'Checklist course', false), 'Enter an alphabetic prefix and a catalog number that starts with a digit.');
    assert.equal(courseCodeError('ENTREP 12345678', 'ENTREF 1105', 'Checklist course', false), CATALOG_NUMBER_ERROR);
    assert.equal(courseCodeError('PATHFIT I', 'PATHFIT I', 'Checklist course', false), '');
    assert.equal(courseCodeError('PATHFIT II', 'PATHFIT I', 'Checklist course', false), '');
    // Without the flag an original code is locked, as before.
    assert.match(courseCodeError('ENTREP 1105', 'ENTREF 1105'), /locked/);
});

test('all prefixes support one to seven letters or digits starting with a digit, including leading zeros', () => {
    for (const prefix of ['GEELC', 'COMM', 'MS', 'NSTP', 'PATHFIT']) {
        for (const number of ['1', '12', '123', '1234', '0', '00', '001', '0010', '12345', '1234567', '1100A', '4398AB', '1A2']) {
            const code = `${prefix} ${number}`;
            assert.equal(courseCodeError(code), '');
            assert.equal(courseCodeError(code, `${prefix} 1100`), '');
            assert.equal(combineCourseCode(prefix, number), code);
        }
        assert.equal(courseCodeError(`${prefix} 12345678`), CATALOG_NUMBER_ERROR);
    }
});

test('the catalog number error names the new rule', () => {
    assert.equal(CATALOG_NUMBER_ERROR, 'The catalog number must be 1 to 7 letters or digits and start with a digit, e.g. 1100 or 1100A, or a roman numeral in capitals, e.g. I or II.');
});

test('a capital roman numeral is a catalog number, as in NSTP I', () => {
    assert.deepEqual(splitCourseCode('NSTP I'), {prefix: 'NSTP', number: 'I', suffix: ''});
    assert.deepEqual(splitCourseCode('Nstp XXXVIII'), {prefix: 'Nstp', number: 'XXXVIII', suffix: ''});
    for (const code of ['NSTPI', 'CIVIL', 'NSTP i', 'NSTP IIII', 'NSTP VV', 'NSTP XL', 'NSTP IL', 'NSTP IA', 'NSTP I A']) {
        assert.equal(splitCourseCode(code), null, code);
        assert.ok(courseCodeError(code), code);
    }
    assert.equal(courseCodeError('NSTP III'), '');
    assert.equal(courseCodeError('NSTP 1100', 'NSTP I'), '');
    assert.match(courseCodeError('MATH I', 'NSTP I'), /locked/);
    assert.equal(combineCourseCode('NSTP', 'II', 'NSTP I'), 'NSTP II');
    // Typed in the prefix box, a numeral stays there (a prefix may have several words) and the code still validates.
    assert.equal(splitTypedPrefix('NSTP I'), null);
    assert.equal(splitTypedPrefix('GE ELEC IV'), null);
    assert.equal(courseCodeError(combineCourseCode('NSTP I', '')), '');
    for (const value of ['', 'I', 'II', 'III', 'IV', 'V', 'IX', 'X', 'XIV', 'XXXVIII', '1100A']) {
        assert.equal(catalogNumberCanBeTyped(value, false), true, value);
    }
    for (const value of ['i', 'IIII', 'VV', 'XL', 'IA', 'I1', 'XXXVIIII']) {
        assert.equal(catalogNumberCanBeTyped(value, false), false, value);
    }
    assert.equal(catalogNumberCanBeTyped('I', true), true);
    const box = new RegExp(`^(?:${CATALOG_NUMBER_PATTERN})$`, 'v');
    assert.ok(box.test('XXXVIII') && box.test('1100A') && !box.test('XL') && !box.test(''));
    assert.equal(ROMAN_NUMBER_PATTERN, '(?=[IVX])X{0,3}(?:IX|IV|V?I{0,3})');
});

test('an elective slot number box takes every number the check accepts, as in GE ELEC II or 4400A', () => {
    // The browser checks the box with this pattern before Save: a number the check accepts but the box refuses
    // would block Save without a message.
    const slotBox = new RegExp(`^(?:${SLOT_NUMBER_PATTERN})$`, 'v');
    for (const number of ['I', 'IV', 'XXXVIII', '1100', '4400A', '4____', '44_1', '____']) {
        assert.equal(courseCodeError(`GE ELEC ${number}`, null, 'Elective slot'), '', number);
        assert.ok(slotBox.test(number), number);
        assert.equal(catalogNumberCanBeTyped(number, true), true, number);
    }
    for (const number of ['i', 'XL', 'IIII', 'IA', '44_A']) {
        assert.equal(slotBox.test(number), false, number);
        assert.equal(catalogNumberCanBeTyped(number, true), false, number);
    }
    assert.equal(SLOT_NUMBER_ERROR, 'Use up to 12 digits and underscores for a slot placeholder, e.g. 4____ or 44_1, or a catalog number, e.g. 1100, 4400A or I.');
});
