/**
 * Copyright (c) 2026. Volodymyr Hryvinskyi. All rights reserved.
 * Author: Volodymyr Hryvinskyi <volodymyr@hryvinskyi.com>
 * GitHub: https://github.com/hryvinskyi
 */

/**
 * The schedule panel's Scheduled / Active / Expired label.
 *
 * Saved dates are judged by the server on the store view's clock, the one its emails are sent on.
 * The browser's clock decides only for dates the administrator has typed and not saved yet.
 */
var harness = require('./harness'),
    magentoStub = require('./magento-stub'),
    koStub = require('./knockout-stub'),
    test = harness.test,
    assertLike = harness.assertLike;

/**
 * A browser clock that reads a set time and moves only when the test moves it
 *
 * @param {string} at Y-m-d H:i:s on the browser's clock
 * @return {Object}
 */
function browserClock(at) {
    var RealDate = Date,
        now = new RealDate(at.replace(' ', 'T')).getTime();

    /**
     * @return {Date}
     */
    function BrowserDate() {
        return arguments.length ? new RealDate(arguments[0]) : new RealDate(now);
    }

    BrowserDate.now = function () {
        return now;
    };

    return {
        Date: BrowserDate,
        tick: function (milliseconds) {
            now += milliseconds;
        }
    };
}

/**
 * Build the panel against stand-ins
 *
 * @param {Object} [clock] the browser's clock, the real one when left out
 * @return {Object}
 */
function setUp(clock) {
    var ko = koStub.create(),
        SchedulePanel = harness.loadStubbedModule('email-editor/schedule-panel.js', {
            uiComponent: magentoStub.createComponentClass(ko),
            ko: ko,
            jquery: function () {
                return {};
            },
            'Magento_Ui/js/modal/alert': function () {
                return undefined;
            },
            'mage/calendar': {}
        }, clock ? {Date: clock.Date} : {});

    return new SchedulePanel({name: 'editor.schedulePanel'});
}

test('saved dates are labelled with the server\'s verdict when the browser\'s clock disagrees', function () {
    var panel = setUp();

    panel.setDates('2000-01-01 00:00:00', '');
    panel.setWindow('starts_later');

    assertLike([panel.getStatus(), panel.statusLabel()], ['scheduled', 'Scheduled'],
        'a start the server has not reached yet');
});

test('dates typed and not saved yet are labelled by the browser\'s clock', function () {
    var panel = setUp();

    panel.setDates('2000-01-01 00:00:00', '');
    panel.setWindow('starts_later');
    panel.setDates('', '2000-01-01 00:00:00');

    assertLike([panel.getStatus(), panel.statusLabel()], ['expired', 'Expired'],
        'the server has not judged these dates');
});

test('the countdown of saved dates runs on the store view\'s time when the browser\'s clock disagrees', function () {
    var clock = browserClock('2030-01-01 00:00:00'),
        panel = setUp(clock);

    panel.setDates('2026-06-02 12:30:00', '');
    panel.setWindow('starts_later', '2026-06-02 10:00:00');

    assertLike(panel.remainingText(), 'Starts in 2 hours', 'measured from the time the server judged at');

    // An hour later the dates are cleared and put back, and the countdown is worked out again.
    clock.tick(60 * 60 * 1000);
    panel.setDates('', '');
    panel.setDates('2026-06-02 12:30:00', '');

    assertLike(panel.remainingText(), 'Starts in 1 hour', 'that time moves on as the browser sees time pass');
});

test('the progress of saved dates is measured on the store view\'s time', function () {
    var panel = setUp(browserClock('2030-01-01 00:00:00'));

    panel.setDates('2026-06-02 09:00:00', '2026-06-02 13:00:00');
    panel.setWindow('open', '2026-06-02 10:00:00');

    assertLike(panel.progressWidth(), '25%', 'a quarter of the window has passed on the store view\'s clock');
});

test('the countdown of dates typed and not saved yet runs on the browser\'s clock', function () {
    var panel = setUp(browserClock('2030-01-01 00:00:00'));

    panel.setDates('2026-06-02 12:30:00', '');
    panel.setWindow('starts_later', '2026-06-02 10:00:00');
    panel.setDates('2030-01-01 03:30:00', '');

    assertLike(panel.remainingText(), 'Starts in 3 hours', 'the server has not judged these dates');
});
