// @flow
import {
    CONTEXT_CHOICE,
    addRule,
    contextField,
    contextKey,
    emptyCondition,
    fieldChoice,
    fieldsOf,
    isContextField,
    isSetMet,
    normalizeSet,
    removeRule,
    setMatch,
    updateRule,
} from '../builder/conditions';

const {isSetMet: websiteIsSetMet} = require('../../../public/js/form-builder.js');

const set = {
    match: 'any',
    rules: [
        {field: 'topic', operator: 'equals', value: 'sales'},
        {match: 'all', rules: [{field: 'topic', operator: 'equals', value: 'other'}, {field: 'email', operator: 'contains', value: '@acme'}]},
    ],
};

test.each([
    [{topic: 'sales'}, true],
    [{topic: 'other', email: 'jane@acme.com'}, true],
    [{topic: 'other', email: 'jane@example.com'}, false],
    [{topic: 'support'}, false],
])('The admin preview and the website script agree on %p', (values, met) => {
    expect(isSetMet(set, values)).toBe(met);
    expect(websiteIsSetMet(set, values)).toBe(met);
});

test('No set means always', () => {
    expect(isSetMet(null, {})).toBe(true);
    expect(websiteIsSetMet(null, {})).toBe(true);
});

test('The website script also reads a single condition', () => {
    expect(websiteIsSetMet({field: 'topic', operator: 'filled'}, {topic: 'x'})).toBe(true);
});

test('Rules are added, changed and removed without touching the original', () => {
    let value = addRule(null, emptyCondition('topic'));
    expect(value).toEqual({match: 'all', rules: [{field: 'topic', operator: 'equals', value: ''}]});

    value = updateRule(value, 0, {field: 'topic', operator: 'filled', value: ''});
    value = setMatch(addRule(value, {match: 'any', rules: [emptyCondition('email')]}), 'any');
    expect(fieldsOf(value)).toEqual(['topic', 'email']);

    expect(removeRule(removeRule(value, 1) || value, 0)).toBeNull();
});

test('A set without rules or with junk is normalized', () => {
    expect(normalizeSet(null)).toBeNull();
    expect(normalizeSet({match: 'weird', rules: [{field: 'a', operator: 'filled'}, 'junk']})).toEqual({match: 'all', rules: [{field: 'a', operator: 'filled'}]});
});

describe('a condition on the context of the embed', () => {
    test('is recognised by its prefix and shown as "a context value"', () => {
        expect(isContextField('context.download_name')).toBe(true);
        expect(isContextField('locale')).toBe(false);
        expect(isContextField(null)).toBe(false);
        expect(fieldChoice('context.download_name')).toBe(CONTEXT_CHOICE);
        expect(fieldChoice('locale')).toBe('locale');
        expect(fieldChoice('')).toBeNull();
    });

    test('keeps the key the editor typed, as a context key may hold it', () => {
        expect(contextKey('context.download_name')).toBe('download_name');
        expect(contextKey('email')).toBe('');
        expect(contextField('download name!')).toBe('context.download_name_');
        expect(contextField('')).toBe('context.');
    });
});
