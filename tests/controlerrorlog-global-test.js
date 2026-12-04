/**
 * Standalone regression test for the controlErrorLog global initialization.
 *
 * Run: node tests/controlerrorlog-global-test.js
 */
const fs = require('fs');
const path = require('path');
const vm = require('vm');
const {execFileSync} = require('child_process');

const root = path.resolve(__dirname, '..');
const managerScript = fs.readFileSync(path.join(root, 'assets/components/controlerrorlog/js/mgr/cel.default.js'), 'utf8');
const webScript = fs.readFileSync(path.join(root, 'assets/components/controlerrorlog/js/web/default.js'), 'utf8');
const rendered = JSON.parse(execFileSync('php', [path.join(root, 'tests/render-inline-config.php')], {encoding: 'utf8'}));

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
    if (context.__prompt) {
        check(
            context.__prompt.title === 'cel_copy_prompt_title' && context.__prompt.msg === 'cel_copy_prompt_text',
            label + ' - prompt uses lexicon keys'
        );
    }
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

function scriptBody(html) {
    const match = /<script>([\s\S]*?)<\/script>/i.exec(html);

    return match ? match[1] : '';
}

function inlineCase(label, html) {
    const body = scriptBody(html);
    check(body.length > 0, label + ' - inline script was generated');
    check(body.indexOf('</script>') === -1, label + ' - generated script has no unescaped closing tag');
    const context = createContext();
    const first = execute(context, body, 'inline.js');
    check(!first, label + ' - inline executes' + (first ? ': ' + first.message : ''));
    const second = execute(context, body, 'inline.js');
    check(!second, label + ' - inline can execute twice');

    return context;
}

const renderedManagerContext = inlineCase('plugin manager', rendered.manager.html[0]);
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.config.name === rendered.malicious,
    'plugin manager: config value with </script> is applied safely'
);
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.config.log_file === '/logs/error.log',
    'plugin manager: config fields reach the client'
);
check(
    rendered.manager.js.some(function (url) { return url.indexOf('?v=') !== -1; }),
    'plugin manager: asset URL is cache-busted'
);

const renderedWebContext = inlineCase('plugin web', rendered.web.startup[0]);
check(!!renderedWebContext.controlErrorLog && renderedWebContext.controlErrorLog.token === rendered.token, 'plugin web: token is applied');
check(
    !!renderedWebContext.controlErrorLog && renderedWebContext.controlErrorLog.log === rendered.malicious,
    'plugin web: log content with </script> is applied safely'
);
check(
    !!renderedWebContext.controlErrorLog && renderedWebContext.controlErrorLog.empty === false
        && renderedWebContext.controlErrorLog.tooLarge === false && renderedWebContext.controlErrorLog.messages_count === 2,
    'plugin web: boolean and numeric config values keep their types'
);
check(
    rendered.web.scripts.some(function (url) { return url.indexOf('/js/web/default.js') !== -1; }),
    'plugin web: frontend script is registered'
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
