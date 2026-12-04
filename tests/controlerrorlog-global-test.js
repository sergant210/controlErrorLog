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
        value: ''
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
            Window: function () {},
            Ajax: {request: function () {}}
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
            onReady: function () {},
            getCmp: function () { return elementStub(); },
            EventObject: {}
        }
    };
    sandbox.window = sandbox;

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

function managerCase(inlineFirst) {
    const label = inlineFirst ? 'manager: inline config before script' : 'manager: inline config after script';
    const context = createContext();
    const inline = 'window.controlErrorLog = window.controlErrorLog || {}; window.controlErrorLog.config = {name: "cfg"};';
    let error;

    if (inlineFirst) {
        error = execute(context, inline, 'inline.js');
        check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
        error = execute(context, managerScript, 'cel.default.js');
    } else {
        error = execute(context, managerScript, 'cel.default.js');
        check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
        error = execute(context, inline, 'inline.js');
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
}

function webCase(inlineFirst) {
    const label = inlineFirst ? 'web: inline config before script' : 'web: inline config after script';
    const context = createContext();
    const inline = 'window.controlErrorLog = window.controlErrorLog || {}; Object.assign(window.controlErrorLog, {token: "tok", config: {format_output: true}});';
    let error;

    if (inlineFirst) {
        error = execute(context, inline, 'inline.js');
        check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
        error = execute(context, webScript, 'default.js');
    } else {
        error = execute(context, webScript, 'default.js');
        check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
        error = execute(context, inline, 'inline.js');
    }
    check(!error, label + ' - no ReferenceError' + (error ? ': ' + error.message : ''));
    check(
        !!context.controlErrorLog && context.controlErrorLog.token === 'tok',
        label + ' - token is available'
    );
    check(
        !!context.controlErrorLog && typeof context.controlErrorLog.request === 'function',
        label + ' - request method survived both load orders'
    );
    check(
        !!context.controlErrorLog && typeof context.controlErrorLog.toggle === 'function',
        label + ' - toggle method survived both load orders'
    );
}

managerCase(true);
managerCase(false);
webCase(true);
webCase(false);

console.log(failures ? '\n' + failures + ' test(s) failed.' : '\nAll tests passed.');
process.exit(failures ? 1 : 0);
