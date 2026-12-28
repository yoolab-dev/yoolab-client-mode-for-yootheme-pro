/*
 * YOOtheme's builder list, Client Mode side. Comfort only: the server decides what is saved.
 *
 * - Everybody: a pencil on the elements a client can edit, through YOOtheme's own `statusIconsNode` event.
 * - Clients (`.yoolab-client` on <html>, see editor.css): elements that are not released are dimmed, no drag and drop.
 *
 * Internal YOOtheme API (event bus, `statusIconsNode`, `statusesNode`, `Builder.path`): checked with 5.0.60. When it
 * changes the icons go away; nothing else does.
 */
const MARK = 'yoolab_client';
const OPEN = 'yoolab_client_open';
// Same list as Content::CODE_TYPES.
const CODE_TYPES = ['html', 'code'];
const client = window.yootheme?.customizer?.clientmode?.client === true;

const ReleasedIcon = {
    name: 'YoolabClientIcon',
    props: { tooltipDirection: { type: String, default: 'bottom' } },
    render(h) {
        const title = client ? 'You can edit this' : 'Clients can edit this';
        return h('span', {
            staticClass: 'yoolab-client-icon',
            attrs: { title, role: 'img', 'aria-label': title, 'uk-tooltip': `delay: 500; pos: ${this.tooltipDirection}` },
        });
    },
};

function released(node, builder) {
    if (!node || CODE_TYPES.includes(node.type)) {
        return false;
    }
    if (client) {
        return node.props?.[OPEN] === true;
    }
    // The node first, then its ancestors: the mark is inherited.
    return typeof builder?.path === 'function' && builder.path(node).some((n) => n.props?.[MARK]);
}

// Sections, rows and columns get the icon only where the agency set it; what is inside shows its own.
function showsIcon(node, builder) {
    const own = Boolean(node.props?.[MARK]);
    return released(node, builder) && (own || Boolean(builder?.type?.(node)?.element));
}

function attach(bus) {
    bus.on('statusIconsNode', ({ origin, result = [] } = {}, node) =>
        showsIcon(node, origin?.Builder) ? [...result, { component: ReleasedIcon }] : result);
    if (client) {
        bus.on('statusesNode', ({ origin, result = [] } = {}, node) =>
            released(node, origin?.Builder) ? result : [...result, 'yoolab-locked']);
    }
}

if (client) {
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
