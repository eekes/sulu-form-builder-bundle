// @flow
import {changeKind, domainOf, rulePayload, suggestRule} from '../submission/spamRule';

const answers = [
    {type: 'text', display: 'Jane'},
    {type: 'email', display: 'Bot@Mail.Example.RU'},
    {type: 'textarea', display: 'Cheap pills'},
];

describe('"Add spam rule" in the modal of a submission', () => {
    test('starts from the word the editor selected', () => {
        expect(suggestRule('  cheap\n pills ', answers)).toEqual({kind: 'keyword', value: 'cheap pills'});
    });

    test('takes a selected e-mail address as an address', () => {
        expect(suggestRule('Bot@Example.com', answers)).toEqual({kind: 'address', value: 'bot@example.com'});
    });

    test('without a selection, starts from the domain of the first e-mail answer', () => {
        expect(suggestRule('', answers)).toEqual({kind: 'domain', value: 'mail.example.ru'});
        expect(suggestRule(null, answers)).toEqual({kind: 'domain', value: 'mail.example.ru'});
    });

    test('without a selection or an e-mail answer, starts from an empty word', () => {
        expect(suggestRule('', [{type: 'email', display: ''}, {type: 'text', display: 'x@y.z'}])).toEqual({kind: 'keyword', value: ''});
    });

    test('keeps a selection within the length of a rule', () => {
        expect(suggestRule('a'.repeat(300), []).value).toHaveLength(255);
    });

    test('turns an address into its domain when switching to a domain', () => {
        expect(changeKind({kind: 'address', value: 'bot@example.com'}, 'domain')).toEqual({kind: 'domain', value: 'example.com'});
        expect(changeKind({kind: 'domain', value: 'example.com'}, 'keyword')).toEqual({kind: 'keyword', value: 'example.com'});
    });

    test('posts a word as a keyword rule and an address or a domain as an e-mail rule', () => {
        expect(rulePayload({kind: 'keyword', value: ' casino* '})).toEqual({type: 'keyword', keyword: 'casino*'});
        expect(rulePayload({kind: 'address', value: 'bot@example.com'})).toEqual({type: 'email', email: 'bot@example.com'});
        expect(rulePayload({kind: 'domain', value: 'bot@example.com'})).toEqual({type: 'email', email: 'example.com'});
    });

    test('reads the domain of an address', () => {
        expect(domainOf('A@B.Example.com ')).toBe('b.example.com');
        expect(domainOf('example.com')).toBe('example.com');
    });
});
