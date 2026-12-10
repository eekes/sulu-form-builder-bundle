// @flow
import {filterPlaceholders, insertText, placeholderGroups} from '../placeholders/placeholders';

const label = (key) => 'general ' + key;

describe('the placeholders of a form', () => {
    test('are its answers, then the general values', () => {
        const groups = placeholderGroups([{key: 'email', label: '<p>E-mail</p>'}, {key: 'topic', label: ''}], label);

        expect(groups).toEqual([
            {key: 'answers', items: [
                {key: 'email', label: 'E-mail', token: '{{ email }}'},
                {key: 'topic', label: 'topic', token: '{{ topic }}'},
            ]},
            {key: 'submission', items: [
                {key: 'form_title', label: 'general form_title', token: '{{ form_title }}'},
                {key: 'url', label: 'general url', token: '{{ url }}'},
                {key: 'date', label: 'general date', token: '{{ date }}'},
                {key: 'locale', label: 'general locale', token: '{{ locale }}'},
            ]},
        ]);
    });

    test('leave out a general value a field overrides, as the server does', () => {
        const groups = placeholderGroups([{key: 'locale', label: 'Language'}], label);

        expect(groups[1].items.map((item) => item.key)).toEqual(['form_title', 'url', 'date']);
    });

    test('without fields are only the general values', () => {
        expect(placeholderGroups([], label).map((group) => group.key)).toEqual(['submission']);
    });

    test('are found by label or key, case ignored', () => {
        const groups = placeholderGroups([{key: 'first_name', label: 'First name'}, {key: 'email', label: 'Mail'}], label);

        expect(filterPlaceholders(groups, ' FIRST').map((group) => group.items.map((item) => item.key))).toEqual([['first_name']]);
        expect(filterPlaceholders(groups, 'email').map((group) => group.items.map((item) => item.key))).toEqual([['email']]);
        expect(filterPlaceholders(groups, 'url').map((group) => group.key)).toEqual(['submission']);
        expect(filterPlaceholders(groups, 'nothing')).toEqual([]);
        expect(filterPlaceholders(groups, '')).toBe(groups);
    });
});

describe('inserting a placeholder', () => {
    test('replaces the selection and puts the caret after it', () => {
        expect(insertText('Hello you!', 6, 9, '{{ name }}')).toEqual({value: 'Hello {{ name }}!', caret: 16});
    });

    test('without a cursor goes at the end', () => {
        expect(insertText('Website: ', null, null, '{{ topic }}')).toEqual({value: 'Website: {{ topic }}', caret: 20});
        expect(insertText(null, undefined, undefined, '{{ topic }}')).toEqual({value: '{{ topic }}', caret: 11});
    });

    test('in a list of addresses adds the comma it needs', () => {
        expect(insertText('info@example.com', 16, 16, '{{ email }}', ',').value).toBe('info@example.com, {{ email }}');
        expect(insertText('info@example.com, ', 18, 18, '{{ email }}', ',').value).toBe('info@example.com, {{ email }}');
        expect(insertText('info@example.com,', 17, 17, '{{ email }}', ',').value).toBe('info@example.com, {{ email }}');
        expect(insertText('info@example.com', 0, 0, '{{ email }}', ',').value).toBe('{{ email }}, info@example.com');
        expect(insertText('', 0, 0, '{{ email }}', ',').value).toBe('{{ email }}');
    });
});
