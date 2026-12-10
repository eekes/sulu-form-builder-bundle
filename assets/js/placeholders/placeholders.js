// @flow
import stripTags from '../utils/stripTags';

/**
 * The values every submission knows besides the answers, as PlaceholderRenderer replaces them.
 */
export const GENERAL_PLACEHOLDERS = ['form_title', 'url', 'date', 'locale'];

export type PlaceholderItem = {|
    key: string,
    label: string,
    token: string,
|};

export type PlaceholderGroup = {|
    items: Array<PlaceholderItem>,
    key: 'answers' | 'submission',
|};

export function token(key: string): string {
    return '{{ ' + key + ' }}';
}

/**
 * The placeholders of a form: one per answer, then the general ones. An answer wins over a general
 * name when a field has that key, so that general one is left out, as the server does.
 */
export function placeholderGroups(
    fields: Array<{key: string, label: string}>,
    generalLabel: (key: string) => string
): Array<PlaceholderGroup> {
    const answers = fields
        .filter((field) => field.key)
        .map((field) => ({key: field.key, label: stripTags(field.label) || field.key, token: token(field.key)}));
    const answerKeys = answers.map((item) => item.key);
    const general = GENERAL_PLACEHOLDERS
        .filter((key) => !answerKeys.includes(key))
        .map((key) => ({key, label: generalLabel(key), token: token(key)}));

    return [{key: 'answers', items: answers}, {key: 'submission', items: general}].filter((group) => group.items.length > 0);
}

/**
 * The groups with only the placeholders whose label or key holds the query, empty groups left out.
 */
export function filterPlaceholders(groups: Array<PlaceholderGroup>, query: string): Array<PlaceholderGroup> {
    const needle = query.trim().toLowerCase();

    if (needle === '') {
        return groups;
    }

    return groups
        .map((group) => ({
            ...group,
            items: group.items.filter((item) => item.label.toLowerCase().includes(needle) || item.key.toLowerCase().includes(needle)),
        }))
        .filter((group) => group.items.length > 0);
}

/**
 * The value with the text put in place of the selection, and where the caret goes after it. With
 * a separator (the comma between addresses), the text is kept apart from what is around it.
 */
export function insertText(
    value: ?string,
    start: ?number,
    end: ?number,
    text: string,
    separator: ?string = null
): {caret: number, value: string} {
    const current = value || '';
    const from = start === null || start === undefined ? current.length : Math.min(start, current.length);
    const to = end === null || end === undefined ? from : Math.max(from, Math.min(end, current.length));
    let before = current.substring(0, from);
    let after = current.substring(to);
    let inserted = text;

    if (separator) {
        if (before.trim() !== '' && !before.trim().endsWith(separator)) {
            before = before.replace(/\s+$/, '');
            inserted = separator + ' ' + inserted;
        } else if (before !== '' && !before.endsWith(' ')) {
            inserted = ' ' + inserted;
        }

        if (after.trim() !== '' && !after.trim().startsWith(separator)) {
            after = after.replace(/^\s+/, '');
            inserted = inserted + separator + ' ';
        }
    }

    return {caret: before.length + inserted.length, value: before + inserted + after};
}
