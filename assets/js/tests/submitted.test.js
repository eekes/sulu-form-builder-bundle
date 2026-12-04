/**
 * @jest-environment jsdom
 */

/**
 * The success message of a form that was sent: one browser event, the analytics adapters the
 * server switched on, and the download of the file the form unlocks - all exactly once.
 */
const {scan, submitted} = require('../../../public/js/form-builder.js');

function render(detail, withLink = true) {
    const attribute = JSON.stringify(detail).replace(/"/g, '&quot;');

    document.body.innerHTML = `
        <div class="eekes-form-wrapper" data-eekes-form="download" data-eekes-submitted="${attribute}">
            <div class="eekes-form-success">Thanks</div>
            ${withLink ? '<a href="/media/12/download/checklist.pdf" download data-eekes-download>Download</a>' : ''}
        </div>`;

    return document.querySelector('[data-eekes-form]');
}

const detail = {
    form: 'download',
    event: 'Gated download',
    context: {download_name: 'Checklist'},
    download: '/media/12/download/checklist.pdf',
    plausible: true,
    gtm: true,
};

describe('a success message', () => {
    let clicks;

    beforeEach(() => {
        clicks = 0;
        delete window.plausible;
        delete window.dataLayer;
        HTMLAnchorElement.prototype.click = function () { clicks++; };
    });

    test('fires a browser event with the form and the context of the embed', () => {
        const element = render({...detail, plausible: false, gtm: false});
        const events = [];
        document.addEventListener('eekes-form:submitted', (event) => events.push(event.detail));

        submitted(element);

        expect(events).toEqual([{form: 'download', event: 'Gated download', context: {download_name: 'Checklist'}, download: '/media/12/download/checklist.pdf'}]);
    });

    test('passes the event on to Plausible and Google Tag Manager when switched on', () => {
        const calls = [];
        window.plausible = (...args) => calls.push(args);
        window.dataLayer = [{existing: true}];

        submitted(render(detail));

        expect(calls).toEqual([['Gated download', {props: {form: 'download', download_name: 'Checklist'}}]]);
        expect(window.dataLayer).toEqual([{existing: true}, {event: 'Gated download', eekes_form: 'download', download_name: 'Checklist'}]);
    });

    test('leaves the analytics alone when they are switched off or missing', () => {
        submitted(render({...detail, gtm: false}));

        expect(window.dataLayer).toBeUndefined();
    });

    test('starts the download of the unlocked file', () => {
        submitted(render(detail));

        expect(clicks).toBe(1);
    });

    test('does not download without a file', () => {
        submitted(render({...detail, download: null}));

        expect(clicks).toBe(0);
    });

    test('happens only once, also when the page is scanned again', () => {
        const calls = [];
        window.plausible = (...args) => calls.push(args);
        render(detail);

        scan(document);
        scan(document);

        expect(calls).toHaveLength(1);
        expect(clicks).toBe(1);
        expect(document.querySelector('[data-eekes-submitted]')).toBeNull();
    });

    test('ignores an attribute that is not JSON', () => {
        document.body.innerHTML = '<div data-eekes-submitted="{broken"></div>';

        expect(() => scan(document)).not.toThrow();
    });
});
