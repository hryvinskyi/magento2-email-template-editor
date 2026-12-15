/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

var harness = require('./harness'),
    setUp = require('./email-editor-persistence.test'),
    test = harness.test,
    assertLike = harness.assertLike;

test('the preview renderer receives the live markup and theme from the same compiled buffers', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        result = api.writeBuffers({content: '<p>Draft content</p>'}, api.getContext().revision),
        sent;

    api.preview(result.context.revision);
    env.compiler.last().answer('.draft{}');
    sent = env.ajax.last().options.data;
    assertLike([sent.template_content, sent.theme_css, sent.tailwind_css], [
        '<p>Draft content</p>', '@theme { --color-primary: red; }', '.draft{}'
    ], 'the template payload expected by the preview endpoint');
});

test('a failed stylesheet compile settles a preview before any request could use stale styles', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        outcomes = [];

    api.preview(api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
    });
    env.compiler.failed = true;
    env.compiler.last().answer('');

    assertLike([outcomes, env.ajax.count()], [['failure'], 0], 'failed compilation outcome and request count');
});
