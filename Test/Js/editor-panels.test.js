/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

var harness = require('./harness'),
    setUp = require('./email-editor-persistence.test'),
    test = harness.test,
    assertSame = harness.assertSame,
    assertLike = harness.assertLike;

function answerDraft(env, content, id) {
    env.ajax.last().resolve({success: true, template: {
        status: 'draft', content: content, subject: 'Welcome', entity_id: id,
        default_content: '<p>Default</p>', default_subject: 'Default'
    }});
}

function openDraft(env) {
    env.editor.loadTemplate('welcome', 11);
    answerDraft(env, '<p>Draft</p>', 11);

    return env.editor.getEditorPanelApi();
}

test('a panel reads unsaved edits and writes one dirty revision through the editor', function () {
    var env = setUp(),
        api = openDraft(env),
        events = [],
        sub = api.subscribe(function (context) {
            events.push(context.revision);
        }),
        context,
        result;

    env.type('<p>Unsaved</p>');
    env.editor.onContentChange();
    context = api.getContext();
    assertSame(api.readBuffers(context.revision).buffers.content, '<p>Unsaved</p>', 'live buffer');
    result = api.writeBuffers({content: '<p>Panel edit</p>', subject: 'Updated'}, context.revision);
    assertSame(result.success, true, 'edit accepted');
    assertLike(api.readBuffers(result.context.revision).buffers, {
        content: '<p>Panel edit</p>', subject: 'Updated', customCss: '', themeCss: '@theme { --color-primary: red; }'
    }, 'edited buffers');
    assertSame(result.context.revision, context.revision + 1, 'one revision for a batch edit');
    assertSame(env.draftManager.generation, 7, 'manual and panel edits arm persistence');
    sub.dispose();
    env.editor.onContentChange();
    assertLike(events, [context.revision, result.context.revision], 'disposed listener');
});

test('only the winning load can expose a ready editor even when the selection returns to the same draft', function () {
    var env = setUp(),
        api = openDraft(env),
        first = api.getContext(),
        obsolete;

    env.editor.loadTemplate('other', 24);
    env.editor.loadTemplate('welcome', 12);
    obsolete = env.ajax.last();
    env.editor.loadTemplate('welcome', 11);
    assertSame(api.getContext().loading, true, 'pending load context');
    assertSame(api.writeBuffers({content: '<p>Stale</p>'}, first.revision).success, false, 'stale edit');
    answerDraft(env, '<p>Winning</p>', 11);
    obsolete.deliverLate({success: true, template: {content: 'Obsolete', entity_id: 12}});
    assertSame(api.getContext().overrideId, 11, 'winning draft identity');
    assertSame(api.readBuffers(api.getContext().revision).buffers.content, '<p>Winning</p>', 'winning draft content');
    assertSame(api.writeBuffers({content: '<p>Stale</p>'}, first.revision).status, 'superseded', 'old revision');
});

test('switching a same-identifier draft retires a save still waiting for its compiler', function () {
    var env = setUp(),
        api = openDraft(env),
        outcomes = [],
        pendingCompile = env.compiler.last();

    api.save(api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
    });
    env.editor.loadTemplate('welcome', 12);
    answerDraft(env, '<p>New draft</p>', 12);
    pendingCompile.answer('.old{}');
    assertLike(outcomes, ['superseded'], 'one completion for the retired save');
    assertSame(env.ajax.count(), 2, 'only the two template loads were sent');
});

test('panel preview and save settle with business responses and a second save cannot post another row', function () {
    var env = setUp(),
        api = openDraft(env),
        revision = api.getContext().revision,
        outcomes = [];

    function record(result) {
        outcomes.push([result.status, result.html || '']);
    }

    api.preview(revision).done(record);
    env.compiler.last().answer('.draft{}');
    assertLike(outcomes, [], 'compiler completion is not preview completion');
    env.ajax.last().resolve({success: true, html: '<div>Rendered draft</div>'});
    api.save(revision).done(record);
    api.save(revision).done(record);
    assertLike(outcomes, [['success', '<div>Rendered draft</div>'], ['busy', '']], 'preview and busy outcomes');
    assertSame(env.ajax.count(), 3, 'one load, one preview, one save');
    env.ajax.last().resolve({success: false, message: 'Save refused'});
    assertLike(outcomes[2], ['failure', ''], 'business refusal');
});

test('a saved older revision cannot acknowledge subsequent unsaved edits', function () {
    var env = setUp(),
        api = openDraft(env),
        outcomes = [],
        saveRequest;

    api.save(api.getContext().revision).done(function (result) {
        outcomes.push(result.status);
    });
    env.compiler.last().answer('.draft{}');
    saveRequest = env.ajax.last();
    env.type('<p>New unsaved edit</p>');
    env.editor.onContentChange();
    saveRequest.resolve({success: true, entity_id: 11});

    assertLike(outcomes, ['superseded'], 'awaiting the old revision cannot confirm the new one');
    assertLike(env.draftManager.cleaned, [undefined, undefined], 'no revision acknowledged after the edit');
});

test('panel navigation refuses to discard edits and a read-only buffer cannot be changed', function () {
    var env = setUp(),
        api = openDraft(env),
        revision = api.getContext().revision,
        selected;

    env.draftManager.isDirty = function () { return true; };
    api.selectTemplate('other', revision).done(function (result) {
        selected = result.status;
    });
    assertSame(selected, 'dirty', 'unsaved changes block navigation');
    env.editor.isReadOnly(true);
    assertSame(api.writeBuffers({subject: 'Replaced'}, revision).status, 'read_only', 'read-only edit');
    assertSame(env.editor.subject(), 'Welcome', 'read-only subject retained');
});
