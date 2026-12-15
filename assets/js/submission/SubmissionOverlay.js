// @flow
import React from 'react';
import classNames from 'classnames';
import {action, observable} from 'mobx';
import {observer} from 'mobx-react';
import {Button, Dialog, Icon, Input, Loader, Overlay, SingleSelect, Tabs} from 'sulu-admin-bundle/components';
import {ResourceRequester} from 'sulu-admin-bundle/services';
import {translate} from 'sulu-admin-bundle/utils';
import DeliveryList from './DeliveryList';
import RunList from './RunList';
import {changeKind, rulePayload, suggestRule} from './spamRule';
import {submissionTabs} from './tabs';
import type {SpamRuleDraft, SpamRuleKind} from './spamRule';
import styles from './submission.scss';

const VERDICT_CLASSES = {
    passed: styles.verdictPassed,
    retry: styles.verdictRetry,
    spam: styles.verdictSpam,
};

const SPAM_RULE_RESOURCE_KEY = 'eekes_form_spam_rules';

type Props = {|
    id: number | string,
    // "Add spam rule": a word or e-mail address of this submission, blocked on every form.
    mayAddSpamRule: boolean,
    mayMarkAsSpam: boolean,
    mayRelease: boolean,
    onClose: () => void,
    // It moved to the other list: spam to the submissions, or a submission to spam.
    onReleased: () => void,
    resourceKey: string,
    // Opened from the overview of every form's submissions: say which form.
    showForm: boolean,
|};

/**
 * Every answer of one submission, readable: one row per field with the label the visitor saw,
 * uploads as download links. A blocked submission also shows why it was caught and where it came
 * from, and can be released as a real one ("Not spam"); a real one can be moved to spam.
 * "Add spam rule" turns a word the editor selected in the answers, or the e-mail domain, into a
 * rule of the "Spam rules" check.
 */
@observer
class SubmissionOverlay extends React.Component<Props> {
    static defaultProps = {
        mayAddSpamRule: false,
        mayMarkAsSpam: false,
        mayRelease: false,
        onReleased: () => {},
        resourceKey: 'eekes_form_submissions',
        showForm: false,
    };

    // A plain reference: deep observability would turn the arrays into MobX arrays, which Array.isArray rejects.
    @observable.ref submission: ?Object = null;
    @observable releasing: boolean = false;
    @observable markingAsSpam: boolean = false;
    @observable.ref spamRule: ?SpamRuleDraft = null;
    @observable savingSpamRule: boolean = false;
    @observable spamRuleProblem: ?string = null;
    @observable spamRuleAdded: ?string = null;
    @observable selectedTab: string = 'answers';
    // The text the editor last selected in the answers: clicking the action may clear the selection.
    selection: string = '';

    componentDidMount() {
        const {id, resourceKey} = this.props;

        ResourceRequester.get(resourceKey, {id}).then(action((submission) => {
            this.submission = submission;
        }));
    }

    get canRelease(): boolean {
        const {submission} = this;

        return this.props.mayRelease && !!submission && submission.spam === true && submission.releasable === true;
    }

    @action handleRelease = () => {
        const {id, onClose, onReleased, resourceKey} = this.props;
        this.releasing = true;

        ResourceRequester.post(resourceKey, {}, {id, action: 'release'}).then(action(() => {
            this.releasing = false;
            onReleased();
            onClose();
        })).catch(action(() => {
            this.releasing = false;
        }));
    };

    get canMarkAsSpam(): boolean {
        const {submission} = this;

        return this.props.mayMarkAsSpam && !!submission && submission.spam !== true;
    }

    @action handleMarkAsSpam = () => {
        const {id, onClose, onReleased, resourceKey} = this.props;

        if (this.markingAsSpam) {
            return;
        }

        this.markingAsSpam = true;

        ResourceRequester.post(resourceKey, {}, {id, action: 'spam'}).then(action(() => {
            this.markingAsSpam = false;
            onReleased();
            onClose();
        })).catch(action(() => {
            this.markingAsSpam = false;
        }));
    };

    handleSelectionChange = () => {
        const selection = window.getSelection ? window.getSelection() : null;
        this.selection = selection ? selection.toString() : '';
    };

    @action handleAddSpamRule = () => {
        const {submission} = this;

        this.spamRuleProblem = null;
        this.spamRule = suggestRule(this.selection, submission ? submission.values : []);
    };

    @action handleSpamRuleKindChange = (kind: SpamRuleKind) => {
        if (this.spamRule) {
            this.spamRule = changeKind(this.spamRule, kind);
        }
    };

    @action handleSpamRuleValueChange = (value: ?string) => {
        if (this.spamRule) {
            this.spamRule = {...this.spamRule, value: value || ''};
        }
    };

    @action handleSpamRuleCancel = () => {
        this.spamRule = null;
    };

    @action handleSpamRuleConfirm = () => {
        const draft = this.spamRule;

        if (!draft || this.savingSpamRule) {
            return;
        }

        this.savingSpamRule = true;
        this.spamRuleProblem = null;

        ResourceRequester.post(SPAM_RULE_RESOURCE_KEY, rulePayload(draft)).then(action((rule) => {
            this.savingSpamRule = false;
            this.spamRule = null;
            this.spamRuleAdded = rule.value;
        })).catch((error) => {
            // Sulu's requester rejects with the response itself; its body says what is wrong.
            const reason = error && typeof error.json === 'function'
                ? error.json().then((body) => body && body.detail ? body.detail : null, () => null)
                : Promise.resolve(null);

            reason.then(action((message) => {
                this.savingSpamRule = false;
                this.spamRuleProblem = message || translate('eekes_form_builder.spam_rule_invalid.keyword');
            }));
        });
    };

    // In a toolbar above the facts, not in the footer: Sulu's overlay puts footer actions against
    // each other, and the footer keeps the one thing that closes it, "Not spam".
    renderToolbar() {
        const mayAddSpamRule = this.props.mayAddSpamRule && !!this.submission;

        if (!this.canMarkAsSpam && !mayAddSpamRule) {
            return null;
        }

        return (
            <div className={styles.toolbar}>
                {mayAddSpamRule &&
                    <Button icon="su-plus" onClick={this.handleAddSpamRule} size="small" skin="secondary">
                        {translate('eekes_form_builder.add_spam_rule')}
                    </Button>
                }
                {this.canMarkAsSpam &&
                    <Button icon="su-ban" onClick={this.handleMarkAsSpam} size="small" skin="secondary">
                        {translate('eekes_form_builder.mark_as_spam')}
                    </Button>
                }
            </div>
        );
    }

    renderFact(label: string, value: React$Node) {
        return (
            <div className={styles.fact}>
                <dt>{label}</dt>
                <dd>{value}</dd>
            </div>
        );
    }

    renderSpamRuleDialog() {
        const {spamRule} = this;

        return (
            <Dialog
                cancelText={translate('sulu_admin.cancel')}
                confirmDisabled={!spamRule || spamRule.value.trim() === ''}
                confirmLoading={this.savingSpamRule}
                confirmText={translate('eekes_form_builder.add_spam_rule')}
                onCancel={this.handleSpamRuleCancel}
                onConfirm={this.handleSpamRuleConfirm}
                open={!!spamRule}
                title={translate('eekes_form_builder.add_spam_rule')}
            >
                {spamRule &&
                    <div className={styles.spamRule}>
                        <p>{translate('eekes_form_builder.spam_rule_from_submission_info')}</p>
                        <SingleSelect onChange={this.handleSpamRuleKindChange} value={spamRule.kind}>
                            <SingleSelect.Option value="keyword">
                                {translate('eekes_form_builder.spam_rule_type.keyword')}
                            </SingleSelect.Option>
                            <SingleSelect.Option value="address">
                                {translate('eekes_form_builder.spam_rule_kind.address')}
                            </SingleSelect.Option>
                            <SingleSelect.Option value="domain">
                                {translate('eekes_form_builder.spam_rule_kind.domain')}
                            </SingleSelect.Option>
                        </SingleSelect>
                        <Input onChange={this.handleSpamRuleValueChange} value={spamRule.value} />
                        {this.spamRuleProblem && <p className={styles.spamRuleProblem}>{this.spamRuleProblem}</p>}
                    </div>
                }
            </Dialog>
        );
    }

    @action handleTabSelect = (index: number) => {
        const tabs = this.submission ? submissionTabs(this.submission) : [];

        if (tabs[index]) {
            this.selectedTab = tabs[index].key;
        }
    };

    renderTabs(submission: Object) {
        const tabs = submissionTabs(submission);
        const selectedIndex = Math.max(0, tabs.findIndex((tab) => tab.key === this.selectedTab));

        return (
            <React.Fragment>
                <Tabs className={styles.tabs} onSelect={this.handleTabSelect} selectedIndex={selectedIndex} type="nested">
                    {tabs.map((tab) => (
                        <Tabs.Tab key={tab.key}>
                            {translate(tab.title) + (tab.count ? ' (' + tab.count + ')' : '')}
                        </Tabs.Tab>
                    ))}
                </Tabs>
                <div className={styles.panel}>
                    {this.renderPanel(tabs[selectedIndex].key, submission)}
                </div>
            </React.Fragment>
        );
    }

    renderPanel(tab: string, submission: Object) {
        switch (tab) {
            case 'spam_checks':
                return (
                    <ul className={styles.runs}>
                        {submission.spamChecks.map((outcome) => (
                            <li className={styles.run} key={outcome.check}>
                                <div className={styles.runHeader}>
                                    <span className={classNames(styles.status, VERDICT_CLASSES[outcome.verdict])}>
                                        {translate('eekes_form_builder.spam_check_verdict.' + outcome.verdict)}
                                    </span>
                                    <span className={styles.runTitle}>{outcome.title}</span>
                                    {outcome.score !== null && outcome.score !== undefined &&
                                        <span className={styles.runMeta}>
                                            {translate('eekes_form_builder.spam_score')}: {outcome.score}
                                        </span>
                                    }
                                </div>
                                {outcome.message && <p className={styles.runMessage}>{outcome.message}</p>}
                            </li>
                        ))}
                    </ul>
                );
            case 'emails':
                return <DeliveryList deliveries={submission.deliveries} />;
            case 'runs':
                return <RunList runs={submission.runs} />;
            default:
                return (
                    <React.Fragment>
                        {submission.spam && submission.values.length === 0 &&
                            <p className={styles.empty}>{translate('eekes_form_builder.spam_without_answers')}</p>
                        }
                        <table className={styles.values}>
                            <tbody>
                                {submission.values.map((value) => (
                                    <tr key={value.key}>
                                        <th>{value.label}</th>
                                        <td>
                                            {value.files.length > 0
                                                ? value.files.map((file, index) => (file.url
                                                    ? (
                                                        <a className={styles.file} download={file.name} href={file.url} key={file.url}>
                                                            <Icon name="su-download" /> {file.name}
                                                        </a>
                                                    )
                                                    // Spam moved there by hand: kept, but not handed out.
                                                    : <span className={styles.file} key={index}>{file.name}</span>
                                                ))
                                                : (value.display !== ''
                                                    ? <span className={styles.display}>{value.display}</span>
                                                    : <em className={styles.empty}>{translate('eekes_form_builder.no_answer')}</em>)
                                            }
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>

                        {Array.isArray(submission.context) && submission.context.length > 0 &&
                            <section className={styles.section}>
                                <h3>{translate('eekes_form_builder.embed_context')}</h3>
                                <table className={styles.values}>
                                    <tbody>
                                        {submission.context.map((item) => (
                                            <tr key={item.key}>
                                                <th>{item.key}</th>
                                                <td><span className={styles.display}>{item.value}</span></td>
                                            </tr>
                                        ))}
                                    </tbody>
                                </table>
                            </section>
                        }
                    </React.Fragment>
                );
        }
    }

    renderDate(value: string): string {
        const date = new Date(value);

        return isNaN(date.getTime()) ? value : date.toLocaleString();
    }

    render() {
        const {onClose, showForm} = this.props;
        const {submission} = this;

        return (
            <Overlay
                confirmLoading={this.releasing}
                confirmText={this.canRelease ? translate('eekes_form_builder.not_spam') : undefined}
                onClose={onClose}
                onConfirm={this.canRelease ? this.handleRelease : undefined}
                open={true}
                size="large"
                title={translate(submission && submission.spam ? 'eekes_form_builder.blocked_submission' : 'eekes_form_builder.submission')
                    + (submission ? ' #' + submission.id : '')}
            >
                <div className={styles.content} onKeyUp={this.handleSelectionChange} onMouseUp={this.handleSelectionChange}>
                    {!submission && <Loader />}
                    {submission &&
                        <React.Fragment>
                            <div className={styles.summary}>
                                <dl className={styles.facts}>
                                    {showForm && this.renderFact(translate('eekes_form_builder.form'), submission.formTitle)}
                                    {this.renderFact(translate('eekes_form_builder.submitted_at'), this.renderDate(submission.createdAt))}
                                    {this.renderFact(translate('eekes_form_builder.language'), submission.locale.toUpperCase())}
                                    {submission.url && this.renderFact(
                                        translate('eekes_form_builder.sent_from'),
                                        <a href={submission.url} rel="noopener noreferrer" target="_blank">{submission.url}</a>
                                    )}
                                </dl>
                                {this.renderToolbar()}
                            </div>

                            {submission.spam &&
                                <div className={styles.verdict}>
                                    <div className={styles.verdictReason}>
                                        <Icon className={styles.verdictIcon} name="su-ban" />
                                        <div>
                                            <strong>{submission.spamReason}</strong>
                                            <div className={styles.verdictCheck}>
                                                {translate('eekes_form_builder.spam_check')}: {submission.spamCheck}
                                                {submission.spamScore !== null && submission.spamScore !== undefined &&
                                                    <span> · {translate('eekes_form_builder.spam_score')}: {submission.spamScore}</span>
                                                }
                                            </div>
                                        </div>
                                    </div>
                                    {(submission.ipAddress || submission.userAgent) &&
                                        <dl className={styles.verdictMeta}>
                                            {submission.ipAddress && this.renderFact(translate('eekes_form_builder.ip_address'), submission.ipAddress)}
                                            {submission.userAgent && this.renderFact(translate('eekes_form_builder.user_agent'), submission.userAgent)}
                                        </dl>
                                    }
                                </div>
                            }

                            {this.spamRuleAdded &&
                                <p className={styles.notice}>
                                    {translate('eekes_form_builder.spam_rule_added', {rule: this.spamRuleAdded})}
                                </p>
                            }

                            {this.canRelease &&
                                <p className={styles.notice}>
                                    {translate(submission.markedByHand ? 'eekes_form_builder.not_spam_by_hand_info' : 'eekes_form_builder.not_spam_info')}
                                </p>
                            }

                            {this.renderTabs(submission)}
                        </React.Fragment>
                    }
                </div>
                {this.renderSpamRuleDialog()}
            </Overlay>
        );
    }
}

export default SubmissionOverlay;
