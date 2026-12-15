/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The sidebar's switch asks for the state opposite to the one its row shows.
 *
 * The server sets the state it is asked for rather than turning the stored one around, so a row
 * shown with an out-of-date state is put where the administrator meant, not flipped twice.
 */
var harness = require('./harness'),
    magentoStub = require('./magento-stub'),
    knockout = require('./knockout-stub');

[
    ['a switched-off row is asked to be switched on', false, 1],
    ['a switched-on row is asked to be switched off', true, 0]
].forEach(function (row) {
    harness.test(row[0], function () {
        var ajax = magentoStub.createAjax(),
            ko = knockout.create(),
            Sidebar = harness.loadStubbedModule('email-editor/template-sidebar.js', {
                uiComponent: magentoStub.createComponentClass(ko),
                ko: ko,
                jquery: {ajax: ajax.jquery.ajax, Deferred: magentoStub.createDeferred},
                'mage/translate': magentoStub.translate,
                'Hryvinskyi_EmailTemplateEditor/js/email-editor/parent-resolver': {peek: function () {
                    return null;
                }},
                'Hryvinskyi_EmailTemplateEditor/js/email-editor/failure-reporter': {report: function () {}}
            }, {window: {}}),
            sidebar = Object.create(Sidebar.prototype);

        sidebar.urls = {toggleActive: 'toggle'};
        sidebar.formKey = 'key';
        sidebar.toggleActive({entity_id: 22, is_active: row[1]});

        harness.assertLike(ajax.last().options.data, {entity_id: 22, is_active: row[2], form_key: 'key'},
            'the requested state');
    });
});
