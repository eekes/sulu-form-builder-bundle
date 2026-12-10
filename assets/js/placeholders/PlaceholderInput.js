// @flow
import React from 'react';
import type {ElementRef} from 'react';
import {Input} from 'sulu-admin-bundle/components';
import TextArea from 'sulu-admin-bundle/components/TextArea';
import PlaceholderMenu from './PlaceholderMenu';
import {insertText} from './placeholders';
import styles from './placeholders.scss';

type Props = {|
    disabled?: boolean,
    fields: Array<{key: string, label: string}>,
    id?: string,
    multiline?: boolean,
    onBlur?: () => void,
    onChange: (value: ?string) => void,
    placeholder?: string,
    // Keeps an inserted placeholder apart from what is around it, e.g. "," between addresses.
    separator?: ?string,
    valid?: boolean,
    value: ?string,
|};

/**
 * A text field with the placeholder menu next to it. A placeholder goes where the cursor was, or
 * at the end when the field was never focused.
 */
export default class PlaceholderInput extends React.Component<Props> {
    container: ?ElementRef<'div'>;
    selection: ?{end: ?number, start: ?number} = null;

    setContainer = (container: ?ElementRef<'div'>) => {
        this.container = container;
    };

    get element(): ?(HTMLInputElement | HTMLTextAreaElement) {
        const element = this.container ? this.container.querySelector('input, textarea') : null;

        return element instanceof HTMLInputElement || element instanceof HTMLTextAreaElement ? element : null;
    }

    handleOpen = () => {
        const element = this.element;

        this.selection = element && element === document.activeElement
            ? {start: element.selectionStart, end: element.selectionEnd}
            : null;
    };

    handleSelect = (placeholder: string) => {
        const {onBlur, onChange, separator, value} = this.props;
        const {start, end} = this.selection || {start: null, end: null};
        const result = insertText(value, start, end, placeholder, separator);

        onChange(result.value);

        if (onBlur) {
            onBlur();
        }

        // After React rendered the new value: back in the field, the cursor after the placeholder.
        window.requestAnimationFrame(() => {
            const element = this.element;

            if (element) {
                element.focus();
                element.setSelectionRange(result.caret, result.caret);
            }
        });
    };

    render() {
        const {disabled, fields, id, multiline, onBlur, onChange, placeholder, valid, value} = this.props;

        return (
            <div className={multiline ? styles.multiline : styles.inline}>
                <div className={styles.input} ref={this.setContainer}>
                    {multiline
                        ? <TextArea disabled={!!disabled} id={id} onBlur={onBlur} onChange={onChange} placeholder={placeholder} valid={valid !== false} value={value} />
                        : <Input disabled={!!disabled} id={id} onBlur={onBlur} onChange={onChange} placeholder={placeholder} valid={valid !== false} value={value} />
                    }
                </div>
                <PlaceholderMenu disabled={disabled} fields={fields} onOpen={this.handleOpen} onSelect={this.handleSelect} />
            </div>
        );
    }
}
