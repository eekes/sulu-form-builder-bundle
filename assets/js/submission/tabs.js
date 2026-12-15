// @flow

export type SubmissionTab = {|
    // How many items the tab holds, shown next to its title; null for none.
    count: ?number,
    key: 'answers' | 'spam_checks' | 'emails' | 'runs',
    title: string,
|};

/**
 * The tabs of the submission modal. Answers always; the others only when the API sends them: the
 * spam checks when the form has any (old submissions have none), the e-mails and runs only for real
 * submissions, because spam sends nothing.
 */
export function submissionTabs(submission: Object): Array<SubmissionTab> {
    const tabs = [{key: 'answers', title: 'eekes_form_builder.answers', count: null}];

    if (Array.isArray(submission.spamChecks) && submission.spamChecks.length > 0) {
        tabs.push({key: 'spam_checks', title: 'eekes_form_builder.spam_checks', count: null});
    }

    if (Array.isArray(submission.deliveries)) {
        tabs.push({key: 'emails', title: 'eekes_form_builder.emails', count: submission.deliveries.length});
    }

    if (Array.isArray(submission.runs)) {
        tabs.push({key: 'runs', title: 'eekes_form_builder.runs', count: submission.runs.length});
    }

    return tabs;
}
