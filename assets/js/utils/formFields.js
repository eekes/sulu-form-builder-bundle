// @flow
import {ResourceRequester} from 'sulu-admin-bundle/services';
import fieldTypeStore from '../builder/fieldTypeStore';
import {normalize} from '../builder/model';
import type {Field} from '../builder/types';

const FORMS_RESOURCE_KEY = 'eekes_forms';

/**
 * The fields that collect an answer, of the form whose tabs are open: the form id is the "id"
 * router attribute in every tab of a form. Used wherever a tab other than the builder refers to
 * fields - conditions of a notification, the mapping of an integration flow.
 */
export default function loadFormFields(formId: mixed, locale: ?string): Promise<Array<Field>> {
    if (!formId) {
        return Promise.resolve([]);
    }

    return Promise.all([fieldTypeStore.load(), ResourceRequester.get(FORMS_RESOURCE_KEY, {id: formId, locale})])
        .then(([, form]) => {
            const inputTypes = fieldTypeStore.inputTypes;

            return normalize(form.builder).steps
                .reduce((fields, step) => fields.concat(step.fields), [])
                .filter((field) => inputTypes.includes(field.type));
        });
}

const shared: Map<string, {at: number, promise: Promise<Array<Field>>}> = new Map();
const SHARED_FOR_MS = 5000;

/**
 * The same as loadFormFields, but the fields of one tab ask only once while it opens: a
 * notification has a placeholder menu on six fields. Kept for a few seconds, so a change in the
 * builder shows up when the tab opens the next time.
 */
export function loadSharedFormFields(formId: mixed, locale: ?string): Promise<Array<Field>> {
    const key = String(formId) + '|' + String(locale);
    const now = Date.now();
    const cached = shared.get(key);

    if (cached && now - cached.at < SHARED_FOR_MS) {
        return cached.promise;
    }

    const promise = loadFormFields(formId, locale);
    shared.set(key, {at: now, promise});

    return promise;
}
