// @flow
import React from 'react';
import type {ComponentType} from 'react';
import {action, observable} from 'mobx';
import {observer} from 'mobx-react';
import {loadSharedFormFields} from '../utils/formFields';
import type {FieldTypeProps} from 'sulu-admin-bundle/containers/Form/types';
import type {Field} from '../builder/types';

/**
 * Hands a field type of a form tab the fields of that form, for its placeholder menu. The form id
 * is the "id" router attribute in every tab of a form.
 */
export default function withFormFields<T>(
    Component: ComponentType<{...FieldTypeProps<T>, fields: Array<Field>}>
): ComponentType<FieldTypeProps<T>> {
    @observer
    class WithFormFields extends React.Component<FieldTypeProps<T>> {
        @observable fields: Array<Field> = [];

        componentDidMount() {
            const {formInspector, router} = this.props;

            loadSharedFormFields(router && router.attributes ? router.attributes.id : undefined, formInspector.locale ? formInspector.locale.get() : undefined)
                .then(action((fields) => {
                    this.fields = fields;
                }))
                .catch(() => {});
        }

        render() {
            return <Component {...this.props} fields={this.fields} />;
        }
    }

    return WithFormFields;
}
