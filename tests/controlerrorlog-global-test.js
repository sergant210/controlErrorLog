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
function harnessEnv(event, bad) {
    const env = Object.assign({}, process.env, {CEL_EVENT: event});
    if (bad) {
        env.CEL_BAD_UTF8 = '1';
    }

    return env;
}
function renderHarness(env) {
    try {
        return JSON.parse(execFileSync('php', ['-d', 'display_errors=stderr', path.join(root, 'tests/render-inline-config.php')], {
            encoding: 'utf8',
            env: env
        }));
    } catch (error) {
        const stderr = error.stderr ? String(error.stderr) : '';

        throw new Error('render-inline-config.php did not return valid JSON: ' + error.message + (stderr ? '\n' + stderr : ''));
    }
}
const decode = function (value) {
    if (typeof value !== 'string') {
        check(false, 'harness field is not a base64 string');

        return '';
    }

    return Buffer.from(value, 'base64').toString('utf8');
};
const managerRendered = renderHarness(harnessEnv('manager'));
const webRendered = renderHarness(harnessEnv('web'));
const rendered = {
    manager: managerRendered.manager,
    web: webRendered.web,
    token: webRendered.token,
    malicious: managerRendered.malicious,
    lexicon: managerRendered.lexicon
};
const badManagerRendered = renderHarness(harnessEnv('manager', true));
const badWebRendered = renderHarness(harnessEnv('web', true));
const renderedBad = {manager: badManagerRendered.manager, web: badWebRendered.web};

function scriptBody(html) {
    const match = /<script>([\s\S]*?)<\/script>/i.exec(html);

    return match ? match[1] : '';
}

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
        appendChild: function (child) { this.children.push(child); },
        getValue: function () { return this.value; },
        click: function () {},
        remove: function () {},
        store: {add: function (record) { elementStub.lastRecord = record; }}
    };
}

function createContext() {
    const sandbox = {
        console: console,
        document: {
            body: elementStub(),
            getElementById: function () { return elementStub(); },
            querySelector: function () { return elementStub(); },
            querySelectorAll: function () { return []; },
            createElement: function (tag) {
                const element = elementStub();
                element.tag = tag;
                sandbox.__created.push(element);
                return element;
            },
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
            siteId: 'mgr-token',
            combo: {ComboBox: function () {}},
            Window: function (config) {
                Object.assign(this, config || {});
                this.show = function () {};
                this.hide = function () {};
            },
            Ajax: {request: function (options) { sandbox.__ajax = options; }},
            msg: {alert: function (title, msg) { sandbox.__alert = {title: title, msg: msg}; }}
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
                alert: function (title, msg) { sandbox.__alert = {title: title, msg: msg}; }
            },
            onReady: function () {},
            getCmp: function () { return elementStub(); },
            EventObject: {}
        }
    };
    sandbox.window = sandbox;
    sandbox.__created = [];
    sandbox.__download = null;
    sandbox.__downloadMode = 'ok';
    sandbox.__alert = null;
    sandbox.__objectUrls = [];
    sandbox.URLSearchParams = URLSearchParams;
    sandbox.URL = {
        createObjectURL: function () { sandbox.__objectUrls.push('created'); return 'blob:cel'; },
        revokeObjectURL: function () { sandbox.__objectUrls.push('revoked'); }
    };
    sandbox.fetch = function (url, options) {
        sandbox.__download = {url: url, options: options, body: String(options.body)};
        const json = sandbox.__downloadMode === 'json';
        const response = {
            ok: !json,
            headers: {get: function () { return json ? 'application/json; charset=utf-8' : 'application/octet-stream'; }},
            json: function () {
                return {then: function (callback) {
                    callback({success: false, message: 'denied by policy'});
                    return {catch: function () {}};
                }};
            },
            blob: function () {
                return {then: function (callback) {
                    callback({size: 1});
                    return {catch: function () {}};
                }};
            }
        };
        return {then: function (callback) {
            callback(response);
            return {catch: function () {}};
        }};
    };
    sandbox.__domIds = [];
    sandbox.document.getElementById = function (id) {
        sandbox.__domIds.push(id);

        return elementStub();
    };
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

const managerDownloadInline = 'window.controlErrorLog = window.controlErrorLog || {}; window.controlErrorLog.config = {token: "mgr-token", api_url: "/assets/components/controlerrorlog/api.php", connector_url: "/assets/components/controlerrorlog/connector.php"};';

function downloadCase(mode, label) {
    const context = createContext();
    context.__downloadMode = mode;
    let error = execute(context, managerDownloadInline, 'inline.js');
    check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
    error = execute(context, managerScript, 'cel.default.js');
    check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));
    context.Ext.getCmp = function (id) {
        return id === 'controlerrorlog-logfiles'
            ? {getValue: function () { return 'archive/error.log'; }}
            : elementStub();
    };
    context.controlErrorLog.showLog();
    const button = context.controlErrorLog.window.tbar.find(function (item) {
        return item.id === 'errorlog-download-btn';
    });
    check(!!button && typeof button.handler === 'function', label + ' - button handler exists');
    if (!button || typeof button.handler !== 'function') return;

    let handlerError = null;
    try { button.handler.call(context.controlErrorLog.window); } catch (e) { handlerError = e; }
    check(!handlerError, label + ' - handler executed' + (handlerError ? ': ' + handlerError.message : ''));
    const request = context.__download;
    check(!!request, label + ' - request was sent');
    if (!request) return;
    check(request.options.method === 'POST', label + ' - uses POST');
    check(request.url === '/assets/components/controlerrorlog/api.php', label + ' - posts to api.php');
    check(request.url.indexOf('token') === -1 && request.url.indexOf('HTTP_MODAUTH') === -1, label + ' - no token in URL');
    check(request.body.indexOf('token=mgr-token') !== -1, label + ' - token is in the POST body');
    check(request.body.indexOf('action=web%2Fdownload') !== -1, label + ' - action is in the POST body');
    check(request.body.indexOf('file=archive%2Ferror.log') !== -1, label + ' - file is in the POST body');
    if (mode === 'json') {
        check(!!context.__alert && context.__alert.msg === 'denied by policy', label + ' - JSON failure is shown');
    } else {
        check(context.__objectUrls.join(',') === 'created,revoked', label + ' - stream is saved as a file');
        const link = context.__created.find(function (element) { return element.tag === 'a'; });
        check(!!link && link.download === 'error.log', label + ' - download name comes from the request');
    }
}

function inlineCase(label, encodedHtml, seed, checkEscaping) {
    const html = decode(encodedHtml);
    check(html.split(/<\/script>/i).length === 2, label + ' - exactly one closing script tag');
    check(html.indexOf('</script><script>') === -1, label + ' - no injected script tag');
    // Deliberately pinned to the HEX_* flags: default json_encode() would escape only the slash.
    if (checkEscaping !== false) {
        check(
            html.indexOf('\\u003C') !== -1 && html.indexOf('\\u0026') !== -1
                && html.indexOf('\\u0027') !== -1 && html.indexOf('\\u0022') !== -1,
            label + ' - JSON_HEX flags escaped tag and quotes'
        );
    }
    const body = scriptBody(html);
    check(body.length > 0, label + ' - inline script was generated');
    const context = createContext();
    if (seed) {
        context.controlErrorLog = seed;
    }
    const first = execute(context, body, 'inline.js');
    check(!first, label + ' - inline executes' + (first ? ': ' + first.message : ''));
    const second = execute(context, body, 'inline.js');
    check(!second, label + ' - inline can execute twice');

    return {context: context, body: body};
}

const managerResult = inlineCase('plugin manager', rendered.manager.html[0], {sentinel: 42});
const renderedManagerContext = managerResult.context;
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.sentinel === 42
        && renderedManagerContext.controlErrorLog.config.name === rendered.malicious,
    'plugin manager: config is merged into the existing global'
);
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.config.log_file === '/logs/error.log',
    'plugin manager: config fields reach the client'
);
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.config.token === rendered.token,
    'plugin manager: session token reaches the client for downloads'
);
check(
    !!renderedManagerContext.controlErrorLog && renderedManagerContext.controlErrorLog.config.api_url === '/assets/components/controlerrorlog/api.php',
    'plugin manager: api.php URL reaches the client for downloads'
);
check(
    rendered.manager.js.some(function (url) { return url.indexOf('?v=') !== -1; }),
    'plugin manager: asset URL is cache-busted'
);

const webResult = inlineCase('plugin web', rendered.web.startup[0], {sentinel: 42});
const renderedWebContext = webResult.context;
check(
    !!renderedWebContext.controlErrorLog && renderedWebContext.controlErrorLog.sentinel === 42
        && renderedWebContext.controlErrorLog.token === rendered.token,
    'plugin web: Object.assign preserves the existing global'
);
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

const badManagerResult = inlineCase('plugin manager invalid UTF-8', renderedBad.manager.html[0], null, false);
const badManager = badManagerResult.context;
check(
    !!badManager.controlErrorLog && Object.keys(badManager.controlErrorLog.config).length === 0,
    'plugin manager: invalid UTF-8 falls back to an empty config'
);
const badWebResult = inlineCase('plugin web invalid UTF-8', renderedBad.web.startup[0], null, false);
const badWeb = badWebResult.context;
check(
    !!badWeb.controlErrorLog && Object.keys(badWeb.controlErrorLog).length === 0,
    'plugin web: invalid UTF-8 falls back to an empty object'
);
check(badManagerResult.body.indexOf('config = {}') !== -1, 'plugin manager: empty fallback literal is generated');
check(badWebResult.body.indexOf('Object.assign(window.controlErrorLog, {})') !== -1, 'plugin web: empty fallback literal is generated');

['en', 'ru', 'nl'].forEach(function (language) {
    const entry = rendered.lexicon[language];
    check(
        !!entry && !!entry.title && entry.title !== 'cel_copy_prompt_title'
            && !!entry.text && entry.text !== 'cel_copy_prompt_text',
        language + ': prompt lexicon entries are localized'
    );
});

const chunk = decode(rendered.web.blocks[0]);
['side-panel-wrapper', 'side-button-open', 'side-button-refresh', 'side-button-clear', 'side-panel-close-button'].forEach(function (id) {
    check(chunk.indexOf('id="' + id + '"') !== -1, 'frontend chunk contains ' + id);
});

check(rendered.web.chunkName === 'errorLogPanel.tpl', 'plugin web requests the real panel chunk');
check(rendered.manager.permissionChecks.indexOf('error_log_view') !== -1, 'plugin manager checks error_log_view');
check(rendered.web.permissionChecks.indexOf('error_log_view') !== -1, 'plugin web checks error_log_view');
check(
    rendered.manager.processorCalls.some(function (call) {
        return call.action === 'mgr/get' && call.properties.includeContent === false;
    }),
    'plugin manager requests config without log content'
);
check(
    rendered.web.processorCalls.some(function (call) {
        return call.action === 'web/get' && call.properties.includeContent === false
            && call.properties.token === rendered.token;
    }),
    'plugin web requests config with the session token'
);
check(
    rendered.web.authChecks.indexOf('mgr') !== -1 && rendered.web.authChecks.indexOf('web') !== -1,
    'plugin web checks both manager and frontend authentication'
);

const webDom = createContext();
execute(webDom, webScript, 'default.js');
['side-panel-wrapper', 'side-button-open', 'side-button-refresh', 'side-button-clear', 'side-panel-close-button'].forEach(function (id) {
    check(webDom.__domIds.indexOf(id) !== -1, 'web script queries ' + id);
});
// The test file itself contains the word "var" in the checking regex, so only product assets are checked.
execFileSync('git', ['ls-files', '*.js'], {encoding: 'utf8'}).trim().split('\n')
    .filter(function (file) { return file && file.indexOf('tests/') !== 0; })
    .forEach(function (file) {
    const source = fs.readFileSync(path.join(root, file), 'utf8');
    check(!/\bvar\b/.test(source), file + ' uses only let/const, no var');
});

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
copyPromptCase('ok', '', 'copy prompt: empty name');
function downloadAfterRefreshCase(label) {
    const context = createContext();
    let error = execute(context, managerDownloadInline, 'inline.js');
    check(!error, label + ' - inline executed' + (error ? ': ' + error.message : ''));
    error = execute(context, managerScript, 'cel.default.js');
    check(!error, label + ' - script executed' + (error ? ': ' + error.message : ''));

    context.Ext.get = function () {
        return {getValue: function () { return 'archive/error.log'; }};
    };
    context.Ext.getCmp = function (id) {
        if (id === 'controlerrorlog-logfiles') {
            return {getValue: function () { return 'archive/error.log'; }};
        }
        const stub = elementStub();
        stub.disable = function () {};
        stub.enable = function () {};
        stub.setText = function () { return stub; };
        stub.setValue = function () { return stub; };
        stub.update = function () { return stub; };
        stub.show = function () { return stub; };
        stub.hide = function () { return stub; };
        stub.templ = 'Total: ';
        stub.body = {addClass: function () {}, removeClass: function () {}};
        return stub;
    };

    context.controlErrorLog.showLog();
    // Simulate the refresh that the window "show" listener triggers.
    context.controlErrorLog.window._refresh();
    const refreshAjax = context.__ajax;
    check(!!refreshAjax && refreshAjax.params && refreshAjax.params.action === 'mgr/get', label + ' - refresh requested');
    let refreshError = null;
    if (refreshAjax && refreshAjax.listeners && refreshAjax.listeners.success) {
        try {
            refreshAjax.listeners.success.fn({
                object: {
                    name: 'error.log',
                    log: '',
                    empty: false,
                    size: '1Kb',
                    tooLarge: false,
                    messages_count: 1,
                    format_output: true,
                    last: 15,
                    from_cache: false,
                    tpl: '<table></table>'
                }
            });
        } catch (e) {
            refreshError = e;
        }
    }
    check(!refreshError, label + ' - refresh handler executed' + (refreshError ? ': ' + refreshError.message : ''));
    check(context.controlErrorLog.config.messages_count === 1, label + ' - refreshed fields applied');
    check(context.controlErrorLog.config.api_url === '/assets/components/controlerrorlog/api.php', label + ' - api_url survived refresh');
    check(context.controlErrorLog.config.token === 'mgr-token', label + ' - token survived refresh');
    check(context.controlErrorLog.config.connector_url === '/assets/components/controlerrorlog/connector.php', label + ' - connector_url survived refresh');

    const button = context.controlErrorLog.window.tbar.find(function (item) {
        return item.id === 'errorlog-download-btn';
    });
    check(!!button && typeof button.handler === 'function', label + ' - button handler exists');
    if (!button) return;

    let handlerError = null;
    try { button.handler.call(context.controlErrorLog.window); } catch (e) { handlerError = e; }
    check(!handlerError, label + ' - handler executed' + (handlerError ? ': ' + handlerError.message : ''));
    check(!context.__alert, label + ' - no error alert after refresh');
    const request = context.__download;
    check(!!request, label + ' - request was sent');
    if (!request) return;
    check(request.url === '/assets/components/controlerrorlog/api.php', label + ' - posts to api.php');
    check(request.body.indexOf('token=mgr-token') !== -1, label + ' - token survived refresh');
    check(request.body.indexOf('action=web%2Fdownload') !== -1, label + ' - action is in the POST body');
}

downloadCase('ok', 'download handler: success');
downloadCase('json', 'download handler: denied');
downloadAfterRefreshCase('download after refresh');

console.log(failures ? '\n' + failures + ' test(s) failed.' : '\nAll tests passed.');
process.exit(failures ? 1 : 0);
