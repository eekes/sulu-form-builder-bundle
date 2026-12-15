// @flow

/**
 * What "Add spam rule" in the modal of a submission starts from, and what it posts. Pure, so it is
 * tested without a DOM (tests/spamRule.test.js).
 *
 * The kinds an editor picks from there: a word or phrase, a whole e-mail address, or the domain of
 * one. Scripts and the link limit are only set up in Settings → Form builder spam rules.
 */
export type SpamRuleKind = 'keyword' | 'address' | 'domain';

export type SpamRuleDraft = {|kind: SpamRuleKind, value: string|};

type Answer = {+display: string, +type?: string};

const EMAIL = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const MAX_LENGTH = 255;

export function domainOf(address: string): string {
    const at = address.lastIndexOf('@');

    return (at === -1 ? address : address.slice(at + 1)).trim().toLowerCase();
}

/**
 * A word the editor selected in the answers wins; otherwise the domain of the first e-mail answer,
 * the most common reason to block a sender; otherwise an empty word.
 */
export function suggestRule(selection: ?string, answers: $ReadOnlyArray<Answer>): SpamRuleDraft {
    const selected = (selection || '').replace(/\s+/g, ' ').trim().slice(0, MAX_LENGTH);

    if (selected !== '') {
        return EMAIL.test(selected)
            ? {kind: 'address', value: selected.toLowerCase()}
            : {kind: 'keyword', value: selected};
    }

    const email = answers.find((answer) => answer.type === 'email' && EMAIL.test(answer.display.trim()));

    return email
        ? {kind: 'domain', value: domainOf(email.display)}
        : {kind: 'keyword', value: ''};
}

/**
 * Switching between an address and its domain keeps what can be kept.
 */
export function changeKind(draft: SpamRuleDraft, kind: SpamRuleKind): SpamRuleDraft {
    if (draft.kind === 'address' && kind === 'domain') {
        return {kind, value: domainOf(draft.value)};
    }

    return {kind, value: draft.value};
}

/**
 * The body of POST /form-spam-rules: an address and a domain are both an "email" rule.
 */
export function rulePayload(draft: SpamRuleDraft): {[string]: string} {
    const value = draft.value.trim();

    return draft.kind === 'keyword'
        ? {type: 'keyword', keyword: value}
        : {type: 'email', email: draft.kind === 'domain' ? domainOf(value) : value};
}
