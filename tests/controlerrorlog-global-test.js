/**
 * Standalone regression test for the controlErrorLog global initialization.
 *
 * Run: node tests/controlerrorlog-global-test.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');

const root = path.resolve(__dirname, '..');
const managerScript = fs.readFileSync(path.join(root, 'assets/components/controlerrorlog/js/mgr/cel.default.js'), 'utf8');
const webScript = fs.readFileSync(path.join(root, 'assets/components/controlerrorlog/js/web/default.js'), 'utf8');
const pluginSource = fs.readFileSync(path.join(root, 'core/components/controlerrorlog/elements/plugins/plugin.controlerrorlog.php'), 'utf8');

let failures = 0;
function check(condition, name) {
    if (condition) {
        console.log('ok - ' + name);
    } else {
        failures++;
        console.log('not ok - ' + name);
    }
}

function elementStub() {
    return {
        addEventListener: function () {},
        classList: {add: function () {}, remove: function () {}, toggle: function () {}},
        closest: function () { return elementStub(); },
        getAttribute: function () { return ''; },
        setAttribute: function () {},
        innerHTML: '',
        className: '',
        children: [],
        value: '',
        firstChild: null,
        insertBefore: function () {},
        store: {add: function (record) { elementStub.lastRecord = record; }}
    };
}

function createContext() {
    const sandbox = {
        console: console,
        document: {
            getElementById: function () { return elementStub(); },
            querySelector: function () { return elementStub(); },
            querySelectorAll: function () { return []; },
            createElement: function () { return elementStub(); },
            addEventListener: function () {}
        },
        setTimeout: function () {},
        setInterval: function () {},
        clearInterval: function () {},
        alert: function () {},
        location: {href: ''},
        XMLHttpRequest: function () {},
        _: function (key) { return key; },
        MODx: {
            combo: {ComboBox: function () {}},
            Window: function (config) {
                Object.assign(this, config || {});
                this.show = function () {};
                this.hide = function () {};
            },
            Ajax: {request: function (options) { sandbox.__ajax = options; }}
        },
        Ext: {
            Component: function () {},
            extend: function (cls, superClass, props) {
                cls.superclass = {constructor: superClass};
                Object.keys(props || {}).forEach(function (key) {
                    cls.prototype[key] = props[key];
                });
                return cls;
            },
            applyIf: function (obj, config) {
                Object.keys(config).forEach(function (key) {
                    if (obj[key] === undefined) obj[key] = config[key];
                });
                return obj;
            },
            reg: function () {},
            data: {
                Record: {
                    create: function () {
                        return function (values) { Object.assign(this, values); };
                    }
                }
            },
            Msg: {
                prompt: function (title, msg, callback, scope) {
                    sandbox.__counts.prompts++;
                    sandbox.__prompt = {title: title, msg: msg, callback: callback, scope: scope};
                },
                alert: function () {}
            },
            onReady: function () {},
            getCmp: function () { return elementStub(); },
            EventObject: {}
        }
    };
    sandbox.window = sandbox;
    sandbox.__counts = {domListeners: 0, extReady: 0, intervals: 0, prompts: 0};
    sandbox.__prompt = null;
    sandbox.__ajax = null;
    sandbox.__ready = [];
    sandbox.document.addEventListener = function () { sandbox.__counts.domListeners++; };
    sandbox.Ext.onReady = function (callback) {
        sandbox.__counts.extReady++;
        sandbox.__ready.push(callback);
    };
    sandbox.setInterval = function () { sandbox.__counts.intervals++; };

    return vm.createContext(sandbox);
}

function execute(context, code, filename) {
    try {
        vm.runInContext(code, context, {filename: filename});
        return null;
    } catch (error) {
        return error;
    }
}

const managerInline = 'window.controlErrorLog = window.controlErrorLog || {}; window.controlErrorLog.config = {name: "cfg", log_file: "/custom/site_errors.log", log_filename: "site_errors.log"};';
const webInline = 'window.controlErrorLog = window.controlErrorLog || {}; Object.assign(window.controlErrorLog, {token: "tok", config: {format_output: true, last: 7}, connectorUrl: "/connector.php", tooLarge: false, empty: false});';

function managerCase(inlineFirst) {
    const label = inlineFirst ? 'manager: inline config before script' : 'manager: inline config after script';
    const context = createContext();
    let error;

    if (inlineFirst) {
        error = execute(context, managerInline, 'inline.js');
        check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
        error = execute(context, managerScript, 'cel.default.js');
    } else {
        error = execute(context, managerScript, 'cel.default.js');
        check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
        error = execute(context, managerInline, 'inline.js');
    }
    check(!error, label + ' - no ReferenceError' + (error ? ': ' + error.message : ''));
    check(
        !!context.controlErrorLog && context.controlErrorLog.config.name === 'cfg',
        label + ' - config is available'
    );
    check(
        !!context.controlErrorLog && typeof context.controlErrorLog.showLog === 'function',
        label + ' - instance methods are available'
    );
    check(
        !!context.controlErrorLog && context.controlErrorLog.getLogFile() === '/custom/site_errors.log',
        label + ' - log_file from PR #33 is preserved'
    );
    check(
        !!context.controlErrorLog && context.controlErrorLog.getLogFilename() === 'site_errors.log',
        label + ' - log_filename from PR #33 is preserved'
    );
}

function webCase(inlineFirst) {
    const label = inlineFirst ? 'web: inline config before script' : 'web: inline config after script';
    const context = createContext();
    let error;

    if (inlineFirst) {
        error = execute(context, webInline, 'inline.js');
        check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
        error = execute(context, webScript, 'default.js');
    } else {
        error = execute(context, webScript, 'default.js');
        check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
        error = execute(context, webInline, 'inline.js');
    }
    check(!error, label + ' - no ReferenceError' + (error ? ': ' + error.message : ''));
    check(!!context.controlErrorLog && context.controlErrorLog.token === 'tok', label + ' - token is available');
    check(
        !!context.controlErrorLog && typeof context.controlErrorLog.request === 'function',
        label + ' - request method survived both load orders'
    );
    check(
        !!context.controlErrorLog && typeof context.controlErrorLog.toggle === 'function',
        label + ' - toggle method survived both load orders'
    );
    check(
        !!context.controlErrorLog && context.controlErrorLog.config.format_output === true && context.controlErrorLog.config.last === 7,
        label + ' - config fields survived Object.assign'
    );
    check(
        !!context.controlErrorLog && context.controlErrorLog.tooLarge === false && context.controlErrorLog.empty === false,
        label + ' - tooLarge and empty stay booleans'
    );
}

function noInlineCase(name, script, methods) {
    const context = createContext();
    const error = execute(context, script, 'script.js');
    check(!error, name + ' - script executed without inline config' + (error ? ': ' + error.message : ''));
    methods.forEach(function (method) {
        check(
            !!context.controlErrorLog && typeof context.controlErrorLog[method] === 'function',
            name + ' - ' + method + ' is defined'
        );
    });
}

function doubleLoadCase(name, script) {
    const context = createContext();
    const first = execute(context, script, 'script.js');
    const afterFirst = JSON.stringify(context.__counts);
    const second = execute(context, script, 'script.js');
    check(!first && !second, name + ' - can be loaded twice' + ((first || second) ? ': ' + ((first || second).message) : ''));
    check(JSON.stringify(context.__counts) === afterFirst, name + ' - no duplicated listeners or timers');
}

function copyPromptCase(button, text, label) {
    elementStub.lastRecord = null;
    const context = createContext();
    const error = execute(context, managerScript, 'cel.default.js');
    check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
    let readyError = null;
    context.__ready.forEach(function (callback) {
        try { callback(); } catch (e) { readyError = e; }
    });
    check(!readyError, label + ' - onReady completed' + (readyError ? ': ' + readyError.message : ''));
    let showError = null;
    try { context.controlErrorLog.showLog(); } catch (e) { showError = e; }
    check(!showError, label + ' - window opened' + (showError ? ': ' + showError.message : ''));
    let copyError = null;
    try { context.controlErrorLog.window._copy(); } catch (e) { copyError = e; }
    check(!copyError, label + ' - copy handler executed' + (copyError ? ': ' + copyError.message : ''));
    check(context.__counts.prompts === 1 && !!context.__prompt, label + ' - prompt opened');
    if (!context.__prompt || typeof context.__prompt.callback !== 'function') return;

    context.__prompt.callback(button, text);
    if (button === 'ok') {
        check(!!context.__ajax && context.__ajax.params.action === 'mgr/copy', label + ' - copy request sent');
        check(!!context.__ajax && context.__ajax.params.name === text, label + ' - entered name sent');
        if (context.__ajax && context.__ajax.listeners && context.__ajax.listeners.success) {
            context.__ajax.listeners.success.fn({object: {file: 'archive/error_1.log'}, message: ''});
        }
        check(
            !!elementStub.lastRecord && elementStub.lastRecord.id === 'archive/error_1.log'
                && elementStub.lastRecord.name === 'error_1.log',
            label + ' - combo uses relative id and short name'
        );
    } else {
        check(!context.__ajax, label + ' - cancel sends no request');
    }
}

check(
    /window\.controlErrorLog = window\.controlErrorLog \|\| \{\}; window\.controlErrorLog\.config = /.test(pluginSource),
    'plugin: manager inline initializes the global before assigning config'
);
check(
    /Object\.assign\(window\.controlErrorLog, /.test(pluginSource),
    'plugin: frontend inline merges into the global instead of replacing it'
);
check(!/let\s+controlErrorLog\s*=/.test(pluginSource), 'plugin: no let controlErrorLog declaration');
check(managerScript.indexOf('Ext.Msg.prompt(') !== -1, 'manager: copy asks for a name via Ext.Msg.prompt');
check(managerScript.indexOf("name: text || ''") !== -1, 'manager: copy sends the entered name');
['en', 'ru', 'nl'].forEach(function (lang) {
    const lexicon = fs.readFileSync(path.join(root, 'core/components/controlerrorlog/lexicon', lang, 'default.inc.php'), 'utf8');
    check(
        lexicon.indexOf('cel_copy_prompt_title') !== -1 && lexicon.indexOf('cel_copy_prompt_text') !== -1,
        lang + ': prompt lexicon keys are present'
    );
});
check(!/\bvar\b/.test(managerScript) && !/\bvar\b/.test(webScript), 'JS files use only let/const, no var');
check(/this\.config = config/.test(managerScript), 'manager: constructor stores the passed config');
check(/__mgrBootstrapped/.test(managerScript) && /__webBootstrapped/.test(webScript), 'both scripts have bootstrap guards');
check(
    /JSON_HEX_TAG \| JSON_HEX_APOS \| JSON_HEX_QUOT \| JSON_HEX_AMP/.test(pluginSource),
    'plugin: inline JSON is encoded with escaping flags'
);
check(
    /\$configJson === false \? '\{\}' : \$configJson/.test(pluginSource) && /\$inlineJson === false \? '\{\}' : \$inlineJson/.test(pluginSource),
    'plugin: invalid UTF-8 JSON falls back to an empty object'
);

managerCase(true);
managerCase(false);
webCase(true);
webCase(false);
noInlineCase('manager: no inline at all', managerScript, ['showLog', 'refreshLog']);
noInlineCase('web: no inline at all', webScript, ['request', 'toggle', 'setStatusIcons']);
doubleLoadCase('manager', managerScript);
doubleLoadCase('web', webScript);
copyPromptCase('ok', 'Weekly review', 'copy prompt: OK');
copyPromptCase('cancel', 'ignored', 'copy prompt: Cancel');

console.log(failures ? '\n' + failures + ' test(s) failed.' : '\nAll tests passed.');
process.exit(failures ? 1 : 0);
