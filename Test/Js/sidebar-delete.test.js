/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The sidebar's delete names the status its row showed.
 *
 * The server deletes an override only while it is still in that status, so a row that was published
 * after the sidebar listed it as a draft is refused rather than taking the live content with it.
 */
var harness = require('./harness'),
    magentoStub = require('./magento-stub'),
    knockout = require('./knockout-stub');

harness.test('a confirmed delete sends the status the row showed', function () {
    var ajax = magentoStub.createAjax(),
        ko = knockout.create(),
        Sidebar = harness.loadStubbedModule('email-editor/template-sidebar.js', {
            uiComponent: magentoStub.createComponentClass(ko),
            ko: ko,
            jquery: {
                ajax: ajax.jquery.ajax,
                Deferred: magentoStub.createDeferred,
                mage: {__: magentoStub.translate}
            },
            'mage/translate': magentoStub.translate,
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/parent-resolver': {peek: function () {
                return null;
            }},
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/failure-reporter': {report: function () {}}
        }, {window: {}}),
        sidebar = Object.create(Sidebar.prototype);

    sidebar.urls = {deleteDraft: 'delete'};
    sidebar.formKey = 'key';
    sidebar.trigger = function (name, confirmation) {
        confirmation.onConfirm();
    };
    sidebar.deleteOverride({entity_id: 22, status: 'published', label: 'Spring sale'});

    harness.assertLike(ajax.last().options.data, {entity_id: 22, status: 'published', form_key: 'key'},
        'the delete request');
});
