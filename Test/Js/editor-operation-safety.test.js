/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

var harness = require('./harness'),
    magento = require('./magento-stub'),
    setUp = require('./email-editor-persistence.test'),
    test = harness.test,
    assertSame = harness.assertSame,
    assertLike = harness.assertLike;

function open(env, template) {
    env.editor.loadTemplate('welcome', template.entity_id);
    env.ajax.last().resolve({success: true, template: {
        content: '<p>Welcome</p>', subject: 'Welcome', status: 'draft', has_draft: true, ...template
    }});

    return env.editor.getEditorPanelApi();
}

function select(api, identifier) {
    var status;

    api.selectTemplate(identifier, api.getContext().revision).done(function (result) {
        status = result.status;
    });

    return status;
}

function publishDialog(editor) {
    editor.publishDialog = {
        isVisible: function () { return this.visible; },
        open: function (params) {
            this.visible = true;
            this.publish = params.onPublish;
        }
    };

    return editor.publishDialog;
}

function schedulePanel(env) {
    var SchedulePanel = harness.loadStubbedModule('email-editor/schedule-panel.js', {
        uiComponent: magento.createComponentClass(env.ko),
        ko: env.ko,
        jquery: function () {
            return {};
        },
        'Magento_Ui/js/modal/alert': function () {
            return undefined;
        },
        'mage/calendar': {}
    });

    env.editor.schedulePanel = new SchedulePanel({name: 'editor.schedulePanel'});
    env.editor._setScheduleDates = Object.getPrototypeOf(env.editor)._setScheduleDates;

    return env.editor.schedulePanel;
}

function selectFromSidebar(env, identifier) {
    var events = {},
        sidebar = {
            refreshed: 0,
            on: function (event, listener) { events[event] = listener; },
            refresh: function () { this.refreshed++; }
        };

    env.registry.set('undefined.templateSidebar', sidebar);
    env.editor._initSubscriptions();
    events.templateSelect(identifier);

    return sidebar;
}

test('a discard confirmation and its request keep panel navigation pinned to the confirmed draft', function () {
    var env = setUp(),
        api = open(env, {entity_id: 11, store_id: 0});

    env.editor.discardDraft();
    assertSame(select(api, 'other'), 'busy', 'selection during discard confirmation');
    env.editor.acceptConfirm();
    assertSame(env.ajax.last().options.data.entity_id, 11, 'only confirmed override is discarded');
    assertSame(select(api, 'other'), 'busy', 'selection during discard request');
    env.ajax.last().reject(null, 'timeout');
    select(api, 'other');
    assertSame(env.ajax.last().options.url, 'load', 'navigation reopens after failure');
});

test('publication confirmation stays on its template while a panel requests navigation', function () {
    var env = setUp(),
        api = open(env, {entity_id: 11, store_id: 0}),
        dialog = publishDialog(env.editor);

    env.editor.openPublishDialog();
    assertSame(select(api, 'other'), 'busy', 'panel selection while publication is being confirmed');
    dialog.publish('ship');
    env.compiler.last().answer('.draft{}');
    assertSame(env.ajax.last().options.data.entity_id, 11, 'only confirmed override is saved for publishing');
});

test('publication refuses buffers changed while the compiler runs', function () {
    var env = setUp(),
        dialog = publishDialog(env.editor);

    env.editor.openPublishDialog();
    dialog.publish('ship');
    dialog.visible = false;
    env.type('<p>Unapproved</p>');
    env.editor.onContentChange();
    env.compiler.last().answer('.draft{}');
    assertSame(env.ajax.count(), 0, 'neither save nor publish sends unapproved buffers');
});

test('a confirmed live edit finishes its publication after the administrator opens another template', function () {
    var env = setUp(),
        save,
        requests;

    open(env, {entity_id: 11, store_id: 0, status: 'published', has_draft: false});
    env.editor.publishTemplate('ship');
    env.compiler.last().answer('.local{}');
    save = env.ajax.last();
    assertLike([save.options.data.entity_id, save.options.data.publish_now, save.options.data.version_comment],
        [11, 1, 'ship'], 'the live edit is sent with its comment');
    selectFromSidebar(env, 'other');
    env.clock.tick(300);
    env.ajax.last().resolve({success: true, template: {status: '', default_subject: 'Other'}});
    requests = env.ajax.count();
    save.resolve({success: true, entity_id: 11, published: true, is_active: true});

    assertSame(env.ajax.count(), requests, 'no second request records the version');
    assertLike([env.editor.currentTemplateId(), env.editor.subject(), env.editor.currentTemplateStatus()],
        ['other', 'Other', ''], 'the completed publication preserves the newly opened editor');
});

test('publishing an inherited override retains the source used for omitted stylesheet and theme', function () {
    var env = setUp({themeId: null}),
        stage,
        requests;

    env.editor.storeId(2);
    open(env, {entity_id: 11, store_id: 0, status: 'published', has_draft: false, tailwind_css: '.previous{}'});
    env.editor.publishTemplate('ship');
    env.compiler.failed = true;
    env.compiler.last().answer('');
    stage = env.ajax.last();

    assertLike([stage.options.url, stage.options.data.entity_id, stage.options.data.publish_now,
        stage.options.data.tailwind_css, stage.options.data.theme_id],
        ['save', 11, 1, undefined, undefined], 'store-local draft inherits omitted fields from its source');
    requests = env.ajax.count();
    stage.resolve({success: true, entity_id: 22, forked: true, published: true, is_active: true});
    assertLike([env.ajax.count(), env.editor._currentEntityId], [requests, 22],
        'the store-local draft the server published is the one shown, and nothing else is sent');
});

test('View published version opens the publication the selected store sends today', function () {
    var env = setUp();

    env.editor.storeId(2);
    open(env, {entity_id: 23, store_id: 2, status: 'draft', has_draft: true, has_published: true,
        published: {entity_id: 22}});
    env.editor.viewPublishedVersion();
    assertLike([env.ajax.last().options.url, env.ajax.last().options.data.template_identifier],
        ['live', 'welcome'], 'the server is asked which publication applies now');
    env.ajax.last().resolve({success: true, entity_id: 11});

    assertLike([env.ajax.last().options.url, env.ajax.last().options.data.entity_id],
        ['load', 11], 'the publication in effect is opened, not the one published last');
});

test('View published version says so and stays on the draft when no publication applies today', function () {
    var env = setUp(),
        requests;

    open(env, {entity_id: 23, store_id: 0, status: 'draft', has_draft: true, has_published: true,
        published: {entity_id: 22}});
    env.editor.viewPublishedVersion();
    requests = env.ajax.count();
    env.ajax.last().resolve({success: true, entity_id: null});

    assertSame(env.ajax.count(), requests, 'nothing is opened');
    assertSame(env.editor.statusBarText(),
        'This template has no published version for this store view right now.',
        'the administrator is told why');
});

[
    ['an undated switched-on publication', {has_published: true, published: {entity_id: 7, is_active: true}},
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'still switched on. Publish this draft to replace it.'],
    ['a switched-on publication whose dates include today on the store view\'s clock',
        {has_published: true, published: {entity_id: 7, is_active: true}, active_from: '2999-01-01 00:00:00',
            active_to: '2999-02-01 00:00:00', window: 'open'},
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'switched on for dates that include today. Published without dates, this draft takes effect only '
        + 'after those dates end.'],
    ['a switched-on publication in use from a past date with no end date',
        {has_published: true, published: {entity_id: 7, is_active: true}, active_from: '2999-01-01 00:00:00',
            active_to: '', window: 'open'},
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'switched on from a start date with no end date. Published without dates, this draft takes effect '
        + 'only after that version\'s dates are changed or it is switched off.'],
    ['a switched-off publication', {has_published: true, published: {entity_id: 7, is_active: false},
        active_from: '2000-01-01 00:00:00', window: 'open'},
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'switched off. Publish this draft to replace it.'],
    ['no publication', {has_published: false},
        'This is a draft — your changes are saved but not published yet. Publish this draft to make it '
        + 'this template\'s published version.']
].forEach(function (row) {
    test('the notice over a draft of a template with ' + row[0] + ' says what publishing it does', function () {
        var env = setUp();

        open(env, Object.assign({entity_id: 23, store_id: 0, status: 'draft', has_draft: true}, row[1]));

        assertSame(env.editor.draftNoticeText(), row[2], 'the notice names what a publication of the draft does');
    });
});

[
    ['switched on', true,
        'You are viewing the published version, which is switched on. Your unpublished draft has newer '
        + 'changes that are not live yet.'],
    ['switched off', false,
        'You are viewing the published version, which is switched off. Your unpublished draft has newer '
        + 'changes that are not published yet.']
].forEach(function (row) {
    test('the notice over a published version that is ' + row[0] + ' says so', function () {
        var env = setUp();

        open(env, {entity_id: 7, store_id: 0, status: 'published', has_draft: true, has_published: true,
            published: {entity_id: 7, is_active: row[1]}});

        assertSame(env.editor.liveNoticeText(), row[2], 'the notice names the state of the version on screen');
    });
});

[
    ['a start still to come', {active_from: '2000-01-01 00:00:00', window: 'starts_later'}, [true, false]],
    ['an end already passed', {active_to: '2999-01-01 00:00:00', window: 'ended'}, [false, true]],
    ['dates that include today', {active_from: '2999-01-01 00:00:00', window: 'open'}, [false, false]]
].forEach(function (row) {
    test('the window badges follow the server\'s verdict of ' + row[0] + ' over the browser\'s clock', function () {
        var env = setUp();

        env.editor.updateBadges = Object.getPrototypeOf(env.editor).updateBadges;
        open(env, Object.assign({entity_id: 7, store_id: 0, status: 'published', has_draft: false,
            has_published: true, published: {entity_id: 7, is_active: true}}, row[1]));

        assertLike([env.editor.showScheduleBadge(), env.editor.showExpiredBadge()], row[2],
            'SCHEDULED and EXPIRED as the server judged the dates');
    });
});

test('a stored schedule change shows the verdict the server answers for it', function () {
    var env = setUp();

    env.editor.updateBadges = Object.getPrototypeOf(env.editor).updateBadges;
    open(env, {entity_id: 7, store_id: 0, status: 'published', has_draft: false, has_published: true,
        published: {entity_id: 7, is_active: true}});
    env.editor.storeId('3');
    env.editor.editScheduleFrom = env.ko.observable('2000-01-01 00:00:00');
    env.editor.editScheduleTo = env.ko.observable('');
    env.editor.showEditScheduleModal = env.ko.observable(true);
    env.editor.urls.updateSchedule = 'schedule';
    env.editor._editScheduleEntityId = 7;
    env.editor._ajax = Object.getPrototypeOf(env.editor)._ajax;
    env.editor.applyEditSchedule();

    assertSame(env.ajax.last().options.data.store_id, 3,
        'the request names the selected store view, as every request the editor sends does');
    env.ajax.last().resolve({success: true, entity_id: 7, active_from: '2000-01-01 00:00:00', active_to: '',
        window: 'starts_later'});

    assertSame(env.editor.showScheduleBadge(), true, 'the badge follows the answer, not the browser\'s clock');
});

test('an end date taken off the published version from the sidebar updates the notice and the panel over its draft', function () {
    var env = setUp(),
        panel = schedulePanel(env);

    open(env, {entity_id: 23, store_id: 0, status: 'draft', has_draft: true, has_published: true,
        published: {entity_id: 7, is_active: true}, active_from: '2999-01-01 00:00:00',
        active_to: '2999-02-01 00:00:00', window: 'open'});
    env.editor.editScheduleFrom = env.ko.observable('2999-01-01 00:00:00');
    env.editor.editScheduleTo = env.ko.observable('');
    env.editor.showEditScheduleModal = env.ko.observable(true);
    env.editor.urls.updateSchedule = 'schedule';
    env.editor._editScheduleEntityId = 7;
    env.editor.applyEditSchedule();
    env.ajax.last().resolve({success: true, entity_id: 7, active_from: '2999-01-01 00:00:00', active_to: '',
        window: 'open'});

    assertSame(env.editor.draftNoticeText(),
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'switched on from a start date with no end date. Published without dates, this draft takes effect '
        + 'only after that version\'s dates are changed or it is switched off.',
        'the notice describes the published version as it now stands');
    assertLike([panel.activeFrom(), panel.activeTo()], ['2999-01-01 00:00:00', ''],
        'the panel shows the published version\'s new dates');
});

test('the schedule panel labels and counts down saved dates on the store view\'s clock', function () {
    var env = setUp();

    schedulePanel(env);
    open(env, {entity_id: 7, store_id: 0, status: 'published', has_draft: false, has_published: true,
        published: {entity_id: 7, is_active: true}, active_from: '2000-01-01 12:30:00',
        window: 'starts_later', window_now: '2000-01-01 10:00:00'});

    assertLike([env.editor.schedulePanel.statusLabel(), env.editor.schedulePanel.remainingText()],
        ['Scheduled', 'Starts in 2 hours'], 'a start in the browser\'s past that the store view has not reached');
});

[
    ['a draft, whose panel shows the published version', {entity_id: 23, status: 'draft', has_draft: true,
        has_published: true, published: {entity_id: 7, is_active: true}}, false, 7],
    ['a published version', {entity_id: 11, status: 'published', has_draft: false, has_published: true,
        published: {entity_id: 7, is_active: true}}, false, 11]
].forEach(function (row) {
    test('the schedule panel over ' + row[0] + ' changes the dates of the row it shows', function () {
        var env = setUp();

        env.editor.loadTemplate('welcome', row[1].entity_id, null, row[2]);
        env.ajax.last().resolve({success: true, template: Object.assign({content: '<p>Welcome</p>',
            subject: 'Welcome', store_id: 0}, row[1])});
        env.editor.editScheduleFrom = env.ko.observable('');
        env.editor.editScheduleTo = env.ko.observable('');
        env.editor.showEditScheduleModal = env.ko.observable(false);
        env.editor.urls.updateSchedule = 'schedule';
        env.editor._ajax = Object.getPrototypeOf(env.editor)._ajax;
        env.editor.changePanelSchedule({active_from: '', active_to: ''});

        assertLike([env.ajax.last().options.url, env.ajax.last().options.data.entity_id], ['schedule', row[3]],
            'the request names the row whose dates the panel shows');
    });
});

[
    ['the default template', {entity_id: null, status: 'published', has_draft: false, has_published: true,
        published: {entity_id: 7, is_active: true}}, true,
        'The default template has no publication dates. Open the template\'s draft or published version to change them.'],
    ['a draft of a template never published', {entity_id: 23, status: 'draft', has_draft: true,
        has_published: false}, false,
        'This template has no published version, so it has no publication dates to change. Publish it first.']
].forEach(function (row) {
    test('the schedule panel over ' + row[0] + ' sends nothing and says why', function () {
        var env = setUp(),
            requests;

        env.editor.loadTemplate('welcome', row[1].entity_id, null, row[2]);
        env.ajax.last().resolve({success: true, template: Object.assign({content: '<p>Welcome</p>',
            subject: 'Welcome', store_id: 0}, row[1])});
        env.editor.editScheduleFrom = env.ko.observable('');
        env.editor.editScheduleTo = env.ko.observable('');
        env.editor.showEditScheduleModal = env.ko.observable(false);
        env.editor.urls.updateSchedule = 'schedule';
        env.editor._ajax = Object.getPrototypeOf(env.editor)._ajax;
        requests = env.ajax.count();
        env.editor.changePanelSchedule({active_from: '', active_to: ''});

        assertSame(env.ajax.count(), requests, 'no request is sent');
        assertSame(env.alerts.length ? env.alerts[env.alerts.length - 1].content : null, row[3],
            'the administrator is told why');
    });
});

test('Remove in the schedule panel asks to clear the dates of the row the panel shows', function () {
    var env = setUp(),
        events = {};

    open(env, {entity_id: 23, store_id: 0, status: 'draft', has_draft: true, has_published: true,
        published: {entity_id: 7, is_active: true}});
    env.registry.set('undefined.schedulePanel', {
        on: function (event, listener) { events[event] = listener; },
        setDates: function () { return undefined; },
        setWindow: function () { return undefined; }
    });
    env.editor._initSubscriptions();
    env.editor.editScheduleFrom = env.ko.observable('2999-01-01 00:00:00');
    env.editor.editScheduleTo = env.ko.observable('');
    env.editor.showEditScheduleModal = env.ko.observable(false);
    env.editor.urls.updateSchedule = 'schedule';
    env.editor._ajax = Object.getPrototypeOf(env.editor)._ajax;
    events.scheduleChange({active_from: '', active_to: ''});

    assertLike([env.ajax.last().options.url, env.ajax.last().options.data.entity_id,
        env.ajax.last().options.data.active_from, env.ajax.last().options.data.active_to],
        ['schedule', 7, '', ''], 'the published version\'s dates are cleared');
});

[
    ['still opening', null,
        'The template is still opening. Change its dates once it has opened.'],
    ['that failed to open', {success: false},
        'The template did not open, so its dates cannot be changed. Open it again first.']
].forEach(function (row) {
    test('the schedule panel over another template ' + row[0] + ' sends nothing and says why', function () {
        var env = setUp(),
            requests;

        open(env, {entity_id: 23, store_id: 0, status: 'draft', has_draft: true, has_published: true,
            published: {entity_id: 7, is_active: true}});
        env.editor.loadTemplate('order', 31);
        if (row[1]) {
            env.ajax.last().resolve(row[1]);
        }
        env.editor.editScheduleFrom = env.ko.observable('');
        env.editor.editScheduleTo = env.ko.observable('');
        env.editor.showEditScheduleModal = env.ko.observable(false);
        env.editor.urls.updateSchedule = 'schedule';
        env.editor._ajax = Object.getPrototypeOf(env.editor)._ajax;
        requests = env.ajax.count();
        env.editor.changePanelSchedule({active_from: '', active_to: ''});

        assertSame(env.ajax.count(), requests, 'the dates of the template opened before are left alone');
        assertSame(env.alerts.length ? env.alerts[env.alerts.length - 1].content : null, row[2],
            'the administrator is told why');
    });
});

test('a schedule change of the published version leaves the default view without dates and badges', function () {
    var env = setUp(),
        panel = schedulePanel(env);

    env.editor.updateBadges = Object.getPrototypeOf(env.editor).updateBadges;
    env.editor.loadTemplate('welcome', null, null, true);
    env.ajax.last().resolve({success: true, template: {content: '<p>Welcome</p>', subject: 'Welcome',
        status: 'published', has_draft: false, has_published: true, published: {entity_id: 7, is_active: true},
        active_from: '2000-01-01 00:00:00', window: 'open'}});
    env.editor.editScheduleFrom = env.ko.observable('2999-01-01 00:00:00');
    env.editor.editScheduleTo = env.ko.observable('');
    env.editor.showEditScheduleModal = env.ko.observable(true);
    env.editor.urls.updateSchedule = 'schedule';
    env.editor._editScheduleEntityId = 7;
    env.editor.applyEditSchedule();
    env.ajax.last().resolve({success: true, entity_id: 7, active_from: '2999-01-01 00:00:00', active_to: '',
        window: 'starts_later'});

    assertLike([env.editor.showScheduleBadge(), panel.activeFrom(), panel.activeTo()], [false, '', ''],
        'the default template carries no publication\'s dates');
});

[
    ['an end already passed', 'ended', [false, true],
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'still switched on. Publish this draft to replace it.'],
    ['dates that include today, up to the end date it was published with', 'open', [false, false],
        'You are editing a draft — these changes are not live yet. This template\'s published version is '
        + 'switched on for dates that include today. Published without dates, this draft takes effect only '
        + 'after those dates end.']
].forEach(function (row) {
    test('a publication of ' + row[0] + ' shows the verdict the server answers for its dates', function () {
        var env = setUp();

        env.editor.updateBadges = Object.getPrototypeOf(env.editor).updateBadges;
        open(env, {entity_id: 15, store_id: 0, status: 'draft', has_draft: true, has_published: false});
        env.editor.schedulePanel = {
            getDates: function () {
                return {active_from: '2999-01-01 00:00:00', active_to: '2999-02-01 00:00:00'};
            },
            setWindow: function () {
                return undefined;
            }
        };
        env.editor.publishTemplate('ship');
        env.compiler.last().answer('.draft{}');
        env.ajax.last().resolve({success: true, entity_id: 15, published: true, is_active: true,
            window: row[1]});

        assertLike([env.editor.showScheduleBadge(), env.editor.showExpiredBadge()], row[2],
            'the badges follow the answer');
        assertSame(env.editor.draftNoticeText(), row[3],
            'a later draft is told about the publication as published, end date included');
    });
});

test('publishing the draft of a switched-off publication shows the switch of the row now live', function () {
    var env = setUp();

    open(env, {entity_id: 15, store_id: 0, status: 'draft', has_draft: true, has_published: true,
        published: {entity_id: 7, is_active: false}});
    env.editor.publishTemplate('ship');
    env.compiler.last().answer('.draft{}');
    env.ajax.last().resolve({success: true, entity_id: 15, published: true, is_active: true});
    assertSame(env.editor.isOverrideActive(), true, 'the new publication is shown switched on');

    env.editor.toggleActiveOverride();
    assertLike([env.ajax.last().options.url, env.ajax.last().options.data],
        ['toggle', {entity_id: 15, is_active: 0}], 'the switch asks for the state opposite to the one it shows');
});

test('Close draft and Discard are offered for the draft on screen, whether or not it is the working draft', function () {
    var env = setUp();

    env.editor.updateBadges = Object.getPrototypeOf(env.editor).updateBadges;
    open(env, {entity_id: 12, store_id: 0, status: 'draft', has_draft: false});
    assertLike([env.editor.showDraftActions(), env.editor.hasDraft()], [true, false],
        'an inactive draft opened by its id can be closed and discarded');

    open(env, {entity_id: 15, store_id: 0, status: 'published', has_draft: true});
    assertSame(env.editor.showDraftActions(), false, 'a published row on screen offers no draft actions');
});

test('Back to draft reports an unavailable draft when loading falls back to the published version', function () {
    var env = setUp(),
        api = open(env, {entity_id: 11, store_id: 0, status: 'published', has_draft: true}),
        outcome;

    api.editWorkingDraft(api.getContext().revision).done(function (result) { outcome = result; });
    env.ajax.last().resolve({success: true, template: {entity_id: 11, status: 'published', has_draft: false}});

    assertSame(outcome.status, 'failure', 'falling back to the published row does not open a draft');
    assertSame(env.editor.statusBarText(), 'There is no active draft for this template.', 'explains the unavailable draft');
});

[
    {view: 'default', defaultOnly: true, status: '', editableStatus: ''},
    {view: 'scheduled', defaultOnly: false, status: 'scheduled', editableStatus: 'published'}
].forEach(function (scenario) {
    test('Back to draft opens editable buffers from the ' + scenario.view + ' view without a saved draft', function () {
        var env = setUp(),
            api,
            requests,
            outcome;

        env.editor.loadTemplate('welcome', scenario.defaultOnly ? null : 11, null, scenario.defaultOnly);
        env.ajax.last().resolve({success: true, template: {status: scenario.status, has_draft: false}});
        api = env.editor.getEditorPanelApi();
        requests = env.ajax.count();
        api.editWorkingDraft(api.getContext().revision).done(function (result) { outcome = result; });
        assertSame(env.ajax.count(), requests + 1, 'requests the working view');
        env.ajax.last().resolve({success: true, template: {status: scenario.editableStatus, has_draft: false}});

        assertLike([outcome.status, outcome.context.readOnly], ['success', false], 'editable buffers are available');
    });
});

[
    ['discard', 'discardDraft'],
    ['reset', 'resetTemplate']
].forEach(function (operation) {
    test('a completed ' + operation[0] + ' refreshes the sidebar without replacing a queued selection', function () {
        var env = setUp(),
            request,
            sidebar;

        open(env, {entity_id: 11, store_id: 0});
        env.editor[operation[1]]();
        env.editor.acceptConfirm();
        request = env.ajax.last();
        assertSame(request.options.url, operation[0], 'the confirmed request was sent');
        sidebar = selectFromSidebar(env, 'other');
        request.resolve({success: true});
        assertSame(sidebar.refreshed, 1, 'the removed override leaves the sidebar');
        env.clock.tick(300);

        assertLike([env.ajax.last().options.url, env.ajax.last().options.data.template_identifier],
            ['load', 'other'], 'the latest sidebar selection loads');
    });

    test('a confirmed ' + operation[0] + ' that answers after the next template loaded still refreshes the sidebar',
        function () {
            var env = setUp(),
                request,
                sidebar;

            open(env, {entity_id: 11, store_id: 0});
            env.editor[operation[1]]();
            env.editor.acceptConfirm();
            request = env.ajax.last();
            sidebar = selectFromSidebar(env, 'other');
            env.clock.tick(300);
            env.ajax.last().resolve({success: true, template: {status: '', default_subject: 'Other'}});
            request.resolve({success: true});

            assertLike([sidebar.refreshed, env.editor.currentTemplateId()], [1, 'other'],
                'the sidebar drops the removed override and the newly opened template stays selected');
        });
});

test('a scheduled override is readable but panel edits and draft saves are refused', function () {
    var env = setUp(),
        api = open(env, {entity_id: 13, store_id: 0, status: 'scheduled', has_draft: false}),
        result;

    assertSame(api.readBuffers(api.getContext().revision).buffers.subject, 'Welcome', 'scheduled content is readable');
    assertSame(api.writeBuffers({subject: 'New'}, api.getContext().revision).status, 'read_only', 'scheduled write');
    api.save(api.getContext().revision).done(function (outcome) { result = outcome.status; });
    assertSame(result, 'read_only', 'scheduled save');
});

test('returning from a scheduled version resolves the active draft without pinning a stale or inactive ID', function () {
    var env = setUp(),
        api = open(env, {
            entity_id: 7, status: 'scheduled', drafts: [
                {entity_id: 8, is_active: true}, {entity_id: 9, is_active: false}
            ]
        });

    api.editWorkingDraft(api.getContext().revision);
    assertSame(env.ajax.last().options.data.entity_id, undefined, 'the store determines its current active draft');
    env.ajax.last().resolve({success: true, template: {entity_id: 10, status: 'draft', content: 'New draft'}});
    assertSame(api.getContext().overrideId, 10, 'the most recent working draft opens');
});

test('saving an inherited draft creates or updates the local working draft without its global ID', function () {
    var env = setUp(),
        api,
        result;

    env.editor.storeId(2);
    api = open(env, {entity_id: 17, store_id: 0});
    api.save(api.getContext().revision).done(function (outcome) { result = outcome; });
    env.compiler.last().answer('.working{}');
    assertSame(env.ajax.last().options.data.entity_id, undefined, 'global entity ID omitted');
    env.ajax.last().resolve({success: true, entity_id: 22});
    assertLike([result.status, result.context.overrideId, result.context.overrideStoreId],
        ['success', 22, 2], 'successful save adopts the local draft');
});

test('a visible edit is tracked while the sample data provider is pending', function () {
    var env = setUp(),
        providers = magento.createDeferred(),
        manager = env.draftManager;

    env.editor.loadSampleDataProviders = function () { return providers.promise(); };
    open(env, {entity_id: 11});
    env.editor.subject('Edited');
    env.editor.onContentChange();
    assertSame(manager.generation, 6, 'a visible edit is recorded during provider loading');
});

test('provider failure keeps a template with custom variables from saving stale provider data', function () {
    var env = setUp(),
        providers = magento.createDeferred(),
        api;

    env.editor.loadSampleDataProviders = function () { return providers.promise(); };
    api = open(env, {entity_id: 11, sample_provider_code: 'custom', custom_variables: '{"name":"Sam"}'});
    providers.reject(null, 'timeout');
    assertSame(api.getContext().ready, false, 'provider failure does not enable persistence with stale defaults');
});

test('a sidebar selection immediately invalidates the previous revision during its debounce', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        previous = api.getContext().revision;

    selectFromSidebar(env, 'other');
    assertSame(api.writeBuffers({subject: 'Late edit'}, previous).status, 'superseded', 'old revision retires on click');
    env.clock.tick(300);
    assertSame(env.ajax.last().options.data.template_identifier, 'other', 'last sidebar choice loads');
});

test('stopping a draft save before compilation finishes prevents its POST', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        stop = new AbortController(),
        status;

    api.save(api.getContext().revision, stop.signal).done(function (result) { status = result.status; });
    stop.abort();
    env.compiler.last().answer('.late{}');
    assertLike([status, env.ajax.count()], ['cancelled', 0], 'an interrupted save settles without making a request');
});

test('a draft save that answers after the next template loaded still refreshes the sidebar', function () {
    var env = setUp(),
        request,
        sidebar;

    open(env, {entity_id: 11, store_id: 0, status: 'draft', has_draft: true});
    env.editor.saveDraft();
    env.compiler.last().answer('.draft{}');
    request = env.ajax.last();
    sidebar = selectFromSidebar(env, 'other');
    env.clock.tick(300);
    env.ajax.last().resolve({success: true, template: {status: '', default_subject: 'Other'}});
    request.resolve({success: true, entity_id: 11, forked: false});

    assertLike([sidebar.refreshed, env.editor.currentTemplateId(), env.editor.currentTemplateStatus()],
        [1, 'other', ''], 'the sidebar shows the saved draft and the newly opened template stays as it opened');
});

test('a preview-only change re-arms a dirty autosave whose compile has not sent a request', function () {
    var env = setUp();

    env.draftManager.isDirty = function () { return true; };
    env.editor.saveDraft();
    env.editor.onCustomDataChange();
    env.compiler.last().answer('.pending{}');
    assertSame(env.draftManager.rescheduled, 1, 'dirty save is re-armed');
});

test('a save timeout suppresses the timer for the same draft generation and preserves later edits', function () {
    var env = setUp(),
        manager = harness.loadStubbedModule('email-editor/draft-manager.js', {
            uiComponent: magento.createComponentClass(env.ko), ko: env.ko
        }, env.browser.globals())({autoSaveDelay: 2000});

    manager.parentComponent = env.editor;
    env.editor.draftManager = manager;
    env.editor.currentTemplateStatus('published');
    manager.markDirty();
    env.editor.saveDraft();
    env.compiler.last().answer('.draft{}');
    env.clock.tick(2000);
    env.ajax.last().reject(null, 'timeout');
    env.clock.tick(2000);
    assertSame(env.ajax.count(), 1, 'no second POST with an unknown previous outcome');
    manager.markDirty();
    env.clock.tick(2000);
    assertSame(env.ajax.count(), 2, 'newer edits can be sent');
});

test('assigning the first draft ID keeps the in-flight preview for the same buffers valid', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        revision = api.getContext().revision,
        outcome,
        preview;

    env.editor._currentEntityId = null;
    api.preview(revision).done(function (result) { outcome = result; });
    env.compiler.last().answer('.first{}');
    preview = env.ajax.last();
    api.save(revision);
    env.ajax.last().resolve({success: true, entity_id: 19});
    preview.resolve({success: true, html: '<p>Rendered</p>'});
    assertLike([outcome.status, env.previewContent], ['success', ['<p>Rendered</p>']], 'HTML reaches the pane');
});

test('a throwing panel subscriber cannot stop a template selection or silence other subscribers', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        notifications = [],
        status;

    api.subscribe(function () { throw new Error('Unstable subscriber'); });
    api.subscribe(function (context) { notifications.push(context.ready); });
    api.selectTemplate('welcome', api.getContext().revision).done(function (result) { status = result.status; });
    env.ajax.last().resolve({success: true, template: {content: 'Welcome', status: 'draft'}});
    assertLike([status, notifications], ['success', [false, true]], 'the selection and other subscriber finish');
});

test('opening a managed template clears the old legacy sidebar highlight', function () {
    var env = setUp(),
        api = env.editor.getEditorPanelApi(),
        legacyId = 42;

    env.editor.templateSidebar = {
        activeId: function () {},
        activeOverrideId: function () {},
        activeLegacyId: function (id) { legacyId = id; },
        expandTemplate: function () {}
    };
    select(api, 'other');
    env.ajax.last().resolve({success: true, template: {content: 'Other', entity_id: 17, status: 'draft'}});
    assertSame(legacyId, null, 'legacy highlight removed');
});

test('a panel write before CodeMirror loads becomes the initial content when it mounts', function () {
    var env = setUp(),
        runCodeMirror,
        TemplateEditor = harness.loadStubbedModule('email-editor/template-editor.js', {
            uiComponent: magento.createComponentClass(env.ko),
            ko: env.ko,
            jquery: {},
            uiRegistry: env.registry,
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/knowledge/directive-decorator': {
                create: function () { return {}; }
            },
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/knowledge/directive-scanner': {},
            'Hryvinskyi_EmailTemplateEditor/js/email-editor/markup-formatter': {}
        }, {require: function (dependencies, callback) { runCodeMirror = callback; }}),
        api = env.editor.getEditorPanelApi(),
        result;

    env.editor.templateEditor = new TemplateEditor();
    env.editor.templateEditor.initCodeMirror({});
    result = api.writeBuffers({content: '<p>Buffered edit</p>'}, api.getContext().revision);
    runCodeMirror(function (el, options) {
        return {
            on: function () {},
            setOption: function () {},
            getWrapperElement: function () { return null; },
            getValue: function () { return options.value || ''; }
        };
    });
    assertLike([result.buffers.content, env.editor.templateEditor.getValue()],
        ['<p>Buffered edit</p>', '<p>Buffered edit</p>'], 'successful write survives editor attachment');
});

test('publishing a draft stores and publishes it with one request', function () {
    var env = setUp(),
        sent;

    open(env, {entity_id: 15, store_id: 0, status: 'draft', has_draft: true});
    env.editor.publishTemplate('ship');
    env.compiler.last().answer('.draft{}');
    sent = env.ajax.count();
    assertLike([env.ajax.last().options.url, env.ajax.last().options.data.entity_id,
        env.ajax.last().options.data.publish_now, env.ajax.last().options.data.version_comment],
    ['save', 15, 1, 'ship'], 'the draft, the order to publish it and its comment travel together');
    env.ajax.last().resolve({success: true, entity_id: 15, forked: false, published: true, is_active: true});

    assertLike([env.ajax.count(), env.editor.currentTemplateStatus()], [sent, 'published'],
        'no second request publishes the draft by its id');
});

test('a publication that answers after the next template loaded still refreshes the sidebar', function () {
    var env = setUp(),
        request,
        sidebar;

    open(env, {entity_id: 15, store_id: 0, status: 'draft', has_draft: true});
    env.editor.publishTemplate('ship');
    env.compiler.last().answer('.draft{}');
    request = env.ajax.last();
    sidebar = selectFromSidebar(env, 'other');
    env.clock.tick(300);
    env.ajax.last().resolve({success: true, template: {status: '', default_subject: 'Other'}});
    request.resolve({success: true, entity_id: 15, forked: false, published: true, is_active: true});

    assertLike([sidebar.refreshed, env.editor.currentTemplateId(), env.editor.currentTemplateStatus()],
        [1, 'other', ''], 'the sidebar shows the publication and the newly opened template stays as it opened');
});

[
    ['a draft save is still being sent', function (editor) { editor._saveDraftInFlight = true; },
        'Wait until the draft is saved, then publish.'],
    ['another operation is running', function (editor) { editor._publishing = true; },
        'Wait until the current operation finishes, then publish.'],
    ['the version on screen is read-only', function (editor) { editor.isReadOnly(true); },
        'This version cannot be published. Go back to the draft to publish your changes.']
].forEach(function (row) {
    test('Publish says why it does not open when ' + row[0], function () {
        var env = setUp(),
            dialog;

        open(env, {entity_id: 11, store_id: 0});
        dialog = publishDialog(env.editor);
        row[1](env.editor);
        env.editor.openPublishDialog();

        assertLike([dialog.visible, env.editor.statusBarText()], [undefined, row[2]],
            'the dialog stays closed and the status bar gives the reason');
    });
});

test('a confirmation whose template changed stays open, says so, and runs on the next confirm', function () {
    var env = setUp(),
        runs = 0;

    open(env, {entity_id: 11, store_id: 0});
    env.editor.showConfirm({title: 'Discard Draft', onConfirm: function () { runs++; }});
    env.type('<p>Changed while the dialog was open</p>');
    env.editor.onContentChange();
    env.editor.acceptConfirm();
    assertLike([runs, env.editor.confirmModalVisible(), env.editor.confirmModalNotice()],
        [0, true, 'The template changed. Review it and confirm again.'], 'the first confirm only warns');

    env.editor.acceptConfirm();
    assertLike([runs, env.editor.confirmModalVisible()], [1, false], 'the reviewed confirmation runs');
});

test('a confirmation accepted while an operation runs stays open and says why', function () {
    var env = setUp(),
        runs = 0;

    open(env, {entity_id: 11, store_id: 0});
    env.editor.showConfirm({title: 'Discard Draft', onConfirm: function () { runs++; }});
    env.editor._saveDraftInFlight = true;
    env.editor.acceptConfirm();

    assertLike([runs, env.editor.confirmModalVisible(), env.editor.confirmModalNotice()],
        [0, true, 'Wait until the current operation finishes, then confirm again.'],
        'nothing runs and the dialog says why');
});
