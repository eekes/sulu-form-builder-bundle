// @flow
import {submissionTabs} from '../submission/tabs';

const keys = (submission) => submissionTabs(submission).map((tab) => tab.key);

describe('The tabs of the submission modal', () => {
    test('a real submission has every tab, with the number of e-mails and runs', () => {
        const tabs = submissionTabs({
            spamChecks: [{check: 'honeypot', verdict: 'passed'}],
            deliveries: [{}, {}],
            runs: [],
        });

        expect(tabs.map((tab) => tab.key)).toEqual(['answers', 'spam_checks', 'emails', 'runs']);
        expect(tabs.map((tab) => tab.count)).toEqual([null, null, 2, 0]);
    });

    test('blocked spam has no e-mails or runs', () => {
        expect(keys({spam: true, spamChecks: [{check: 'spam_rules', verdict: 'spam'}]})).toEqual(['answers', 'spam_checks']);
    });

    test('a submission from before the spam checks were kept has no spam checks tab', () => {
        expect(keys({spamChecks: [], deliveries: [], runs: []})).toEqual(['answers', 'emails', 'runs']);
        expect(keys({})).toEqual(['answers']);
    });
});
