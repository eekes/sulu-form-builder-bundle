// @flow
import React from 'react';
import {action, observable} from 'mobx';
import {AbstractListItemAction} from 'sulu-admin-bundle/views';
import SubmissionOverlay from './SubmissionOverlay';

/**
 * The eye in front of every row of the submissions list, and of the list of blocked submissions:
 * opens the submission in a modal instead of yet another page. The list it belongs to decides
 * which resource is loaded; the "mayRelease" option (set by FormAdmin) offers "Not spam",
 * "mayMarkAsSpam" offers moving a submission to spam, "mayAddSpamRule" adding a spam rule from
 * it, and "showForm" (the overview of every form's submissions) names the form it belongs to.
 */
export default class ShowSubmissionItemAction extends AbstractListItemAction {
    @observable openId: ?(number | string) = null;

    getNode() {
        if (this.openId === null || this.openId === undefined) {
            return null;
        }

        return (
            <SubmissionOverlay
                id={this.openId}
                key="eekes_form_builder.show_submission"
                mayAddSpamRule={this.options.mayAddSpamRule === true}
                mayMarkAsSpam={this.options.mayMarkAsSpam === true}
                mayRelease={this.options.mayRelease === true}
                onClose={this.handleClose}
                onReleased={this.handleReleased}
                resourceKey={this.listStore.resourceKey}
                showForm={this.options.showForm === true}
            />
        );
    }

    getItemActionConfig() {
        return {
            icon: 'su-eye',
            onClick: this.handleClick,
            disabled: false,
        };
    }

    @action handleClick = (id: number | string) => {
        this.openId = id;
    };

    @action handleClose = () => {
        this.openId = null;
    };

    handleReleased = () => {
        // It moved to the other list: released to the real ones, or moved to spam.
        this.listStore.reload();
    };
}
