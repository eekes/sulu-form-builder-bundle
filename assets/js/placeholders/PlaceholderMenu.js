// @flow
import React from 'react';
import type {ElementRef} from 'react';
import {action, computed, observable} from 'mobx';
import {observer} from 'mobx-react';
import {Popover} from 'sulu-admin-bundle/components';
import {translate} from 'sulu-admin-bundle/utils';
import {filterPlaceholders, placeholderGroups, token} from './placeholders';
import styles from './placeholders.scss';
import type {PlaceholderItem} from './placeholders';

type Props = {|
    disabled?: boolean,
    fields: Array<{key: string, label: string}>,
    // Shows the button with its label instead of as a small icon button, e.g. under an editor.
    labelled?: boolean,
    // Called before the menu opens, so the field can remember where its cursor was.
    onOpen?: () => void,
    onSelect: (placeholder: string) => void,
|};

/**
 * A button that opens the placeholders of a form, searchable: the answers first, then the values
 * every submission knows. Picking one hands its "{{ key }}" to the field, which puts it at the cursor.
 */
@observer
class PlaceholderMenu extends React.Component<Props> {
    @observable open: boolean = false;
    @observable query: string = '';
    @observable active: number = 0;
    @observable button: ?ElementRef<'button'>;

    @computed get groups() {
        const {fields} = this.props;

        return filterPlaceholders(
            placeholderGroups(fields, (key) => translate('eekes_form_builder.placeholder.' + key)),
            this.query
        );
    }

    @computed get items(): Array<PlaceholderItem> {
        return this.groups.reduce((items, group) => items.concat(group.items), []);
    }

    @action setButton = (button: ?ElementRef<'button'>) => {
        this.button = button;
    };

    // Keeps the focus, and with it the cursor, in the field the placeholder is meant for.
    handleButtonMouseDown = (event: SyntheticMouseEvent<HTMLButtonElement>) => {
        event.preventDefault();
    };

    @action handleButtonClick = () => {
        const {onOpen} = this.props;

        if (!this.open && onOpen) {
            onOpen();
        }

        this.open = !this.open;
        this.query = '';
        this.active = 0;
    };

    @action handleClose = () => {
        this.open = false;
    };

    @action handleQueryChange = (event: SyntheticInputEvent<HTMLInputElement>) => {
        this.query = event.target.value;
        this.active = 0;
    };

    @action handleKeyDown = (event: SyntheticKeyboardEvent<HTMLInputElement>) => {
        const count = this.items.length;

        if (event.key === 'ArrowDown' && count > 0) {
            event.preventDefault();
            this.active = (this.active + 1) % count;
        } else if (event.key === 'ArrowUp' && count > 0) {
            event.preventDefault();
            this.active = (this.active - 1 + count) % count;
        } else if (event.key === 'Enter') {
            event.preventDefault();

            if (this.items[this.active]) {
                this.select(this.items[this.active].token);
            }
        } else if (event.key === 'Escape') {
            event.preventDefault();
            this.open = false;
        }
    };

    @action select(placeholder: string) {
        const {onSelect} = this.props;

        this.open = false;
        onSelect(placeholder);
    }

    renderItem(item: PlaceholderItem) {
        const index = this.items.indexOf(item);

        return (
            <li key={item.key}>
                <button
                    className={index === this.active ? styles.active : undefined}
                    onClick={() => this.select(item.token)}
                    onMouseEnter={action(() => this.active = index)}
                    type="button"
                >
                    <span className={styles.label}>{item.label}</span>
                    <code>{item.token}</code>
                </button>
            </li>
        );
    }

    render() {
        const {disabled, labelled} = this.props;
        const title = translate('eekes_form_builder.insert_placeholder');

        return (
            <>
                <button
                    aria-expanded={this.open}
                    aria-haspopup="listbox"
                    aria-label={title}
                    className={labelled ? styles.labelledTrigger : styles.trigger}
                    disabled={disabled}
                    onClick={this.handleButtonClick}
                    onMouseDown={this.handleButtonMouseDown}
                    ref={this.setButton}
                    title={title}
                    type="button"
                >
                    <span className={styles.braces}>{'{ }'}</span>
                    {labelled && <span>{title}</span>}
                </button>
                <Popover anchorElement={this.button} horizontalAnchorMode="right" onClose={this.handleClose} open={this.open && !!this.button}>
                    {(setPopoverRef, style) => (
                        <div className={styles.menu} ref={setPopoverRef} style={style}>
                            <input
                                autoFocus={true}
                                className={styles.search}
                                onChange={this.handleQueryChange}
                                onKeyDown={this.handleKeyDown}
                                placeholder={translate('eekes_form_builder.placeholder_search')}
                                type="text"
                                value={this.query}
                            />
                            <div className={styles.list} role="listbox">
                                {this.groups.map((group) => (
                                    <section key={group.key}>
                                        <h4>{translate('eekes_form_builder.placeholder_group.' + group.key)}</h4>
                                        <ul>{group.items.map((item) => this.renderItem(item))}</ul>
                                    </section>
                                ))}
                                {this.items.length === 0 && <p className={styles.empty}>{translate('eekes_form_builder.placeholder_none')}</p>}
                            </div>
                            <p className={styles.context}>
                                {translate('eekes_form_builder.placeholder_context', {placeholder: token('context.key')})}
                            </p>
                        </div>
                    )}
                </Popover>
            </>
        );
    }
}

export default PlaceholderMenu;
