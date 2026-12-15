/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

var harness = require('./harness'),
    magentoStub = require('./magento-stub'),
    setUp = require('./email-editor-persistence.test'),
    test = harness.test,
    assertSame = harness.assertSame,
    assertLike = harness.assertLike;

test('a panel can browse templates before the editor has loaded any template', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        outcomes = [],
        template = {id: 'welcome', label: 'Welcome', module: 'Customer', overrides: [{status: 'draft'}]};

    env.editor.currentTemplateId('');
    env.editor.urls.loadList = 'list';
    api.listTemplates(api.getContext().revision).done(function (result) {
        outcomes.push(result.status, result.templates);
    });
    assertSame(env.ajax.count(), 1, 'a real list request leaves the idle editor');
    env.ajax.last().resolve({success: true, templates: {Customer: [
        {...template, overrides: [{status: 'draft', created_by_username: 'dev'}]}
    ]}});
    assertLike(outcomes, ['success', [template]], 'the panel receives selectable summaries');
});

test('a panel can open a first template and cannot select a second while that load is pending', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        outcomes = [];

    env.editor.currentTemplateId('');
    api.selectTemplate('welcome', api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
        assertSame(result.context.templateIdentifier, 'welcome', 'first loaded template');
    });
    assertSame(env.ajax.count(), 1, 'one load request from idle');
    api.selectTemplate('other', api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
    });
    env.ajax.last().resolve({success: true, template: {content: 'Welcome', status: 'draft'}});
    assertLike(outcomes, ['not_ready', 'success'], 'only the first selection loads');
});

test('a panel can preview the selected template only once its sample data provider is resolved', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        providers = magentoStub.createDeferred(),
        outcomes = [];

    env.editor.loadSampleDataProviders = function () {
        return providers.promise();
    };
    api.selectTemplate('welcome', api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
    });
    env.ajax.last().resolve({success: true, template: {content: 'Welcome', status: 'draft'}});
    assertLike([api.getContext().ready, outcomes], [false, []], 'buffers and providers form one ready selection');
    providers.resolve();
    assertLike([api.getContext().ready, outcomes], [true, ['success']], 'ready after providers finish');
});
