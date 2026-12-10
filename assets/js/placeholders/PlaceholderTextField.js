// @flow
import React from 'react';
import PlaceholderInput from './PlaceholderInput';
import withFormFields from './withFormFields';
import type {FieldTypeProps} from 'sulu-admin-bundle/containers/Form/types';
import type {Field} from '../builder/types';

type Props = {...FieldTypeProps<?string>, fields: Array<Field>};

/**
 * A text line that takes placeholders, with the menu to insert them: "eekes_form_builder_placeholder_text".
 * The param "separator" keeps an inserted placeholder apart from the rest (the comma between
 * addresses), "multiline" makes it a text area.
 */
function PlaceholderTextField(props: Props) {
    const {dataPath, disabled, error, fields, onChange, onFinish, schemaOptions = {}, value} = props;
    const separator = schemaOptions.separator && typeof schemaOptions.separator.value === 'string' ? schemaOptions.separator.value : null;
    const multiline = !!(schemaOptions.multiline && schemaOptions.multiline.value);

    return (
        <PlaceholderInput
            disabled={!!disabled}
            fields={fields}
            id={dataPath}
            multiline={multiline}
            onBlur={onFinish}
            onChange={onChange}
            separator={separator}
            valid={!error}
            value={value}
        />
    );
}

export default withFormFields(PlaceholderTextField);
