import test from 'node:test';
import assert from 'node:assert/strict';
import {prepareProgramComponents, removeProgramObjective, moveOutcomeSection, removeOutcomeSection} from '../../public/js/entry/program-outcomes.js';

const first = '11111111-1111-4111-8111-111111111111';
const second = '22222222-2222-4222-8222-222222222222';
const third = '33333333-3333-4333-8333-333333333333';

test('new forms have no predefined outcome sections', () => {
    const components = prepareProgramComponents();
    assert.deepEqual(components.programObjectives.sections, []);
    assert.deepEqual(components.programOutcomes, {});
});

test('main Program Outcomes number resumes without changing section numbers', () => {
    const components = prepareProgramComponents({}, {number: '3.1', outcome_number: '3.2', sections: [
        {id: first, number: '3.2.1', title: 'Common outcomes'},
    ]});
    assert.equal(components.programObjectives.number, '3.1');
    assert.equal(components.programObjectives.outcome_number, '3.2');
    assert.equal(components.programObjectives.sections[0].number, '3.2.1');
    assert.equal(prepareProgramComponents().programObjectives.outcome_number, '');
});

test('PEO section numbers resume as entered without changing objective labels or relationship keys', () => {
    const components = prepareProgramComponents({all_programs: [{code: 'a', statement: 'Work together.', peo_ids: [first]}]}, {
        number: '3.1.', title: 'Graduate objectives', items: [{id: first, description: 'Lead teams.'}],
    });
    assert.equal(components.programObjectives.number, '3.1.');
    assert.equal(components.programObjectives.title, 'Graduate objectives');
    assert.equal(components.programObjectives.items[0].id, first);
    assert.deepEqual(components.programOutcomes.all_programs[0].peo_ids, [first]);
    assert.equal(prepareProgramComponents().programObjectives.number, '');
    assert.equal(prepareProgramComponents().programObjectives.title, '');
    assert.equal(prepareProgramComponents({}, {title: ''}).programObjectives.title, '');
});

test('user-defined sections can be renamed, moved and removed without moving their outcomes or PEO checks', () => {
    const definitions = {sections: [
        {id: first, number: '3.2.1', title: 'General outcomes'},
        {id: second, number: '3.2.2', title: 'Discipline outcomes'},
    ]};
    const outcomes = {
        [first]: [{code: 'a', statement: 'First statement', peo_ids: [third]}],
        [second]: [{code: 'a', statement: 'Second statement', peo_ids: [third]}],
    };
    const components = prepareProgramComponents(outcomes, definitions);
    components.programObjectives.sections[0].title = 'User renamed section';
    assert.equal(moveOutcomeSection(components, first, 1), true);
    assert.deepEqual(components.programObjectives.sections.map(section => section.id), [second, first]);
    assert.equal(components.programOutcomes[first][0].statement, 'First statement');
    assert.deepEqual(components.programOutcomes[first][0].peo_ids, [third]);
    assert.equal(moveOutcomeSection(components, first, 1), false);
    assert.equal(moveOutcomeSection(components, first, 0), false);
    removeOutcomeSection(components, first);
    assert.deepEqual(components.programObjectives.sections.map(section => section.id), [second]);
    assert.equal(Object.hasOwn(components.programOutcomes, first), false);
    assert.equal(components.programOutcomes[second][0].statement, 'Second statement');
    assert.equal(definitions.sections[0].title, 'General outcomes');
    assert.deepEqual(outcomes[first][0].peo_ids, [third]);
});

test('legacy table wording is retained without inventing an outcome statement or PEOs', () => {
    const components = prepareProgramComponents({all_programs: [{code: 'c', description: 'Table wording.'}]});
    assert.equal(components.programOutcomes.all_programs[0].statement, '');
    assert.equal(components.programOutcomes.all_programs[0].description, 'Table wording.');
    assert.deepEqual(components.programOutcomes.all_programs[0].peo_ids, []);
    assert.deepEqual(components.programObjectives.items, []);
});

test('removing a PEO clears only its checks and cannot shift relationships onto a different PEO', () => {
    const initial = {all_programs: [{code: 'a', statement: 'Narrative.', description: 'Table.', peo_ids: [first, third]}]};
    const objectives = {items: [
        {id: first, description: 'First'}, {id: second, description: 'Second'}, {id: third, description: 'Third'},
    ]};
    const components = prepareProgramComponents(initial, objectives);
    removeProgramObjective(components, first);
    assert.deepEqual(components.programObjectives.items.map(item => item.id), [second, third]);
    assert.deepEqual(components.programOutcomes.all_programs[0].peo_ids, [third]);
    assert.equal(components.programOutcomes.all_programs[0].statement, 'Narrative.');
    assert.equal(components.programOutcomes.all_programs[0].description, 'Table.');
    assert.deepEqual(initial.all_programs[0].peo_ids, [first, third]);
    assert.equal(objectives.items.length, 3);
});

test('PEO counts are not fixed at five and reordered objectives retain their original relationship keys', () => {
    const items = Array.from({length: 8}, (_, index) => ({id: `${index + 1}`.padStart(8, '0') + '-1111-4111-8111-111111111111', description: `Objective ${index + 1}`}));
    const components = prepareProgramComponents({program_specific: [{code: 'm', peo_ids: [items[7].id]}]}, {items});
    components.programObjectives.items.reverse();
    assert.equal(components.programObjectives.items.length, 8);
    assert.equal(components.programObjectives.items[0].id, items[7].id);
    assert.deepEqual(components.programOutcomes.program_specific[0].peo_ids, [items[7].id]);
});
