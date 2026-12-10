// @flow
import React from 'react';
import type {ElementRef} from 'react';
import {observable} from 'mobx';
import TextEditorContainer from 'sulu-admin-bundle/containers/TextEditor';
import {userStore} from 'sulu-admin-bundle/stores';
import PlaceholderMenu from './PlaceholderMenu';
import withFormFields from './withFormFields';
import styles from './placeholders.scss';
import type {FieldTypeProps} from 'sulu-admin-bundle/containers/Form/types';
import type {Field} from '../builder/types';

type Props = {...FieldTypeProps<?string>, fields: Array<Field>};

/**
 * Sulu's text editor with the placeholder menu under it: "eekes_form_builder_placeholder_editor".
 * A placeholder goes where the cursor is in the editor, or where it last was; at the end before that.
 */
class PlaceholderEditorField extends React.Component<Props> {
    container: ?ElementRef<'div'>;
    focused: boolean = false;

    setContainer = (container: ?ElementRef<'div'>) => {
        this.container = container;
    };

    // CKEditor 5 hangs its instance on the editable element.
    get editor(): ?Object {
        const editable = this.container ? this.container.querySelector('.ck-editor__editable') : null;

        return editable ? (editable: Object).ckeditorInstance : null;
    }

    handleFocus = (event: {target: EventTarget}) => {
        const {onFocus} = this.props;

        this.focused = true;

        if (onFocus) {
            onFocus(event.target);
        }
    };

    handleSelect = (placeholder: string) => {
        const editor = this.editor;

        if (!editor) {
            return;
        }

        editor.model.change((writer) => {
            // Never in the editor yet: after the text instead of before it.
            if (!this.focused) {
                writer.setSelection(editor.model.document.getRoot(), 'end');
            }

            editor.model.insertContent(writer.createText(placeholder));
        });
        editor.editing.view.focus();
    };

    render() {
        const {disabled, fields, formInspector, onChange, onFinish, schemaOptions, value} = this.props;
        const locale = formInspector.locale ? formInspector.locale : observable.box(userStore.contentLocale);

        return (
            <div ref={this.setContainer}>
                <TextEditorContainer
                    adapter="ckeditor5"
                    disabled={!!disabled}
                    locale={locale}
                    onBlur={onFinish}
                    onChange={onChange}
                    onFocus={this.handleFocus}
                    options={schemaOptions}
                    value={value}
                />
                <div className={styles.editorBar}>
                    <PlaceholderMenu disabled={!!disabled} fields={fields} labelled={true} onSelect={this.handleSelect} />
                </div>
            </div>
        );
    }
}

export default withFormFields(PlaceholderEditorField);
