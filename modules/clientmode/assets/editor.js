/*
 * YOOtheme's builder list, Client Mode side. Comfort only: the server decides what is saved.
 *
 * - Everybody: a pencil on the elements a client can edit, through YOOtheme's own `statusIconsNode` event.
 * - The agency: "Client can edit" only where clients get to, a word about an element released or locked by what is around
 *   it, and "Keep locked" (with a lock in the list) only inside something released.
 * - Clients (`.yoolab-client` on <html>, see editor.css): elements they cannot edit are grey with a lock, no drag and
 *   drop, and a refused save says why.
 *
 * Internal YOOtheme API (event bus, `statusIconsNode`, `statusesNode`, `prepareFields`, `Builder.path`, `Builder.prefix`): checked with 5.0.60. When it
 * changes the icons go away; nothing else does.
 */
const MARK = 'yoolab_client';
const LOCK = 'yoolab_client_lock';
const OPEN = 'yoolab_client_open';
const BOUND = 'yoolab_client_bound_';
const client = window.yootheme?.customizer?.clientmode?.client === true;

// YOOtheme's translator, which every one of its components has. English until the first one is there.
let translator;
function translate(text, values = {}) {
    translator ??= [...document.querySelectorAll('div')].find((el) => typeof el.__vue__?.$t === 'function')?.__vue__;
    return translator ? translator.$t(text, values) : text.replace(/%(\w+)%/g, (all, key) => values[key] ?? all);
}

function sign(h, title, direction, modifier = '') {
    const attrs = { role: 'img', 'aria-label': title };
    // For a client a click on the sign opens the element (editor.css), whose panel says the same: no target of its own.
    return h('span', {
        staticClass: `yoolab-client-icon${modifier}`,
        attrs: client ? attrs : { ...attrs, title, 'uk-tooltip': `delay: 500; pos: ${direction}` },
    });
}

const ReleasedIcon = {
    name: 'YoolabClientIcon',
    props: { node: { type: Object, default: null }, tooltipDirection: { type: String, default: 'bottom' } },
    render(h) {
        return sign(h, client ? translate('You can edit this') : translate('Clients can edit this'), this.tooltipDirection);
    },
};

// For clients: what is not released. For the agency: what it took out of a release.
const LockedIcon = {
    name: 'YoolabClientLocked',
    props: ReleasedIcon.props,
    render(h) {
        const title = client ? translate('Managed by your agency') : translate('Kept locked for clients');
        return sign(h, title, this.tooltipDirection, ' yoolab-client-icon-locked');
    },
};

// For the agency. The node first, then its ancestors: both marks are inherited, and the lock wins (LayoutMerger::released()).
const carrier = (nodes, mark) => nodes.find((n) => n.props?.[mark]);
const lineage = (node, builder) => (typeof builder?.path === 'function' ? builder.path(node) : []);

function released(node, builder) {
    if (client) {
        return node.props?.[OPEN] === true;
    }
    const nodes = lineage(node, builder);
    return Boolean(carrier(nodes, MARK)) && !carrier(nodes, LOCK);
}

// Released, and with something to edit: a content field not filled by dynamic content, or something inside that has one (an
// item of a grid, an element of a sublayout, through its rows and columns).
function editable(node, builder) {
    const type = node && builder?.type?.(node);
    if (!type) {
        return false;
    }
    const bound = (name) => (client ? node.props?.[BOUND + name] : node.source?.props?.[name]);
    return ((type.yoolab_client_fields ?? []).some((name) => !bound(name)) && released(node, builder))
        || ((type.yoolab_client_items === true || !type.element) && (node.children ?? []).some((child) => editable(child, builder)));
}

// Sections, rows and columns get the icon only where the agency set it; what is inside shows its own.
function showsIcon(node, builder) {
    return builder?.type?.(node)?.element ? editable(node, builder) : Boolean(node?.props?.[MARK]) && released(node, builder);
}

// Clients work on pages only: not on templates, the footer, menu items or modules and widgets.
const onPage = (builder) => builder?.prefix === 'page#';

function explainMark({ origin } = {}, fields) {
    const { builder, node } = origin ?? {};
    if (!Array.isArray(fields) || !node || !builder?.path) {
        return;
    }
    const around = lineage(node, builder).slice(1);
    const from = carrier(around, MARK);
    const lockedBy = carrier(around, LOCK);
    const name = (n) => translate(builder.type(n)?.title ?? 'element');
    const drop = (mark) => {
        const at = fields.findIndex((field) => field.name === mark);
        if (at >= 0) {
            fields.splice(at, 1);
        }
    };
    if (!onPage(builder)) {
        drop(MARK);
        drop(LOCK);
        return;
    }
    // One that is ticked stays in sight, so it can be unticked: a copy may have left its section.
    if ((!from || lockedBy) && !node.props?.[LOCK]) {
        drop(LOCK);
    }
    const field = fields.find((f) => f.name === MARK);
    if (field && lockedBy) {
        field.description = translate('No effect here: "Keep locked" is ticked on the %element% around it.', { element: name(lockedBy) });
    } else if (field && from) {
        field.description = translate('Already released: "Client can edit" is ticked on the %element% around it.', { element: name(from) });
    }
}

function icon(node, builder) {
    if (!onPage(builder)) {
        return null;
    }
    if (showsIcon(node, builder)) {
        return ReleasedIcon;
    }
    if (client) {
        return builder?.type?.(node)?.element ? LockedIcon : null;
    }
    return node?.props?.[LOCK] && carrier(lineage(node, builder), MARK) ? LockedIcon : null;
}

function attach(bus) {
    bus.on('statusIconsNode', ({ origin, result = [] } = {}, node) => {
        const component = icon(node, origin?.Builder);
        return component ? [...result, { component }] : result;
    });
    if (client) {
        bus.on('statusesNode', ({ origin, result = [] } = {}, node) =>
            editable(node, origin?.Builder) ? result : [...result, 'yoolab-locked']);
    } else {
        bus.on('prepareFields', explainMark);
    }
}

// YOOtheme's editor drops the answer to a refused save without a word. The edits stay in the editor, so the client can still copy
// them or correct the value and save again. 401 is YOOtheme's own: it asks to sign in again.
async function explain(response) {
    const answer = await response.clone().json().catch(() => null);
    // Our own answers begin with these words, in the language of the editor.
    const text = typeof answer === 'string' && ['Not saved.', translate('Not saved.')].some((start) => answer.startsWith(start))
        ? answer
        : translate('Not saved (error %code%). Copy your new texts and ask your agency.', { code: response.status });
    const message = document.createElement('span');
    message.textContent = text;
    window.UIkit?.notification({ message: message.outerHTML, status: 'danger', pos: 'top-center', timeout: 0, group: 'yoolab-client' });
}

function watchSaves() {
    const send = window.fetch;
    window.fetch = async function (input, init) {
        const response = await send.call(this, input, init);
        const url = new URL(input?.url ?? input, location.href);
        const route = url.searchParams.get('yootheme') ?? url.searchParams.get('p');
        if (route === 'page' && (init?.method ?? input?.method) === 'POST') {
            window.UIkit?.notification?.closeAll?.('yoolab-client');
            if (!response.ok && response.status !== 401) {
                explain(response);
            }
        }
        return response;
    };
}

if (client) {
    watchSaves();
    document.documentElement.classList.add('yoolab-client');
    for (const type of ['pointerdown', 'mousedown', 'touchstart', 'dragstart']) {
        document.addEventListener(type, (event) => {
            if (event.target instanceof Element && event.target.closest('.yo-builder, .uk-sortable')) {
                event.stopPropagation();
            }
        }, true);
    }
}

// Right away when possible: the builder may be drawn within the first moments ("Edit content" links open it directly),
// and YOOtheme computes the icons only once per element.
function connect(tries = 0) {
    const bus = window.Vue?.events ?? [...document.querySelectorAll('div')].find((el) => el.__vue__)?.__vue__?.$events;
    if (typeof bus?.on === 'function') {
        attach(bus);
    } else if (tries < 1500) {
        setTimeout(connect, 20, tries + 1);
    } else {
        console.warn('[clientmode] customizer event bus not found: the "client can edit" icons are off.');
    }
}

connect();
