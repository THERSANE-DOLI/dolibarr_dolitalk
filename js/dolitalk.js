/* Copyright (C) 2026		John BOTELLA
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program. If not, see <https://www.gnu.org/licenses/>.
 */

/**
 * Tool Dolibarr.tools.talk: the bubble of DoliTalk on every internal page.
 *
 * - Tabs: « This card » (thread of the card, on cards), « Conversations » (direct conversations), « Colleagues »
 *   (directory, a click opens the direct conversation). Another module may add a tab (addTab, event dolitalk:tabs).
 * - Every call is checked by the server (ajax/talk.php): user, right, membership; thread of a card: its signed key.
 * - Text only: built with textContent, links http(s) made clickable, new lines kept by CSS. Never innerHTML for a text
 *   (the photos are made on the server).
 * - Real time (module Real time): events « talk » with numbers only (msg, edit, del, read, mute, typing), then the
 *   message is read again by the API. Without it: the open conversation every 20 s, the unread counts every 60 s
 *   (visible tab).
 * - Heads: a new message while the panel is closed shows the portrait of its author beside the bubble (state kept in
 *   the browser, shared by the tabs). Sounds: played once, by one tab only (the one the user looks at, else the last
 *   one used), chosen together by the tabs of the user (BroadcastChannel).
 * - Place: the administrator sets the default one; each user may move the bubble (right click, « Move »), it is kept
 *   anchored to the nearest corner, or fold it on the edge. Floating bubbles of other modules are avoided by the
 *   convention data-dol-floating (local layer, until a shared tool Dolibarr.tools.floating exists).
 */
(function () {
	'use strict';

	if (typeof window === 'undefined' || !window.Dolibarr || Dolibarr.checkToolExist('talk')) {
		return;
	}

	const ctx = (key, fallback) => Dolibarr.getContextVar('talk.' + key, fallback);
	/** Context var holding an object as JSON (the context vars hold strings, numbers and booleans only) */
	const ctxJson = (key) => {
		try {
			const v = JSON.parse(String(ctx(key, '') || 'null'));
			return v && typeof v === 'object' ? v : null;
		} catch (e) {
			return null;
		}
	};
	const me = parseInt(ctx('userId', 0), 10) || 0;
	const entity = parseInt(ctx('entity', 1), 10) || 1;
	const url = String(ctx('ajax', ''));
	const can = {
		messaging: !!parseInt(ctx('messaging', 0), 10),
		threads: !!parseInt(ctx('threads', 0), 10),
		move: !!parseInt(ctx('canMove', 1), 10),
		groupsCreate: !!parseInt(ctx('groupsCreate', 0), 10),
		groupsManage: !!parseInt(ctx('groupsManage', 0), 10),
	};
	const POLL_OPEN_MS = 20000;
	const POLL_SUMMARY_MS = 60000;
	const SIZE = 44;
	const MARGIN = 20;
	const SNAP = 16;
	const ALIGN = 12;
	const GAP = 12;
	// In the rail of Inbox: 3, above its icon (0.18.0)
	const HEADS_MAX = String(ctx('embed', '')) === 'inbox' ? 3 : 5;
	// Held down this long (mouse, pen), the bubble is grabbed and follows the pointer
	const HOLD_MS = 450;
	const SMALL = 600;
	/** A computer, not a phone nor a tablet (an iPad says it is a Mac, but with a touch screen) */
	const ON_PC = !/Android|iPhone|iPad|iPod|Mobi/i.test(navigator.userAgent) && !(/Macintosh/.test(navigator.userAgent) && navigator.maxTouchPoints > 1);
	// Size of the panel: default, smallest, two columns from, large size of the button « Enlarge »
	const PANEL = { w: 380, h: 520, minW: 320, minH: 360, two: 560, bigW: 960, bigH: 680 };
	// Third column, the details of the conversation (0.19.0): the panel filling its place (application, Inbox), this wide
	const INFO_MIN = 1100;
	const store = 'dolitalk-' + entity + '-' + me;
	// The six reactions (lot T4b): code stored by the server => emoji drawn by the browser
	const REACTIONS = { like: '\u{1F44D}', love: '\u2764\uFE0F', laugh: '\u{1F602}', wow: '\u{1F62E}', sad: '\u{1F622}', thanks: '\u{1F64F}' };
	// Files joined to a message: limits of the setup of Dolibarr
	const UPLOAD_MAX_KB = parseInt(ctx('uploadMaxKb', 0), 10) || 0;
	const MAX_FILES = parseInt(ctx('maxFiles', 10), 10) || 10;
	// Application page (app.php, lot T6a): the panel takes the whole window, no bubble
	const APP = !!parseInt(ctx('app', 0), 10);
	const APP_URL = String(ctx('appUrl', ''));
	// In the application of the module Inbox (0.18.0): a space of its own beside the mail, no bubble. The panel is open
	// while that space is shown. FULL: the panel fills its place (the window or the space), never moved nor resized.
	const EMBED = String(ctx('embed', '')) === 'inbox';
	const FULL = APP || EMBED;
	// The module Inbox is there: its settings are offered
	const INBOX = !!parseInt(ctx('inboxAvailable', 0), 10);
	// QR code to install the application on a phone (setting of the administrator, on by default)
	// A trusted device (lot RT6b): no session, its calls carry the header of DoliTalk
	const DEVICE = !!parseInt(ctx('device', 0), 10);
	// QR code to install the application on a phone (setting of the administrator, on by default); never from a device
	const QR = !!parseInt(ctx('qrInstall', 1), 10) && !DEVICE;
	// The QR code pairs the phone as a trusted device (brick there and on)
	const PAIRING = !!parseInt(ctx('devicePairing', 0), 10) && !DEVICE;
	// Calls by a video service plugged in (lot T8)
	const CALLS = !!parseInt(ctx('calls', 0), 10);
	// Screens shown in place of the lists (not tabs): settings, status, a group, a new group, all the groups, the phone
	const SCREENS = ['settings', 'status', 'group', 'groupnew', 'groupsall', 'phone', 'related'];

	const S = {
		// Third column of the details hidden by the user (kept on this computer)
		infoOff: local(store + '-info-off', '0') === '1',
		token: String(ctx('token', '')),
		open: false,
		// Unread shown on the visible heads (left out of the badge of the button)
		headsUnread: 0,
		// Unread shown on the head of the thread of the card (left out of the badge of the button too)
		cardHeadUnread: 0,
		wide: false,
		tab: '',
		listTab: 'talks',
		conv: null,
		card: null,
		convs: new Map(),
		summary: [],
		summaryLoaded: false,
		people: {},
		colleagues: [],
		search: '',
		realtime: false,
		stopped: false,
		timers: { view: 0, summary: 0, card: 0, read: 0, typing: 0, typingShown: 0, find: 0, draft: 0 },
		// Search in the open conversation (0.20.0): {conv, q, hits, i, busy}, null when closed
		find: null,
		// Files of the open conversation from the server (details, 0.21.0): {cid, sig, total, list, more, loading}
		files: null,
		// The details show all the files of this conversation (its id), 0: the details
		filesAll: 0,
		typingSent: 0,
		prefs: { bubble: ctxJson('prefs.bubble'), panel: ctxJson('prefs.panel'), sounds: Object.assign({ on: 1, notify: 0, direct: 70, group: 50, mention: 80, call: 80 }, ctxJson('prefs.sounds') || {}), preview: Object.assign({ mode: 'direct', off: [] }, ctxJson('prefs.preview') || {}), emoji: Object.assign({ smileys: 1, recent: [] }, ctxJson('prefs.emoji') || {}), inbox: Object.assign({ on: 1, count: 1 }, ctxJson('prefs.inbox') || {}) },
		// Status of the colleagues (user => {s, m, until, seen}) and his own one
		presence: {},
		me: Object.assign({ s: 'online', m: '', until: 0, seen: 0 }, ctxJson('me') || {}),
		showPresence: !!parseInt(ctx('presence', 1), 10),
		place: Object.assign({ v: 'bottom', h: 'left', x: MARGIN, y: MARGIN }, ctxJson('place') || {}),
		moving: null,
		droppedAt: 0,
		panelDrag: null,
		resizing: null,
		peeking: false,
		escShort: false,
		big: false,
		extraTabs: [],
		// Screen of a group: its id, what the server said, where « Back » goes (talks, groupsall, conv)
		group: { id: 0, info: null, back: 'talks', conv: null },
		oldTalksOpen: false,
		// Search in his conversations (lot T5): text typed, results
		talkSearch: '',
		hits: null,
		// Threads of the objects linked to the card (« fils liés »), each one with its signed key
		related: [],
	};
	let ui = null;
	// « @ » in the field of the conversation (made with the panel)
	let mentions = null;
	// Emojis of the field: smileys typed, list of « : » and the picker (0.17.0)
	let emojis = null;

	// ---------- Texts ----------

	function t(key, ...args) {
		const L = Dolibarr.tools.langs;
		return L && L.transNoEntities ? L.transNoEntities(key, ...args) : key;
	}
	async function loadLangs() {
		const L = Dolibarr.tools.langs;
		if (!L) {
			return;
		}
		try {
			await L.setLocale(Dolibarr.getContextVar('MAIN_LANG_DEFAULT', 'en_US'), true);
			// The langs tool keeps the translations in the browser: after an update of the module, cleared once
			// One stamp per instance: several Dolibarr may share an origin
			const where = 'dolitalk-lang-stamp|' + Dolibarr.getContextVar('DOL_LANG_INTERFACE_URL', '');
			const stamp = String(ctx('langStamp', ''));
			if (stamp !== local(where, '') && L.clearCache) {
				// The interface of the translations is also kept 24 h by the browser itself (HTTP cache, same address
				// whatever the version): asked again first, else the old translations would come back
				const iface = Dolibarr.getContextVar('DOL_LANG_INTERFACE_URL', '');
				const locale = typeof L.currentLocale === 'string' && L.currentLocale ? L.currentLocale : Dolibarr.getContextVar('MAIN_LANG_DEFAULT', 'en_US');
				if (iface) {
					await fetch(iface + '?' + new URLSearchParams({ domain: 'dolitalk@dolitalk', local: locale }).toString(), { cache: 'reload', credentials: 'same-origin' }).catch(() => {});
				}
				await L.clearCache(true);
				local(where, '', stamp);
			}
			await L.load('dolitalk@dolitalk');
		} catch (e) {
			// Keys shown as they are: the bubble still works
		}
	}
	/** Read (or write when a value is given) the storage of the browser, which may be missing */
	function local(key, fallback, value) {
		try {
			if (value !== undefined) {
				localStorage.setItem(key, value);
				return value;
			}
			const v = localStorage.getItem(key);
			return v === null ? fallback : v;
		} catch (e) {
			return fallback;
		}
	}

	// ---------- Calls ----------

	async function call(action, params = {}, post = false, retried = false) {
		const data = new URLSearchParams(Object.assign({ action }, params));
		let resp;
		if (post) {
			data.append('token', S.token);
			resp = await fetch(url, { method: 'POST', credentials: 'same-origin', body: data, headers: Object.assign(realtimeHeaders(), deviceHeaders()) });
		} else {
			resp = await fetch(url + '?' + data.toString(), { credentials: 'same-origin', cache: 'no-store', headers: deviceHeaders() });
		}
		let r = {};
		try {
			r = await resp.json();
		} catch (e) {
			r = { error: 'network' };
		}
		deviceGone(resp, r);
		if (resp.status === 403 && r.error === 'bad_token' && !retried) {
			// Another tab renewed the token of the session: the current one, then once again
			const tk = await fetch(url + '?action=token', { credentials: 'same-origin', cache: 'no-store' }).then(x => x.json()).catch(() => ({}));
			if (tk.token) {
				S.token = tk.token;
				return call(action, params, post, true);
			}
		}
		if (!resp.ok) {
			const err = new Error(r.error || ('status ' + resp.status));
			err.code = r.error || '';
			err.status = resp.status;
			err.data = r;
			throw err;
		}
		return r;
	}
	/** A write with files (multipart): same answers and same renewal of the token as call() */
	async function callForm(action, params, files, retried = false) {
		const data = new FormData();
		data.append('action', action);
		Object.keys(params).forEach(k => data.append(k, params[k]));
		data.append('token', S.token);
		files.forEach(f => data.append('files[]', f, f.name));
		const resp = await fetch(url, { method: 'POST', credentials: 'same-origin', body: data, headers: Object.assign(realtimeHeaders(), deviceHeaders()) });
		let r = {};
		try {
			r = await resp.json();
		} catch (e) {
			// A body larger than post_max_size of PHP: no answer of the module
			r = { error: resp.status === 413 ? 'too_big' : 'network' };
		}
		if (resp.status === 403 && r.error === 'bad_token' && !retried) {
			const tk = await fetch(url + '?action=token', { credentials: 'same-origin', cache: 'no-store' }).then(x => x.json()).catch(() => ({}));
			if (tk.token) {
				S.token = tk.token;
				return callForm(action, params, files, true);
			}
		}
		if (!resp.ok) {
			const err = new Error(r.error || ('status ' + resp.status));
			err.code = r.error || '';
			err.status = resp.status;
			err.data = r;
			throw err;
		}
		return r;
	}
	/** Header of the calls of a trusted device (no CSRF token: the server checks it with the origin) */
	function deviceHeaders() {
		return DEVICE ? { 'X-Talk-Device': '1' } : {};
	}
	/** The device was disconnected (or fell): the page says so and offers the normal login */
	function deviceGone(resp, r) {
		if (DEVICE && resp.status === 401 && r && r.error === 'device') {
			S.stopped = true;
			window.location.reload();
		}
	}
	function realtimeHeaders() {
		const RT = Dolibarr.tools.realtime;
		return RT && RT.headers ? RT.headers() : {};
	}
	function fail(err) {
		const code = err && err.code ? err.code : '';
		if (code === 'mention') {
			// Who may not be mentioned here: named, the message is kept in the field
			const ppl = (err.data && err.data.people) || {};
			const names = ((err.data && err.data.denied) || []).map(id => (ppl[id] || person(id)).name).join(', ');
			if (Dolibarr.tools.setEventMessage) {
				Dolibarr.tools.setEventMessage(t('DoliTalkMentionDenied', names), 'warnings');
			}
			return;
		}
		const msg = code === 'expired' ? t('DoliTalkErrorExpired') : code === 'rate' ? t('DoliTalkErrorRate') : code === 'too_long' ? t('DoliTalkErrorTooLong')
			: code === 'session_expired' ? t('DoliTalkErrorSession') : code === 'gone' ? t('DoliTalkGone')
				: code === 'archived' ? t('DoliTalkGroupArchivedNote') : code === 'label' ? t('DoliTalkErrorGroupName')
				: code === 'no_provider' || code === 'ended' ? t('DoliTalkCallUnavailable')
				: code === 'no_member' ? t('DoliTalkErrorNoMember') : code === 'last_admin' ? t('DoliTalkErrorLastAdmin')
				: code === 'too_big' ? t('DoliTalkErrorTooBig', sizeText(UPLOAD_MAX_KB * 1024)) : code === 'too_many' ? t('DoliTalkErrorTooMany', MAX_FILES)
				: code === 'upload_off' ? t('DoliTalkErrorUploadOff') : /^Error/.test(code) || code === 'upload' ? t('DoliTalkErrorUpload')
				: code === 'object' || code === 'forbidden' ? t('DoliTalkErrorForbidden') : t('DoliTalkErrorNetwork');
		if (code === 'session_expired') {
			// Nothing more can work on this page
			S.stopped = true;
			Object.values(S.timers).forEach(clearTimeout);
		}
		if (Dolibarr.tools.setEventMessage) {
			Dolibarr.tools.setEventMessage(msg, 'errors');
		}
	}

	// ---------- Conversations ----------

	function newConv(o) {
		return Object.assign({
			kind: 'direct', id: 0, with: 0, messages: new Map(), authors: {}, lastId: 0, firstId: 0, more: false,
			lastRead: 0, unread: 0, loaded: false, member: false,
			// Thread of a card: its messages and the last one ({u, at}), told by its head beside the bubble
			total: 0, lastMsg: null, muted: false, gone: false, archived: false,
			// References of objects (ref => {e, url}), message answered by the next one sent, thread followed
			refs: {}, replyTo: 0, following: false,
			// Files chosen and not sent yet
			pending: [],
		}, o);
	}
	/** Parameters telling the server which conversation: never trusted, checked again there */
	function target(conv) {
		if (conv.kind === 'object') {
			return { element: conv.element, id: conv.objectId, key: conv.key };
		}
		return conv.id ? { c: conv.id } : { with: conv.with };
	}
	function convById(id) {
		if (S.card && S.card.id === id) {
			return S.card;
		}
		return S.convs.get('c' + id) || null;
	}
	/** The conversation of the summary or of a colleague, made once */
	function convFor(id, withId) {
		let conv = id ? convById(id) : S.convs.get('w' + withId);
		if (!conv) {
			const entry = id ? summaryEntry(id) : null;
			conv = newConv({ kind: entry ? entry.type : 'direct', id: id || 0, with: withId || (entry ? entry.with : 0) });
			S.convs.set(id ? 'c' + id : 'w' + withId, conv);
		}
		return conv;
	}
	function summaryEntry(id) {
		return S.summary.find(c => c.id === id) || null;
	}

	// ---------- Drafts (0.24.0) ----------

	/**
	 * What is being typed and not sent, one per conversation, kept in the browser: it comes back when the conversation
	 * is opened again, on this page or another one, in this tab or another one. Text (mentions as « @{id} ») and the
	 * message answered; never the files chosen (a browser cannot keep them). Gone once sent, emptied or 30 days old.
	 */
	const DRAFT_DAYS = 30;
	const draftStore = store + '-drafts';
	/** Key of a conversation: a colleague before and after its first message, a card before its first message too */
	function draftKey(conv) {
		if (conv.kind === 'direct' && conv.with) {
			return 'w' + conv.with;
		}
		if (conv.kind === 'object') {
			return 'o' + conv.element + '-' + conv.objectId;
		}
		return conv.id ? 'c' + conv.id : '';
	}
	function draftsRead() {
		let all = {};
		try {
			all = JSON.parse(local(draftStore, '{}')) || {};
		} catch (e) {
			all = {};
		}
		const limit = Date.now() / 1000 - DRAFT_DAYS * 86400;
		Object.keys(all).forEach(k => {
			if (!all[k] || typeof all[k].t !== 'string' || !(all[k].at > limit)) {
				delete all[k];
			}
		});
		return all;
	}
	function draftsWrite(all) {
		if (Object.keys(all).length) {
			local(draftStore, '{}', JSON.stringify(all));
		} else {
			try {
				localStorage.removeItem(draftStore);
			} catch (e) {
				// no storage: nothing kept
			}
		}
	}
	/** Draft of a row of the list « Conversations » (a thread of a card is found by its conversation) */
	function draftOfEntry(c) {
		const all = draftsRead();
		if (c.type === 'direct' && c.with && all['w' + c.with]) {
			return all['w' + c.with];
		}
		return all['c' + c.id] || Object.values(all).find(d => d.c && d.c === c.id) || null;
	}
	/** Keep (or forget, when empty) what the field holds for this conversation */
	function draftSave(conv, value) {
		const key = conv ? draftKey(conv) : '';
		if (!key) {
			return;
		}
		const all = draftsRead();
		const before = all[key] ? all[key].t + '|' + (all[key].r || 0) : '';
		const text = String(value || '');
		if (!text.trim()) {
			delete all[key];
		} else {
			all[key] = { t: mentions.encode(text), r: conv.replyTo || 0, c: conv.id || 0, at: Math.floor(Date.now() / 1000) };
		}
		draftsWrite(all);
		// The row of the list changes only when a draft starts or ends
		if (!before !== !all[key]) {
			renderTalks();
		}
	}
	function draftClear(conv) {
		clearTimeout(S.timers.draft);
		S.draftConv = null;
		draftSave(conv, '');
	}
	/** Typing: kept a short while after the last key */
	function draftTyped() {
		S.draftConv = S.conv;
		clearTimeout(S.timers.draft);
		S.timers.draft = setTimeout(draftFlush, 400);
	}
	/** Keep at once what is waiting (panel closed, conversation changed, page left) */
	function draftFlush() {
		clearTimeout(S.timers.draft);
		const conv = S.draftConv;
		S.draftConv = null;
		if (conv && ui && conv === S.conv) {
			draftSave(conv, ui.input.value);
		}
	}
	/** The field of a conversation opened: its draft, else empty */
	function draftRestore(conv) {
		const d = draftsRead()[draftKey(conv)] || null;
		ui.input.value = d ? mentions.decode(d.t) : '';
		if (d && d.r && !conv.replyTo) {
			conv.replyTo = d.r;
		}
		grow(ui.input);
		if (d) {
			const end = ui.input.value.length;
			ui.input.setSelectionRange(end, end);
		}
	}
	function take(conv, r) {
		if (r.conversation) {
			const id = parseInt(r.conversation, 10) || 0;
			if (id && !conv.id && conv.kind !== 'object') {
				// First message to a colleague: the conversation exists now
				S.convs.delete('w' + conv.with);
				S.convs.set('c' + id, conv);
			}
			conv.id = id || conv.id;
		}
		Object.assign(conv.authors, r.authors || {});
		Object.assign(conv.refs, r.refs || {});
		(r.messages || []).forEach(m => {
			conv.messages.set(m.id, m);
			conv.lastId = Math.max(conv.lastId, m.id);
			conv.firstId = conv.firstId ? Math.min(conv.firstId, m.id) : m.id;
		});
		if (typeof r.lastRead === 'number') {
			conv.lastRead = Math.max(conv.lastRead, r.lastRead);
		}
		if (typeof r.unread === 'number') {
			conv.unread = r.unread;
		}
		['member', 'muted', 'gone', 'archived', 'following'].forEach(k => {
			if (typeof r[k] === 'boolean') {
				conv[k] = r[k];
			}
		});
	}
	async function loadFirst(conv) {
		const r = await call('open', target(conv));
		conv.messages.clear();
		conv.lastId = 0;
		conv.firstId = 0;
		take(conv, r);
		conv.more = !!r.more;
		conv.loaded = true;
	}
	async function loadNew(conv) {
		if (!conv.lastId) {
			return loadFirst(conv);
		}
		const r = await call('list', Object.assign(target(conv), { after: conv.lastId }));
		take(conv, r);
		// More than a page arrived meanwhile: the whole conversation again
		if (r.more) {
			await loadFirst(conv);
		}
	}
	async function loadOlder(conv) {
		const r = await call('list', Object.assign(target(conv), { before: conv.firstId }));
		take(conv, r);
		conv.more = !!r.more;
	}
	async function reloadOne(conv, mid) {
		const r = await call('list', Object.assign(target(conv), { msg: mid }));
		take(conv, r);
	}
	function unreadNow(conv) {
		let n = 0;
		conv.messages.forEach(m => {
			if (m.id > conv.lastRead && m.u !== me && !m.deleted) {
				n++;
			}
		});
		return n;
	}
	async function refreshSummary(notifyNew) {
		if (!can.messaging) {
			return;
		}
		const before = new Map(S.summary.map(c => [c.id, c.last.id]));
		const r = await call('summary');
		const first = !S.summaryLoaded;
		S.summary = r.conversations || [];
		Object.assign(S.people, r.people || {});
		takePresence(r.presence);
		S.summaryLoaded = true;
		S.summary.forEach(c => {
			const conv = S.convs.get('c' + c.id);
			if (conv) {
				conv.muted = c.muted;
				conv.gone = c.gone;
				conv.archived = !!c.archived;
			}
			// Without the real time service, the summary tells the new messages
			if (notifyNew && !first && c.last.u !== me && c.unread > 0 && c.last.id > (before.get(c.id) || 0)) {
				notify(c.id, c.type, c.last.id);
			}
		});
		// Heads of conversations read elsewhere go away
		heads().filter(h => {
			const c = summaryEntry(h.c);
			return c && c.unread === 0;
		}).forEach(h => removeHead(h.c));
		// Heads first: the badge of the button leaves out their unread (no flash of a count taken back)
		renderHeads(false);
		renderCounts();
		if (S.open && S.tab === 'talks') {
			renderTalks();
		}
	}

	// ---------- Reading ----------

	function looking(conv) {
		return S.open && S.conv === conv && !document.hidden && document.hasFocus();
	}
	function scheduleRead() {
		clearTimeout(S.timers.read);
		const conv = S.conv;
		if (!conv || !S.open || document.hidden || !conv.id || conv.lastId <= conv.lastRead) {
			return;
		}
		S.timers.read = setTimeout(async () => {
			try {
				const r = await call('read', Object.assign(target(conv), { msg: conv.lastId }), true);
				conv.member = true;
				conv.lastRead = Math.max(conv.lastRead, r.lastRead || 0);
				conv.unread = r.unread || 0;
				const entry = summaryEntry(conv.id);
				if (entry) {
					entry.unread = conv.unread;
				}
				removeHead(conv.id);
				renderCounts();
				// Read here: its notification of the system goes away (this device)
				closePushNotices(conv.id);
			} catch (e) {
				// tried again with the next message
			}
		}, 600);
	}

	// ---------- Polling (without the real time service) ----------

	function scheduleView() {
		clearTimeout(S.timers.view);
		const conv = S.conv;
		// With the real time service a member is told; a reader of a thread he never read is not: polled
		if (S.stopped || !S.open || !conv || (S.realtime && conv.member)) {
			return;
		}
		S.timers.view = setTimeout(async () => {
			if (!document.hidden && S.conv === conv && S.open) {
				try {
					await loadNew(conv);
					renderMessages(true);
					scheduleRead();
				} catch (e) {
					// next time
				}
			}
			scheduleView();
		}, POLL_OPEN_MS);
	}
	function scheduleSummary() {
		clearTimeout(S.timers.summary);
		if (S.stopped || S.realtime || !can.messaging) {
			return;
		}
		S.timers.summary = setTimeout(async () => {
			if (!document.hidden) {
				await refreshSummary(true).catch(() => {});
			}
			scheduleSummary();
		}, POLL_SUMMARY_MS);
	}
	function scheduleCard() {
		clearTimeout(S.timers.card);
		const conv = S.card;
		if (S.stopped || !conv || (S.realtime && conv.member)) {
			return;
		}
		S.timers.card = setTimeout(async () => {
			if (!document.hidden && !looking(conv)) {
				await checkCard(true).catch(() => {});
			}
			scheduleCard();
		}, POLL_SUMMARY_MS);
	}
	async function checkCard(notifyNew) {
		const conv = S.card;
		const r = await call('open', target(conv));
		const known = conv.lastId;
		const last = r.messages && r.messages.length ? r.messages[r.messages.length - 1] : null;
		conv.id = parseInt(r.conversation, 10) || conv.id;
		conv.unread = r.unread || 0;
		conv.member = !!r.member;
		conv.total = parseInt(r.total, 10) || 0;
		conv.lastMsg = last ? { u: last.u, at: last.at } : null;
		Object.assign(conv.authors, r.authors || {});
		if (last && last.id !== known) {
			// New messages: read again when the tab opens
			conv.loaded = false;
			if (notifyNew && known && last.u !== me && conv.unread > 0) {
				notify(conv.id, 'object', last.id);
			}
			conv.lastId = conv.loaded ? conv.lastId : last.id;
		}
		renderCardHead();
		renderCounts();
		loadRelated().catch(() => {});
	}
	/** Threads of the objects linked to the card: listed beside it (two columns) or behind « Linked threads (n) » */
	async function loadRelated() {
		if (!S.card || !can.threads) {
			return;
		}
		const r = await call('related', target(S.card));
		const had = S.related.length;
		S.related = (r.related || []).map((x) => {
			let conv = S.convs.get('c' + x.c);
			if (!conv) {
				conv = newConv({ kind: 'object', id: x.c, element: x.element, objectId: x.id, key: x.key, label: x.label, related: true });
				S.convs.set('c' + x.c, conv);
			}
			// A new key each time (they last 24 h)
			Object.assign(conv, { key: x.key, label: x.label, related: true, url: x.url });
			conv.unread = x.unread;
			return conv;
		});
		if (S.open && S.tab === 'card' && had !== S.related.length) {
			layout();
			renderSide();
		} else if (S.open && (S.tab === 'card' || S.tab === 'related')) {
			renderSide();
			renderRelatedBar();
		}
	}

	// ---------- Real time ----------

	function listenRealtime() {
		const RT = Dolibarr.tools.realtime;
		if (!ctx('realtime', 0) || !RT || RT.status() === 'standard') {
			S.realtime = false;
			return;
		}
		S.realtime = true;
		let summaryTimer = 0;
		const soon = (notifyArgs) => {
			clearTimeout(summaryTimer);
			summaryTimer = setTimeout(() => {
				refreshSummary(false).then(() => {
					if (notifyArgs) {
						notify(...notifyArgs);
					}
				}).catch(() => {});
			}, 250);
		};
		RT.on('talk', 'msg', async (e) => {
			const c = parseInt(e.data.c, 10) || 0;
			const m = parseInt(e.data.m, 10) || 0;
			const author = parseInt(e.data.u, 10) || 0;
			const kind = String(e.data.k || '');
			const conv = convById(c);
			if (conv && S.open && S.conv === conv) {
				await loadNew(conv).catch(() => {});
				renderMessages(true);
				scheduleRead();
			} else if (conv && conv === S.card && author !== me) {
				conv.unread++;
				conv.loaded = false;
			} else if (conv) {
				conv.loaded = false;
			}
			if (conv && conv === S.card) {
				conv.total++;
				conv.lastMsg = { u: author, at: Math.floor(Date.now() / 1000) };
				renderCardHead();
				renderCounts();
			}
			hideTyping(c, author);
			// A call (lot T8): rung at one place, with Join and Ignore
			if (parseInt(e.data.cl, 10) === 1 && author !== me) {
				incomingCall(c, m, author, !!parseInt(e.data.v, 10));
			}
			// « @you »: its own sound, even in a muted conversation or a thread not open here
			const mentioned = Array.isArray(e.data.mn) && e.data.mn.map(x => parseInt(x, 10)).includes(me);
			if (kind === 'direct' || kind === 'group' || summaryEntry(c) || mentioned) {
				soon(author !== me ? [c, mentioned ? 'mention' : kind, m] : null);
			} else {
				if (author !== me) {
					notify(c, kind, m);
				}
				renderCounts();
			}
		});
		const changed = async (e) => {
			const c = parseInt(e.data.c, 10) || 0;
			const mid = parseInt(e.data.m, 10) || 0;
			const conv = convById(c);
			if (conv && conv.messages.has(mid)) {
				await reloadOne(conv, mid).catch(() => {});
				if (S.conv === conv) {
					renderMessages(false);
				}
			}
			const entry = summaryEntry(c);
			if (entry && entry.last.id === mid) {
				soon(null);
			} else {
				renderCounts();
			}
		};
		RT.on('talk', 'edit', changed);
		// A reaction: the message is read again, no sound
		RT.on('talk', 'react', async (e) => {
			const conv = convById(parseInt(e.data.c, 10) || 0);
			const mid = parseInt(e.data.m, 10) || 0;
			if (conv && conv.messages.has(mid) && parseInt(e.data.u, 10) !== me) {
				await reloadOne(conv, mid).catch(() => {});
				if (S.conv === conv) {
					renderMessages(false);
				}
			}
		});
		RT.on('talk', 'del', changed);
		RT.on('talk', 'read', (e) => {
			// Read in another tab or on another device of this user: counts and heads follow
			if (parseInt(e.data.u, 10) !== me) {
				return;
			}
			const c = parseInt(e.data.c, 10) || 0;
			const conv = convById(c);
			if (conv) {
				conv.lastRead = Math.max(conv.lastRead, parseInt(e.data.m, 10) || 0);
				conv.unread = conv.loaded ? unreadNow(conv) : 0;
			}
			const entry = summaryEntry(c);
			if (entry) {
				entry.unread = 0;
			}
			removeHead(c);
			renderCounts();
			if (S.open && S.tab === 'talks') {
				renderTalks();
			}
		});
		RT.on('talk', 'mute', (e) => {
			const c = parseInt(e.data.c, 10) || 0;
			const on = !!parseInt(e.data.on, 10);
			const entry = summaryEntry(c);
			if (entry) {
				entry.muted = on;
			}
			const conv = convById(c);
			if (conv) {
				conv.muted = on;
			}
			if (on) {
				removeHead(c);
			}
			renderCounts();
			renderHeader();
		});
		RT.on('talk', 'typing', (e) => showTyping(parseInt(e.data.c, 10) || 0, parseInt(e.data.u, 10) || 0));
		// A group changed: name, members, roles, archive; the user may have been added or taken out
		RT.on('talk', 'member', async (e) => {
			const c = parseInt(e.data.c, 10) || 0;
			await refreshSummary(false).catch(() => {});
			groupChanged(c);
		});
		RT.on('talk', 'presence', (e) => {
			const u = parseInt(e.data.u, 10) || 0;
			if (u === me) {
				// Chosen on another device: read again by the next beat of this browser
				call('alive', { active: 0 }, true).then(r => setMe(r.me, true)).catch(() => {});
			} else if (u) {
				refreshPresence([u]);
			}
		});
		RT.on('talk', 'reset', async () => {
			await refreshSummary(false).catch(() => {});
			if (S.open && S.conv) {
				await loadFirst(S.conv).catch(() => {});
				renderMessages(true);
			}
		});
		// The service turned off meanwhile: back to polling
		Dolibarr.on('realtime:status', (d) => {
			const was = S.realtime;
			S.realtime = !!d && d.status !== 'standard';
			if (was && !S.realtime) {
				scheduleSummary();
				scheduleCard();
				scheduleView();
			}
		});
	}

	// ---------- Where a new message is shown, once (§5.3 of the analysis) ----------

	const tabId = Math.random().toString(36).slice(2, 10);
	const peers = new Map();
	const rung = new Set();
	let channel = null;
	let lastUsed = Date.now();
	/** Tells the server at once the user is there (set by startAlive()) */
	let beatNow = null;
	/** The user did something here. Back after a minute of nothing in all his tabs: the server knows it at once, not
	 * at the next beat, so that his phone is not notified meanwhile */
	function markUsed() {
		const now = Date.now();
		let before = lastUsed;
		peers.forEach(p => {
			before = Math.max(before, p.used);
		});
		lastUsed = now;
		if (beatNow && now - before >= 60000) {
			beatNow();
		}
	}
	function myState() {
		const act = navigator.userActivation ? navigator.userActivation.hasBeenActive : true;
		return { id: tabId, vis: !document.hidden && document.hasFocus(), act, used: lastUsed, at: Date.now() };
	}
	function tell(type, more) {
		if (channel) {
			try {
				channel.postMessage(Object.assign({ type }, more || {}));
			} catch (e) {
				// closed
			}
		}
	}
	function announce() {
		tell('state', { state: myState() });
	}
	/** The tab that shows and sounds a new message: the one the user looks at, else the last one he used */
	function chosen() {
		const all = [myState()];
		const now = Date.now();
		peers.forEach(p => {
			if (now - p.at < 50000) {
				all.push(p);
			}
		});
		const by = (a, b) => (b.used - a.used) || (a.id < b.id ? -1 : 1);
		const looked = all.filter(p => p.vis).sort(by);
		if (looked.length) {
			return looked[0].id;
		}
		const able = all.filter(p => p.act).sort(by);
		return able.length ? able[0].id : '';
	}
	function startTabs() {
		if ('BroadcastChannel' in window) {
			channel = new BroadcastChannel(store);
			channel.onmessage = (ev) => {
				const msg = ev.data || {};
				if (msg.type === 'state' && msg.state && msg.state.id !== tabId) {
					peers.set(msg.state.id, msg.state);
				} else if (msg.type === 'hello') {
					announce();
				} else if (msg.type === 'bye') {
					peers.delete(msg.id);
				} else if (msg.type === 'rung') {
					rung.add(msg.m);
				} else if (msg.type === 'callstop') {
					// Joined or ignored in another tab: this one stops ringing too
					if (ringing && ringing.m === msg.m) {
						stopRing(false);
					}
				} else if (msg.type === 'me') {
					setMe(msg.me, false);
				}
			};
			tell('hello');
		}
		let used = 0;
		const touch = () => {
			markUsed();
			// At most every 5 s
			if (lastUsed - used > 5000) {
				used = lastUsed;
				announce();
			}
		};
		['pointerdown', 'keydown'].forEach(ev => document.addEventListener(ev, touch, { passive: true, capture: true }));
		// Reading on a computer, without any click: the wheel and the mouse count too. Only a mouse that really moved:
		// browsers also send moves when the page changes under a still pointer
		document.addEventListener('wheel', touch, { passive: true, capture: true });
		let mouseAt = '';
		document.addEventListener('pointermove', (e) => {
			if (e.pointerType !== 'mouse') {
				return;
			}
			const at = e.screenX + ',' + e.screenY;
			if (mouseAt !== '' && at !== mouseAt) {
				touch();
			}
			mouseAt = at;
		}, { passive: true, capture: true });
		['focus', 'blur'].forEach(ev => window.addEventListener(ev, () => {
			markUsed();
			announce();
		}));
		document.addEventListener('visibilitychange', () => {
			announce();
			if (!document.hidden) {
				// Heads that came while away are already there, without animation
				renderHeads(false);
				scheduleRead();
			}
		});
		window.addEventListener('pagehide', () => tell('bye', { id: tabId }));
		setInterval(announce, 20000);
		announce();
	}

	/**
	 * A message of someone else arrived: a head (panel closed) and a sound, in one tab only
	 *
	 * @param {number} c    Conversation
	 * @param {string} kind object, direct or group
	 * @param {number} m    Message
	 */
	function notify(c, kind, m) {
		const entry = summaryEntry(c);
		const conv = convById(c);
		// A mention passes the mute (it is meant for him)
		if (kind !== 'mention' && ((entry && entry.muted) || (conv && conv.muted))) {
			return;
		}
		const conversationShown = conv && looking(conv);
		// Busy or on leave (Q27): the head comes without animation, no sound. Threads of cards: heads for the followed
		// ones (listed) only
		if (!conversationShown && !S.open && (kind !== 'object' || entry) && window.innerWidth > SMALL) {
			addHead(c, chosen() === tabId && !quiet());
		}
		if (conversationShown || quiet() || rung.has(m) || chosen() !== tabId) {
			return;
		}
		rung.add(m);
		tell('rung', { m });
		ring(c, kind === 'direct' || kind === 'mention' ? kind : 'group');
		systemNotice(c, kind);
	}
	/**
	 * Notification of the browser (asked by the user in his settings): only when he does not look at Dolibarr, shown
	 * by the one tab chosen for the sound, silent (the sound comes from DoliTalk). A click brings him to it.
	 */
	function systemNotice(c, kind) {
		if (!S.prefs.sounds.notify || !('Notification' in window) || Notification.permission !== 'granted' || (!document.hidden && document.hasFocus())) {
			return;
		}
		const entry = summaryEntry(c);
		const conv = convById(c);
		const name = entry ? (entry.type === 'direct' ? person(entry.with).name : entry.label) : (conv ? titleOf(conv) : 'DoliTalk');
		let body = '';
		if (entry && entry.last) {
			const who = entry.type !== 'direct' && entry.last.u ? person(entry.last.u).name + ' : ' : '';
			body = who + (entry.last.text ? plainText(entry.last.text) : (entry.last.files ? t('DoliTalkFilesCount', entry.last.files) : ''));
		}
		try {
			const n = new Notification(kind === 'mention' ? t('DoliTalkMentionedIn', name) : name, { body: body.slice(0, 180), tag: 'dolitalk-' + c, silent: true });
			n.onclick = () => {
				window.focus();
				n.close();
				removeHead(c);
				openEntry(c);
			};
		} catch (e) {
			// Notifications refused by this browser
		}
	}

	// ---------- Status and presence (§5.6 of the analysis) ----------

	const STATUS = {
		online: 'DoliTalkStatusOnline', away: 'DoliTalkStatusAway', busy: 'DoliTalkStatusBusy',
		holiday: 'DoliTalkStatusHoliday', offline: 'DoliTalkStatusOffline', invisible: 'DoliTalkStatusInvisible',
	};
	/** His own status silences everything that disturbs (Q27): busy, on leave */
	function quiet() {
		return S.me.s === 'busy' || S.me.s === 'holiday';
	}
	/** Coloured dot of a status, with its own shape (not the colour alone) and its name for screen readers */
	function dot(state, extra) {
		const s = state && STATUS[state.s] ? state.s : 'offline';
		const d = el('span', 'dolitalk-dot dolitalk-dot-' + s + (extra ? ' ' + extra : ''));
		d.setAttribute('role', 'img');
		d.setAttribute('aria-label', t(STATUS[s]));
		d.title = statusText(state);
		return d;
	}
	/** « Busy until 15:00, in a meeting », « Seen at 17:05 »… */
	function statusText(state) {
		if (!state || !STATUS[state.s]) {
			return '';
		}
		let txt = t(STATUS[state.s]);
		if (state.until && (state.s === 'busy' || state.s === 'away' || state.s === 'invisible')) {
			txt += ' ' + t('DoliTalkUntil', short(state.until));
		} else if (state.until && state.s === 'holiday') {
			txt += ' ' + t('DoliTalkUntil', new Date(state.until * 1000).toLocaleDateString([], { day: '2-digit', month: '2-digit' }));
		} else if (state.s === 'offline' && state.seen) {
			txt = t('DoliTalkSeen', short(state.seen));
		}
		return state.m ? txt + ', ' + state.m : txt;
	}
	function presenceOf(userId) {
		return S.showPresence ? S.presence[userId] || null : null;
	}
	/** Photo with the dot of the status of its user */
	function photoWithDot(html, userId) {
		const ph = photo(html);
		const st = presenceOf(userId);
		if (st) {
			ph.classList.add('dolitalk-hasdot');
			ph.appendChild(dot(st));
		}
		return ph;
	}
	function takePresence(map) {
		Object.keys(map || {}).forEach(k => {
			S.presence[parseInt(k, 10)] = map[k];
		});
	}
	/** His own status: the dot of the bubble, and the other tabs */
	function setMe(state, tellOthers) {
		if (!state || !state.s) {
			return;
		}
		S.me = state;
		renderMe();
		if (tellOthers) {
			tell('me', { me: state });
		}
		if (S.open && S.tab === 'status') {
			renderSide();
		}
	}
	function renderMe() {
		if (!ui) {
			return;
		}
		ui.meDot.replaceWith(ui.meDot = dot(S.me, 'dolitalk-medot'));
		ui.statusBtn.textContent = '';
		ui.statusBtn.appendChild(dot(S.me));
		ui.statusBtn.title = t('DoliTalkMyStatus') + ' : ' + statusText(S.me);
		ui.statusBtn.setAttribute('aria-label', ui.statusBtn.title);
	}
	/** Status of the colleagues shown now (conversations, colleagues, open conversation), read again */
	async function refreshPresence(ids) {
		if (!S.showPresence || !can.messaging) {
			return;
		}
		const want = ids || visiblePeople();
		if (!want.length) {
			return;
		}
		try {
			const r = await call('presence', { ids: want.slice(0, 200).join(',') });
			takePresence(r.presence);
			renderPresence();
		} catch (e) {
			// next time
		}
	}
	function visiblePeople() {
		const ids = new Set();
		S.summary.forEach(c => {
			if (c.with) {
				ids.add(c.with);
			}
		});
		S.colleagues.forEach(c => ids.add(c.id));
		if (S.conv && S.conv.with) {
			ids.add(S.conv.with);
		}
		heads().forEach(h => {
			const c = summaryEntry(h.c);
			if (c && c.with) {
				ids.add(c.with);
			}
		});
		return Array.from(ids);
	}
	function renderPresence() {
		if (!ui) {
			return;
		}
		if (S.open && S.tab === 'talks') {
			renderTalks();
		} else if (S.open && S.tab === 'people') {
			renderPeople();
		}
		renderHeader();
		renderNotice();
		renderHeads(false);
	}
	/**
	 * A tab tells the server it is open (and whether the user did something), once a minute: only one tab of the
	 * browser does it, the one with the smallest number among those alive
	 */
	function startAlive() {
		const beat = async (force) => {
			const now = Date.now();
			let used = lastUsed;
			let leader = tabId;
			peers.forEach(p => {
				if (now - p.at < 50000) {
					used = Math.max(used, p.used);
					if (p.id < leader) {
						leader = p.id;
					}
				}
			});
			if (!force && leader !== tabId) {
				return;
			}
			try {
				const r = await call('alive', { active: now - used < 60000 ? 1 : 0, pc: ON_PC ? 1 : 0 }, true);
				setMe(r.me, false);
			} catch (e) {
				// next minute
			}
		};
		beatNow = () => beat(true);
		beat(true);
		setInterval(() => beat(false), 60000);
		setInterval(() => {
			if (S.open && !document.hidden) {
				refreshPresence();
			}
		}, 60000);
	}
	async function chooseStatus(status, forValue, message, messageFor) {
		try {
			const r = await call('status', { status, for: forValue, message, mfor: messageFor }, true);
			setMe(r.me, true);
		} catch (e) {
			fail(e);
		}
	}
	function renderStatus() {
		const side = ui.side;
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkMyStatus')));
		const form = el('form', 'dolitalk-statusform');
		const current = S.me.s === 'holiday' || S.me.s === 'online' || S.me.s === 'offline' ? '' : S.me.s;
		const choices = [['', 'online', 'DoliTalkStatusAuto'], ['away', 'away', 'DoliTalkStatusAway'], ['busy', 'busy', 'DoliTalkStatusBusy'], ['invisible', 'invisible', 'DoliTalkStatusInvisible']];
		const group = el('div', 'dolitalk-statuslist');
		group.setAttribute('role', 'radiogroup');
		group.setAttribute('aria-label', t('DoliTalkMyStatus'));
		choices.forEach(([code, look, key]) => {
			const lab = el('label', 'dolitalk-statusrow');
			const r = el('input');
			r.type = 'radio';
			r.name = 'dolitalk-status';
			r.value = code;
			r.checked = code === current;
			lab.appendChild(r);
			lab.appendChild(dot({ s: look }));
			const txt = el('span', 'dolitalk-statuslabel');
			txt.appendChild(el('strong', '', t(key)));
			txt.appendChild(el('span', 'opacitymedium', t(key + 'Help')));
			lab.appendChild(txt);
			group.appendChild(lab);
		});
		form.appendChild(group);
		const durations = [['0', 'DoliTalkForEver'], ['30', 'DoliTalkFor30'], ['60', 'DoliTalkFor60'], ['120', 'DoliTalkFor120'], ['eod', 'DoliTalkForEod']];
		const pick = (labelKey) => {
			const lab = el('label', 'dolitalk-setrow');
			lab.appendChild(el('span', 'dolitalk-setlabel', t(labelKey)));
			const sel = el('select', 'dolitalk-select');
			durations.forEach(([v, k]) => {
				const o = el('option', '', t(k));
				o.value = v;
				sel.appendChild(o);
			});
			lab.appendChild(sel);
			return { lab, sel };
		};
		const statusFor = pick('DoliTalkStatusFor');
		form.appendChild(statusFor.lab);
		const msgLab = el('label', 'dolitalk-setrow dolitalk-setcol');
		msgLab.appendChild(el('span', '', t('DoliTalkStatusMessage')));
		const msg = el('input', 'dolitalk-search');
		msg.type = 'text';
		msg.maxLength = 80;
		msg.autocomplete = 'off';
		msg.placeholder = t('DoliTalkStatusMessageHint');
		msg.value = S.me.m || '';
		msgLab.appendChild(msg);
		form.appendChild(msgLab);
		const messageFor = pick('DoliTalkStatusMessageFor');
		form.appendChild(messageFor.lab);
		if (S.me.s === 'holiday') {
			form.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkStatusHolidayNote')));
		}
		// Actions of the screen: kept at the bottom of the panel, Cancel on the left, the main one on the right
		const acts = el('div', 'dolitalk-footer');
		const back = el('button', 'dolitalk-btn dolitalk-btn-secondary', t('DoliTalkCancel'));
		back.type = 'button';
		back.addEventListener('click', () => selectTab(S.listTab));
		const save = el('button', 'dolitalk-btn dolitalk-btn-primary', t('DoliTalkSave'));
		save.type = 'submit';
		acts.appendChild(back);
		acts.appendChild(save);
		form.appendChild(acts);
		const sync = () => {
			const v = (form.querySelector('input[name="dolitalk-status"]:checked') || {}).value || '';
			statusFor.sel.disabled = v === '';
		};
		form.addEventListener('change', sync);
		sync();
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			const v = (form.querySelector('input[name="dolitalk-status"]:checked') || {}).value || '';
			save.disabled = true;
			await chooseStatus(v, v === '' ? '0' : statusFor.sel.value, msg.value.trim(), messageFor.sel.value);
			save.disabled = false;
		});
		side.appendChild(form);
	}
	// ---------- Groups (§3.6 of the analysis) ----------

	function isScreen(id) {
		return SCREENS.includes(id);
	}
	function screenTitle() {
		switch (S.tab) {
			case 'settings':
				return t('DoliTalkSettings');
			case 'status':
				return t('DoliTalkMyStatus');
			case 'group':
				return S.group.info ? S.group.info.label : ((summaryEntry(S.group.id) || {}).label || t('DoliTalkGroup'));
			case 'groupnew':
				return t('DoliTalkNewGroup');
			case 'groupsall':
				return t('DoliTalkAllGroups');
			case 'phone':
				return t('DoliTalkPhone');
			case 'related':
				return t('DoliTalkRelated');
		}
		return 'DoliTalk';
	}
	/** Back from a screen of the groups: to the conversation, to all the groups, or to the list */
	function screenBack() {
		const g = S.group;
		if (S.tab === 'group' && g.back === 'conv' && g.conv && g.conv.id === g.id && !(summaryEntry(g.id) || {}).left) {
			openConv(g.conv);
			return;
		}
		if (S.tab === 'group' && g.back === 'groupsall') {
			selectTab('groupsall');
			return;
		}
		if (S.tab === 'related' && S.card) {
			S.tab = 'card';
			openConv(S.card);
			return;
		}
		selectTab(S.listTab);
	}
	/** A confirmation in the <dialog> of the panel: Cancel on the left, the red action on the right */
	function ask(text, label, opts) {
		return new Promise((resolve) => {
			let done = false;
			ui.dialogText.textContent = text;
			ui.confirm.textContent = label;
			// An action that removes nothing (accept a phone): not the red button
			ui.confirm.classList.toggle('dolitalk-btn-danger', !(opts && opts.safe));
			ui.confirm.classList.toggle('butActionDelete', !(opts && opts.safe));
			ui.confirm.classList.toggle('dolitalk-btn-primary', !!(opts && opts.safe));
			ui.confirm.onclick = () => {
				done = true;
				ui.dialog.close();
				resolve(true);
			};
			ui.dialog.addEventListener('close', () => {
				if (!done) {
					resolve(false);
				}
			}, { once: true });
			ui.dialog.showModal();
			ui.confirm.focus();
		});
	}
	async function openGroup(id, back) {
		S.group = { id, info: null, back: back || 'talks', conv: back === 'conv' ? S.conv : null };
		selectTab('group');
		await loadGroup();
	}
	async function loadGroup() {
		const id = S.group.id;
		const entry = summaryEntry(id);
		if (entry && entry.left) {
			// He left it: only its name and « Join » (the server tells him nothing more)
			S.group.info = null;
		} else {
			try {
				const r = await call('groupinfo', { c: id });
				if (S.group.id !== id) {
					return;
				}
				S.group.info = r.group;
				Object.assign(S.people, r.people || {});
				takePresence(r.presence);
			} catch (e) {
				fail(e);
				if (S.group.id === id && S.tab === 'group') {
					screenBack();
				}
				return;
			}
		}
		if (S.tab === 'group' && S.group.id === id) {
			renderSide();
			renderHeader();
		}
	}
	/** A group changed (event « member », or a change made here): the open conversation and screen follow */
	function groupChanged(c) {
		const entry = summaryEntry(c);
		const conv = convById(c);
		if (conv) {
			if (!entry || entry.left) {
				// Taken out or left: nothing more to read here
				conv.loaded = false;
				conv.member = false;
				if (S.conv === conv) {
					showList();
					if (Dolibarr.tools.setEventMessage) {
						Dolibarr.tools.setEventMessage(t('DoliTalkGroupNotMember', entry ? entry.label : ''), 'warnings');
					}
				}
			} else {
				conv.archived = !!entry.archived;
				if (S.conv === conv) {
					renderHeader();
					renderCompose();
					renderMessages(false);
				}
			}
		}
		if (S.tab === 'group' && S.group.id === c) {
			loadGroup();
		} else if (S.tab === 'groupsall') {
			renderSide();
		}
	}
	/** A change of a group by the user: done, then everything that shows it follows */
	async function groupAct(action, params) {
		const id = S.group.id;
		let r;
		try {
			r = await call(action, Object.assign({ c: id }, params || {}), true);
		} catch (e) {
			fail(e);
			return null;
		}
		await refreshSummary(false).catch(() => {});
		groupChanged(id);
		return r;
	}

	/**
	 * Colleagues to pick, searched in the directory (users who may use the messaging): chips of the picked ones on top,
	 * a list with check boxes under the search field
	 */
	function colleaguePicker(selected, exclude, onChange) {
		const box = el('div', 'dolitalk-picker');
		const chips = el('div', 'dolitalk-chips');
		const field = el('input', 'dolitalk-search');
		field.type = 'search';
		field.placeholder = t('DoliTalkSearchColleague');
		field.setAttribute('aria-label', t('DoliTalkSearchColleague'));
		const list = el('div', 'dolitalk-picklist');
		let found = [];
		const drawChips = () => {
			chips.textContent = '';
			selected.forEach(id => {
				const c = el('button', 'dolitalk-chip');
				c.type = 'button';
				c.title = t('DoliTalkUnpick', person(id).name);
				c.setAttribute('aria-label', c.title);
				c.appendChild(el('span', '', person(id).name));
				c.appendChild(icon('fa-times'));
				c.addEventListener('click', () => {
					selected.delete(id);
					drawChips();
					drawList();
					onChange();
				});
				chips.appendChild(c);
			});
			chips.hidden = !selected.size;
		};
		const drawList = () => {
			list.textContent = '';
			const rows = found.filter(c => !exclude.has(c.id));
			if (!rows.length) {
				list.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoColleague')));
				return;
			}
			rows.forEach(c => {
				const lab = el('label', 'dolitalk-pickrow');
				const cb = el('input');
				cb.type = 'checkbox';
				cb.checked = selected.has(c.id);
				cb.addEventListener('change', () => {
					if (cb.checked) {
						selected.add(c.id);
					} else {
						selected.delete(c.id);
					}
					drawChips();
					onChange();
				});
				lab.appendChild(cb);
				lab.appendChild(photoWithDot(c.photo, c.id));
				const mid = el('span', 'dolitalk-rowmain');
				mid.appendChild(el('span', 'dolitalk-rowname', c.name));
				if (c.job) {
					mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', c.job));
				}
				lab.appendChild(mid);
				list.appendChild(lab);
			});
		};
		const search = async (text) => {
			try {
				const r = await call('colleagues', { search: text });
				found = r.colleagues || [];
				takePresence(r.presence);
				found.forEach(c => {
					S.people[c.id] = { name: c.name, photo: c.photo };
				});
				drawList();
			} catch (e) {
				fail(e);
			}
		};
		let timer = 0;
		field.addEventListener('input', () => {
			clearTimeout(timer);
			timer = setTimeout(() => search(field.value.trim()), 250);
		});
		// Enter searches, it never sends the form
		field.addEventListener('keydown', (e) => {
			if (e.key === 'Enter') {
				e.preventDefault();
			}
		});
		box.appendChild(chips);
		box.appendChild(field);
		box.appendChild(list);
		drawChips();
		search('');
		box.focusField = () => field.focus();
		return box;
	}
	/** Footer of a screen: Cancel (or Back) on the left, the main action on the right */
	function screenFooter(left, right) {
		const acts = el('div', 'dolitalk-footer');
		const back = el('button', 'dolitalk-btn dolitalk-btn-secondary', left || t('DoliTalkCancel'));
		back.type = 'button';
		back.addEventListener('click', () => screenBack());
		acts.appendChild(back);
		if (right) {
			acts.appendChild(right);
		}
		return acts;
	}

	/** New group: a name, then colleagues picked or a group of users of Dolibarr followed */
	function renderGroupNew() {
		const side = ui.side;
		const form = el('form', 'dolitalk-statusform dolitalk-groupform');
		const nameLab = el('label', 'dolitalk-setrow dolitalk-setcol');
		nameLab.appendChild(el('span', 'dolitalk-fieldlabel', t('DoliTalkGroupName')));
		const name = el('input', 'dolitalk-search');
		name.type = 'text';
		name.maxLength = 100;
		name.autocomplete = 'off';
		name.placeholder = t('DoliTalkGroupNameHint');
		nameLab.appendChild(name);
		form.appendChild(nameLab);

		const ways = el('div', 'dolitalk-statuslist dolitalk-ways');
		ways.setAttribute('role', 'radiogroup');
		ways.setAttribute('aria-label', t('DoliTalkGroupWho'));
		form.appendChild(el('span', 'dolitalk-setrow dolitalk-fieldlabel', t('DoliTalkGroupWho')));
		[['pick', 'fa-user-check', 'DoliTalkGroupWayPick'], ['usergroup', 'fa-sitemap', 'DoliTalkGroupWayUsergroup']].forEach(([v, ic, key], i) => {
			const lab = el('label', 'dolitalk-statusrow');
			const r = el('input');
			r.type = 'radio';
			r.name = 'dolitalk-way';
			r.value = v;
			r.checked = i === 0;
			lab.appendChild(r);
			const ico = icon(ic);
			ico.classList.add('dolitalk-wayicon');
			lab.appendChild(ico);
			const txt = el('span', 'dolitalk-statuslabel');
			txt.appendChild(el('strong', '', t(key)));
			txt.appendChild(el('span', 'opacitymedium', t(key + 'Help')));
			lab.appendChild(txt);
			ways.appendChild(lab);
		});
		form.appendChild(ways);

		const selected = new Set();
		const pickBox = el('div', 'dolitalk-pickbox');
		pickBox.appendChild(colleaguePicker(selected, new Set(), () => sync()));
		form.appendChild(pickBox);

		// Groups of users: a short list filtered by typing, one chosen
		const ugBox = el('div', 'dolitalk-pickbox');
		ugBox.hidden = true;
		const ugField = el('input', 'dolitalk-search');
		ugField.type = 'search';
		ugField.placeholder = t('DoliTalkSearchUsergroup');
		ugField.setAttribute('aria-label', t('DoliTalkSearchUsergroup'));
		ugField.addEventListener('keydown', (e) => {
			if (e.key === 'Enter') {
				e.preventDefault();
			}
		});
		const ugList = el('div', 'dolitalk-picklist');
		ugList.setAttribute('role', 'radiogroup');
		ugBox.appendChild(ugField);
		ugBox.appendChild(ugList);
		form.appendChild(ugBox);
		let usergroups = null;
		let ugChosen = 0;
		const drawUg = () => {
			ugList.textContent = '';
			if (!usergroups) {
				ugList.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkLoading')));
				return;
			}
			const q = ugField.value.trim().toLowerCase();
			const rows = usergroups.filter(g => !q || g.label.toLowerCase().includes(q));
			if (!rows.length) {
				ugList.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoUsergroup')));
				return;
			}
			rows.forEach(g => {
				const lab = el('label', 'dolitalk-pickrow' + (g.count ? '' : ' dolitalk-row-gone'));
				const r = el('input');
				r.type = 'radio';
				r.name = 'dolitalk-usergroup';
				r.value = String(g.id);
				r.checked = ugChosen === g.id;
				// Nobody in it may use the messaging: nothing to follow
				r.disabled = !g.count;
				r.addEventListener('change', () => {
					ugChosen = g.id;
					if (!name.value.trim()) {
						name.value = g.label;
					}
					sync();
				});
				lab.appendChild(r);
				const mid = el('span', 'dolitalk-rowmain');
				mid.appendChild(el('span', 'dolitalk-rowname', g.label));
				mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', g.count ? t('DoliTalkUsergroupCount', g.count) : t('DoliTalkUsergroupNobody')));
				lab.appendChild(mid);
				ugList.appendChild(lab);
			});
		};
		ugField.addEventListener('input', drawUg);

		const create = el('button', 'dolitalk-btn dolitalk-btn-primary', t('DoliTalkCreateGroup'));
		create.type = 'submit';
		form.appendChild(screenFooter(t('DoliTalkCancel'), create));
		const way = () => (form.querySelector('input[name="dolitalk-way"]:checked') || {}).value || 'pick';
		const sync = () => {
			const w = way();
			pickBox.hidden = w !== 'pick';
			ugBox.hidden = w !== 'usergroup';
			create.disabled = !name.value.trim() || (w === 'pick' ? !selected.size : !ugChosen);
		};
		ways.addEventListener('change', async () => {
			sync();
			if (way() === 'usergroup' && !usergroups) {
				drawUg();
				try {
					usergroups = (await call('usergroups')).usergroups || [];
				} catch (e) {
					usergroups = [];
					fail(e);
				}
				drawUg();
			}
		});
		name.addEventListener('input', sync);
		form.addEventListener('submit', async (e) => {
			e.preventDefault();
			if (create.disabled) {
				return;
			}
			create.disabled = true;
			const w = way();
			try {
				const r = await call('groupnew', { label: name.value.trim(), users: w === 'pick' ? Array.from(selected).join(',') : '', usergroup: w === 'usergroup' ? ugChosen : 0 }, true);
				await refreshSummary(false).catch(() => {});
				openConv(convFor(parseInt(r.c, 10) || 0, 0));
			} catch (err) {
				fail(err);
				sync();
			}
		});
		sync();
		side.appendChild(form);
		name.focus();
	}

	/** Screen of a group: name, link, members and what the user may do. Never its messages. */
	function renderGroup() {
		const side = ui.side;
		const box = el('div', 'dolitalk-statusform dolitalk-groupscreen');
		side.appendChild(box);
		const g = S.group.info;
		const entry = summaryEntry(S.group.id);
		if (!g) {
			if (entry && entry.left) {
				// Left by himself: he may come back (not into an archived group)
				box.appendChild(groupHead(entry.label, false));
				box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t(entry.archived ? 'DoliTalkGroupLeftArchived' : 'DoliTalkGroupLeftText')));
				let join = null;
				if (!entry.archived) {
					join = el('button', 'dolitalk-btn dolitalk-btn-primary', t('DoliTalkGroupJoin'));
					join.type = 'button';
					join.addEventListener('click', async () => {
						join.disabled = true;
						if (await groupAct('groupjoin')) {
							openConv(convFor(S.group.id, 0));
						} else {
							join.disabled = false;
						}
					});
				}
				box.appendChild(screenFooter(t('DoliTalkBack'), join));
			} else {
				box.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkLoading')));
			}
			return;
		}
		const mine = g.me;
		const editable = mine.manage && !g.archived;
		box.appendChild(groupHead(g.label, editable));
		if (g.usergroup) {
			const p = el('p', 'dolitalk-sethelp dolitalk-linked');
			p.appendChild(icon('fa-sitemap'));
			p.appendChild(el('span', '', t('DoliTalkGroupLinked', g.usergroup.label)));
			box.appendChild(p);
		}
		if (g.archived) {
			box.appendChild(el('p', 'dolitalk-sethelp dolitalk-archivednote', t('DoliTalkGroupArchivedNote')));
		}
		if (!mine.member) {
			box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkGroupManagerNote')));
		}

		// Actions of an administrator of the group (or of a manager)
		if (mine.manage) {
			const acts = el('div', 'dolitalk-setacts');
			if (!g.archived) {
				const add = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
				add.type = 'button';
				add.appendChild(icon('fa-user-plus'));
				add.appendChild(el('span', '', t('DoliTalkGroupAdd')));
				add.addEventListener('click', () => {
					addBox.hidden = !addBox.hidden;
					if (!addBox.hidden && addBox.firstChild && addBox.firstChild.focusField) {
						addBox.firstChild.focusField();
					}
				});
				acts.appendChild(add);
			}
			const arch = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
			arch.type = 'button';
			arch.appendChild(icon(g.archived ? 'fa-box-open' : 'fa-archive'));
			arch.appendChild(el('span', '', t(g.archived ? 'DoliTalkGroupUnarchive' : 'DoliTalkGroupArchive')));
			arch.addEventListener('click', async () => {
				if (!g.archived && !(await ask(t('DoliTalkGroupArchiveConfirm', g.label), t('DoliTalkGroupArchive')))) {
					return;
				}
				groupAct('grouparchive', { on: g.archived ? 0 : 1 });
			});
			acts.appendChild(arch);
			box.appendChild(acts);
		}
		// Adding members: the picker, the members already there left out
		const addBox = el('div', 'dolitalk-pickbox dolitalk-addbox');
		addBox.hidden = true;
		if (editable) {
			const picked = new Set();
			const addNow = el('button', 'dolitalk-btn dolitalk-btn-primary dolitalk-btn-small', t('DoliTalkGroupAddPicked'));
			addNow.type = 'button';
			addNow.disabled = true;
			addBox.appendChild(colleaguePicker(picked, new Set(g.members.map(m => m.id).concat([me])), () => {
				addNow.disabled = !picked.size;
			}));
			const row = el('div', 'dolitalk-setacts dolitalk-setacts-end');
			row.appendChild(addNow);
			addBox.appendChild(row);
			addNow.addEventListener('click', async () => {
				addNow.disabled = true;
				await groupAct('groupadd', { users: Array.from(picked).join(',') });
			});
			box.appendChild(addBox);
		}

		box.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkGroupMembers', g.members.length)));
		const list = el('div', 'dolitalk-memberlist');
		const sorted = g.members.slice().sort((a, b) => ((a.role === 'admin' ? 0 : 1) - (b.role === 'admin' ? 0 : 1)) || person(a.id).name.localeCompare(person(b.id).name));
		sorted.forEach(m => list.appendChild(memberRow(g, m)));
		box.appendChild(list);

		// Leave (on the left, it is his own choice), open the conversation (on the right)
		const foot = el('div', 'dolitalk-footer');
		if (mine.member) {
			const leave = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-leave');
			leave.type = 'button';
			leave.appendChild(icon('fa-sign-out-alt'));
			leave.appendChild(el('span', '', t('DoliTalkGroupLeave')));
			leave.addEventListener('click', async () => {
				const text = t(g.usergroup ? 'DoliTalkGroupLeaveConfirmLinked' : 'DoliTalkGroupLeaveConfirm', g.label);
				if (await ask(text, t('DoliTalkGroupLeave'))) {
					const conv = convById(g.id);
					if (await groupAct('groupleave') && S.tab === 'group') {
						if (conv) {
							conv.loaded = false;
						}
						selectTab(S.listTab);
					}
				}
			});
			foot.appendChild(leave);
			const open = el('button', 'dolitalk-btn dolitalk-btn-primary', t('DoliTalkGroupOpen'));
			open.type = 'button';
			open.addEventListener('click', () => openConv(convFor(g.id, 0)));
			foot.appendChild(open);
		} else {
			const back = el('button', 'dolitalk-btn dolitalk-btn-secondary', t('DoliTalkBack'));
			back.type = 'button';
			back.addEventListener('click', () => screenBack());
			foot.appendChild(back);
		}
		box.appendChild(foot);
	}
	/** Picture and name of a group, the name changed in place by its administrators */
	function groupHead(label, editable) {
		const head = el('div', 'dolitalk-grouphead');
		head.appendChild(groupPhoto());
		const name = el('strong', 'dolitalk-groupname', label);
		head.appendChild(name);
		if (editable) {
			const pen = toolButton('', 'far fa-edit', t('DoliTalkGroupRename'), 'rename');
			pen.addEventListener('click', () => {
				const input = el('input', 'dolitalk-search dolitalk-renamefield');
				input.type = 'text';
				input.maxLength = 100;
				input.value = label;
				input.setAttribute('aria-label', t('DoliTalkGroupName'));
				let done = false;
				const finish = async (keep) => {
					if (done) {
						return;
					}
					done = true;
					const v = input.value.trim();
					if (keep && v && v !== label) {
						await groupAct('grouprename', { label: v });
					} else {
						renderSide();
					}
				};
				input.addEventListener('keydown', (e) => {
					if (e.key === 'Enter') {
						e.preventDefault();
						finish(true);
					} else if (e.key === 'Escape') {
						// Gives up the change only: the panel stays open
						e.stopPropagation();
						finish(false);
					}
				});
				input.addEventListener('keyup', (e) => {
					if (e.key === 'Escape') {
						e.stopPropagation();
					}
				});
				input.addEventListener('blur', () => finish(true));
				name.replaceWith(input);
				pen.hidden = true;
				input.focus();
				input.select();
			});
			head.appendChild(pen);
		}
		return head;
	}
	/** A member of the group: portrait, status, role, and the tools of an administrator */
	function memberRow(g, m) {
		const p = person(m.id);
		const row = el('div', 'dolitalk-memberrow' + (m.gone ? ' dolitalk-row-gone' : ''));
		row.appendChild(photoWithDot(p.photo, m.id));
		const mid = el('span', 'dolitalk-rowmain');
		mid.appendChild(el('span', 'dolitalk-rowname', m.id === me ? t('DoliTalkMeInList', p.name) : p.name));
		const sub = [];
		if (m.gone) {
			sub.push(t('DoliTalkMemberGone'));
		} else if (m.source === 'usergroup' && g.usergroup) {
			sub.push(t('DoliTalkMemberByUsergroup', g.usergroup.label));
		}
		if (sub.length) {
			mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', sub.join(' · ')));
		}
		row.appendChild(mid);
		if (m.role === 'admin') {
			row.appendChild(el('span', 'dolitalk-tag dolitalk-tag-admin', t('DoliTalkGroupAdmin')));
		}
		if (g.me.manage && !g.archived && m.id !== me) {
			const tools = el('span', 'dolitalk-membertools');
			const admin = m.role === 'admin';
			const role = toolButton('', admin ? 'fas fa-user' : 'fas fa-user-shield', t(admin ? 'DoliTalkGroupUnsetAdmin' : 'DoliTalkGroupSetAdmin', p.name), 'role');
			role.addEventListener('click', () => groupAct('grouprole', { u: m.id, role: admin ? 'member' : 'admin' }));
			tools.appendChild(role);
			const out = toolButton('dolitalk-tool-danger', 'fas fa-user-minus', t('DoliTalkGroupRemove', p.name), 'remove');
			out.addEventListener('click', async () => {
				const text = t(m.source === 'usergroup' && g.usergroup ? 'DoliTalkGroupRemoveConfirmLinked' : 'DoliTalkGroupRemoveConfirm', p.name, g.label);
				if (await ask(text, t('DoliTalkGroupRemoveShort'))) {
					groupAct('groupremove', { u: m.id });
				}
			});
			tools.appendChild(out);
			row.appendChild(tools);
		}
		return row;
	}

	/** All the groups of the entity, for the users with the right « Manage all the groups » */
	async function renderGroupsAll() {
		const side = ui.side;
		const box = el('div', 'dolitalk-statusform');
		box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkAllGroupsHelp')));
		const rows = el('div', 'dolitalk-rows');
		rows.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkLoading')));
		box.appendChild(rows);
		box.appendChild(screenFooter(t('DoliTalkBack'), null));
		side.appendChild(box);
		let list;
		try {
			list = (await call('groupsall')).groups || [];
		} catch (e) {
			fail(e);
			return;
		}
		if (S.tab !== 'groupsall' || !rows.isConnected) {
			return;
		}
		rows.textContent = '';
		if (!list.length) {
			rows.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoGroup')));
			return;
		}
		list.forEach(g => {
			const b = rowButton(g.archived ? ' dolitalk-row-gone' : '', { 'data-group': String(g.id) });
			b.appendChild(groupPhoto());
			const mid = el('span', 'dolitalk-rowmain');
			mid.appendChild(el('span', 'dolitalk-rowname', g.label));
			const sub = [t('DoliTalkMembersCount', g.members)];
			if (g.usergroup) {
				sub.push(g.usergroup);
			}
			if (g.mine) {
				sub.push(t('DoliTalkYouAreMember'));
			}
			mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', sub.join(' · ')));
			b.appendChild(mid);
			if (g.archived) {
				b.appendChild(el('span', 'dolitalk-tag', t('DoliTalkArchived')));
			}
			rows.appendChild(b);
		});
	}

	/** Writing to a colleague who is busy or on leave: he will read later */
	function renderNotice() {
		if (!ui) {
			return;
		}
		const conv = S.conv;
		const st = conv && conv.kind === 'direct' ? presenceOf(conv.with) : null;
		const show = !!st && (st.s === 'busy' || st.s === 'holiday') && !conv.gone;
		ui.notice.hidden = !show;
		if (show) {
			ui.notice.textContent = t(st.s === 'busy' ? 'DoliTalkBusyNotice' : 'DoliTalkHolidayNotice', titleOf(conv), statusText(st));
		}
	}

	// ---------- Sounds ----------

	const SOUNDS = {
		// Two rising notes: someone writes to you
		direct: [[880, 0.11, 'sine'], [1318.5, 0.2, 'sine']],
		// One soft note: a group or a thread
		group: [[659.25, 0.18, 'triangle']],
		// Three quick notes: someone names you
		mention: [[987.77, 0.08, 'sine'], [1174.66, 0.08, 'sine'], [1567.98, 0.18, 'sine']],
		// A ring of two tones, played again until the call is answered or ignored (lot T8)
		call: [[784, 0.16, 'sine'], [988, 0.16, 'sine'], [784, 0.16, 'sine'], [988, 0.3, 'sine']],
	};
	let audio = null;
	const lastRing = new Map();
	function play(sound, volume) {
		const seq = SOUNDS[sound];
		if (!seq || !(volume > 0) || (EMBED && !S.embedOn)) {
			return;
		}
		try {
			audio = audio || new (window.AudioContext || window.webkitAudioContext)();
			if (audio.state === 'suspended') {
				audio.resume();
			}
			let at = audio.currentTime + 0.01;
			seq.forEach(([freq, length, type]) => {
				const osc = audio.createOscillator();
				const gain = audio.createGain();
				osc.type = type;
				osc.frequency.value = freq;
				gain.gain.setValueAtTime(0.0001, at);
				gain.gain.exponentialRampToValueAtTime(0.3 * volume, at + 0.012);
				gain.gain.exponentialRampToValueAtTime(0.0001, at + length);
				osc.connect(gain).connect(audio.destination);
				osc.start(at);
				osc.stop(at + length + 0.02);
				at += length * 0.8;
			});
		} catch (e) {
			// No sound in this browser: heads and counts still tell
		}
	}
	function ring(c, sound) {
		const p = S.prefs.sounds;
		const now = Date.now();
		// A burst in one conversation: one sound every 5 s
		if (!p.on || now - (lastRing.get(c) || 0) < 5000) {
			return;
		}
		lastRing.set(c, now);
		play(sound, (parseInt(p[sound], 10) || 0) / 100);
	}

	// ---------- Heads ----------

	function heads() {
		try {
			const v = JSON.parse(local(store + '-heads', '[]'));
			return Array.isArray(v) ? v.filter(h => h && h.c > 0) : [];
		} catch (e) {
			return [];
		}
	}
	function saveHeads(list) {
		local(store + '-heads', '[]', JSON.stringify(list.slice(-20)));
	}
	function addHead(c, animate) {
		const list = heads().filter(h => h.c !== c);
		list.push({ c, at: Date.now() });
		saveHeads(list);
		renderHeads(animate ? c : false);
	}
	function removeHead(c) {
		const list = heads();
		if (list.some(h => h.c === c)) {
			saveHeads(list.filter(h => h.c !== c));
			renderHeads(false);
		}
	}

	// ---------- Floating bubbles (convention data-dol-floating, local layer) ----------

	/** Height kept free at the top of the window: the top menu of Dolibarr (sticky), plus a small gap */
	function topLimit() {
		const bar = document.getElementById('id-top');
		return bar && bar.offsetParent !== null ? bar.offsetHeight + 8 : 0;
	}
	function currentPlace() {
		return S.prefs.bubble ? Object.assign({}, S.prefs.bubble) : Object.assign({ fold: 0 }, S.place);
	}
	/** Rectangle of the bubble for a place, in the window */
	function rectOf(p, x) {
		const left = p.h === 'left' ? x : window.innerWidth - x - SIZE;
		const top = p.v === 'bottom' ? window.innerHeight - p.y - SIZE : p.y;
		return { left, top, right: left + SIZE, bottom: top + SIZE };
	}
	/**
	 * Other bubbles to avoid: marked ones of the same corner that were there first or that their user placed, and the
	 * small fixed elements of modules that do not follow the convention yet
	 */
	function obstacles(p, all) {
		const mine = floatingRank(ui.root);
		const out = [];
		const marked = new Set(document.querySelectorAll('[data-dol-floating]'));
		marked.forEach(n => {
			if (n === ui.root || ui.root.contains(n)) {
				return;
			}
			// A bubble placed by its user never moves; the others line up in a fixed order, the same on every page
			if (all || n.getAttribute('data-dol-floating-pinned') === '1' || floatingRank(n) < mine) {
				out.push(n);
			}
		});
		// Fixed buttons of modules that do not follow the convention: in the body or one level below
		const near = [];
		Array.from(document.body.children).forEach(n => {
			near.push(n);
			Array.from(n.children).forEach(c => near.push(c));
		});
		near.forEach(n => {
			if (marked.has(n) || n === ui.root || n === ui.corner || n === ui.menu || n.contains(ui.root) || ui.root.contains(n) || n.tagName === 'DIALOG' || n.tagName === 'SCRIPT' || n.querySelector('[data-dol-floating]')) {
				return;
			}
			const st = window.getComputedStyle(n);
			if (st.position === 'fixed' && st.display !== 'none' && st.visibility !== 'hidden') {
				out.push(n);
			}
		});
		return out.map(n => n.getBoundingClientRect()).filter(r => r.width > 0 && r.width <= 160 && r.height <= 160);
	}
	/** Order of a bubble in its corner: data-dol-floating-order (100 by default), then the name of its module */
	function floatingRank(n) {
		const order = parseInt(n.getAttribute('data-dol-floating-order'), 10);
		return String(isNaN(order) ? 100 : order).padStart(6, '0') + '|' + String(n.getAttribute('data-dol-floating') || '');
	}
	/** Distance to the edge once the other bubbles are avoided: the bubbles of a corner line up along its edge */
	function avoid(p, x) {
		const others = obstacles(p);
		for (let i = 0; i < 12; i++) {
			const r = rectOf(p, x);
			const hit = others.find(o => o.left < r.right + GAP && o.right > r.left - GAP && o.top < r.bottom + GAP && o.bottom > r.top - GAP);
			if (!hit) {
				break;
			}
			x = p.h === 'left' ? Math.round(hit.right) + GAP : Math.round(window.innerWidth - hit.left) + GAP;
		}
		return x;
	}
	function applyPlace() {
		if (!ui || S.moving || EMBED) {
			return;
		}
		const p = currentPlace();
		const pinned = !!S.prefs.bubble;
		const root = ui.root;
		let x = p.fold ? 0 : p.x;
		if (!pinned) {
			x = avoid(p, x);
		}
		// Always on screen, whatever the size of the window
		x = Math.max(0, Math.min(x, window.innerWidth - SIZE - 4));
		// Never under the top menu of Dolibarr
		const limit = topLimit();
		const y = p.v === 'top' ? Math.max(limit, Math.min(p.y, window.innerHeight - SIZE - 4)) : Math.max(0, Math.min(p.y, window.innerHeight - SIZE - limit));
		const before = root.getAttribute('style') || '';
		root.style.left = p.h === 'left' ? x + 'px' : 'auto';
		root.style.right = p.h === 'right' ? x + 'px' : 'auto';
		root.style.bottom = p.v === 'bottom' ? y + 'px' : 'auto';
		root.style.top = p.v === 'top' ? y + 'px' : 'auto';
		root.setAttribute('data-dol-floating-anchor', p.v + '-' + p.h);
		if (pinned) {
			root.setAttribute('data-dol-floating-pinned', '1');
		} else {
			root.removeAttribute('data-dol-floating-pinned');
		}
		['top', 'bottom', 'left', 'right'].forEach(k => root.classList.remove('dolitalk-at-' + k));
		root.classList.add('dolitalk-at-' + p.v, 'dolitalk-at-' + p.h);
		root.classList.toggle('dolitalk-folded', !!p.fold);
		if ((root.getAttribute('style') || '') !== before) {
			document.dispatchEvent(new CustomEvent('dolibarr:floating:changed', { detail: { name: 'dolitalk' } }));
		}
	}
	function savePlace(value) {
		S.prefs.bubble = value;
		applyPlace();
		if (S.open && S.tab === 'settings') {
			renderSide();
		}
		call('prefs', { name: 'bubble', value: value ? JSON.stringify(value) : '' }, true).catch(fail);
	}
	function samePlace(a, b) {
		return a.v === b.v && a.h === b.h && +a.x === +b.x && +a.y === +b.y;
	}
	function fold(on) {
		if (on && S.open) {
			toggle(false);
		}
		const p = currentPlace();
		p.fold = on ? 1 : 0;
		// Unfolded at the place of the administrator: nothing of the user to keep
		savePlace(!on && samePlace(p, S.place) ? null : p);
	}

	// ---------- Moving the bubble ----------

	function startMove() {
		if (!can.move || !ui) {
			return;
		}
		closeMenu();
		toggle(false);
		const r = ui.root.getBoundingClientRect();
		S.moving = { left: r.left, top: r.top, drag: null };
		ui.root.classList.add('dolitalk-moving');
		ui.root.classList.remove('dolitalk-folded');
		moveTo(r.left, r.top);
		ui.moveHelp.hidden = false;
		ui.button.focus();
	}
	function moveTo(left, top) {
		left = Math.max(0, Math.min(left, window.innerWidth - SIZE));
		top = Math.max(topLimit(), Math.min(top, window.innerHeight - SIZE));
		S.moving.left = left;
		S.moving.top = top;
		Object.assign(ui.root.style, { left: left + 'px', top: top + 'px', right: 'auto', bottom: 'auto' });
		// Marker of the corner it will be anchored to
		const p = placeFrom(left, top);
		ui.corner.className = 'dolitalk-corner dolitalk-corner-' + p.v + '-' + p.h;
		ui.corner.hidden = false;
	}
	/** Corner and distances of a position: nearest corner, lined up with the floating buttons nearby, else stuck to a near edge */
	function placeFrom(left, top) {
		const v = top + SIZE / 2 < window.innerHeight / 2 ? 'top' : 'bottom';
		const h = left + SIZE / 2 < window.innerWidth / 2 ? 'left' : 'right';
		let x = Math.round(h === 'left' ? left : window.innerWidth - left - SIZE);
		let y = Math.round(v === 'top' ? top : window.innerHeight - top - SIZE);
		// Lined up with another floating button nearby (same column or same row) first: placed exactly
		let alignedX = false;
		let alignedY = false;
		obstacles(null, true).forEach(o => {
			const ox = Math.round(h === 'left' ? o.left : window.innerWidth - o.right);
			const oy = Math.round(v === 'top' ? o.top : window.innerHeight - o.bottom);
			if (!alignedX && Math.abs(ox - x) <= ALIGN) {
				x = ox;
				alignedX = true;
			}
			if (!alignedY && Math.abs(oy - y) <= ALIGN) {
				y = oy;
				alignedY = true;
			}
		});
		// Else near an edge it sticks with the standard margin; at the top, the edge is the bottom of the top menu
		if (!alignedX) {
			x = x < MARGIN + SNAP ? MARGIN : x;
		}
		const edge = v === 'top' ? Math.max(MARGIN, topLimit()) : MARGIN;
		if (!alignedY) {
			y = y < edge + SNAP ? edge : y;
		}
		return { v, h, x, y, fold: 0 };
	}
	function endMove(keep) {
		if (!S.moving) {
			return;
		}
		const p = placeFrom(S.moving.left, S.moving.top);
		S.moving = null;
		ui.root.classList.remove('dolitalk-moving');
		ui.corner.hidden = true;
		ui.moveHelp.hidden = true;
		if (keep) {
			savePlace(p);
		} else {
			applyPlace();
		}
	}
	/** Folded: the tab slides up and down along its edge, kept where it is left */
	function bindTabSlide() {
		const b = ui.button;
		let d = null;
		b.addEventListener('pointerdown', (e) => {
			if (S.moving || e.button !== 0 || !currentPlace().fold) {
				return;
			}
			const r = ui.root.getBoundingClientRect();
			d = { y: e.clientY, top: r.top, moved: false, id: e.pointerId };
			// Captured at once: the tab is narrow, a quick or slanted drag leaves it before the 6 px threshold
			b.setPointerCapture(e.pointerId);
		});
		b.addEventListener('pointermove', (e) => {
			if (!d) {
				return;
			}
			if (!d.moved && Math.abs(e.clientY - d.y) < 6) {
				return;
			}
			if (!d.moved) {
				d.moved = true;
				ui.root.classList.add('dolitalk-sliding');
			}
			const top = Math.max(topLimit(), Math.min(d.top + e.clientY - d.y, window.innerHeight - SIZE - 4));
			const p = currentPlace();
			ui.root.style.top = p.v === 'top' ? top + 'px' : 'auto';
			ui.root.style.bottom = p.v === 'bottom' ? (window.innerHeight - top - SIZE) + 'px' : 'auto';
			placePanel();
		});
		const end = () => {
			if (!d) {
				return;
			}
			const moved = d.moved;
			d = null;
			ui.root.classList.remove('dolitalk-sliding');
			if (!moved) {
				return;
			}
			// The click that follows the slide does not open the panel
			S.droppedAt = Date.now();
			const r = ui.root.getBoundingClientRect();
			const p = currentPlace();
			p.y = Math.round(p.v === 'top' ? r.top : window.innerHeight - r.bottom);
			savePlace(p);
		};
		b.addEventListener('pointerup', end);
		b.addEventListener('pointercancel', end);
	}
	function bindMove() {
		const b = ui.button;
		// Held down for a moment (mouse, pen): the bubble follows the pointer at once, dropped where it is released.
		// A touch screen keeps its long press for the menu.
		let hold = null;
		b.addEventListener('pointerdown', (e) => {
			if (S.moving || !can.move || e.button !== 0 || e.pointerType === 'touch' || currentPlace().fold) {
				return;
			}
			const start = { x: e.clientX, y: e.clientY, id: e.pointerId };
			hold = start;
			hold.timer = setTimeout(() => {
				if (hold !== start) {
					return;
				}
				hold = null;
				startMove();
				if (!S.moving) {
					return;
				}
				S.moving.drag = { dx: start.x - S.moving.left, dy: start.y - S.moving.top };
				try {
					b.setPointerCapture(start.id);
				} catch (e) {
					// Pointer already released: the drag ends with it
				}
				ui.root.classList.add('dolitalk-grabbing');
			}, HOLD_MS);
		});
		const cancelHold = () => {
			if (hold) {
				clearTimeout(hold.timer);
				hold = null;
			}
		};
		b.addEventListener('pointermove', (e) => {
			// Moved before the end of the wait: a plain click or a selection, not a grab
			if (hold && Math.hypot(e.clientX - hold.x, e.clientY - hold.y) > 6) {
				cancelHold();
			}
		});
		b.addEventListener('pointerup', cancelHold);
		b.addEventListener('pointercancel', cancelHold);
		b.addEventListener('pointerdown', (e) => {
			if (!S.moving) {
				return;
			}
			e.preventDefault();
			b.setPointerCapture(e.pointerId);
			S.moving.drag = { dx: e.clientX - S.moving.left, dy: e.clientY - S.moving.top };
		});
		b.addEventListener('pointermove', (e) => {
			if (S.moving && S.moving.drag) {
				moveTo(e.clientX - S.moving.drag.dx, e.clientY - S.moving.drag.dy);
			}
		});
		b.addEventListener('pointerup', (e) => {
			if (S.moving && S.moving.drag) {
				ui.root.classList.remove('dolitalk-grabbing');
				b.releasePointerCapture(e.pointerId);
				// The click that follows the drop does not open the panel
				S.droppedAt = Date.now();
				endMove(true);
			}
		});
		document.addEventListener('keydown', (e) => {
			if (!S.moving) {
				return;
			}
			const step = e.shiftKey ? 1 : 10;
			const d = { ArrowLeft: [-step, 0], ArrowRight: [step, 0], ArrowUp: [0, -step], ArrowDown: [0, step] }[e.key];
			if (d) {
				e.preventDefault();
				moveTo(S.moving.left + d[0], S.moving.top + d[1]);
			} else if (e.key === 'Enter') {
				e.preventDefault();
				endMove(true);
			} else if (e.key === 'Escape') {
				e.preventDefault();
				endMove(false);
			}
		}, true);
	}

	// ---------- Menu of the bubble (right click, long press) ----------

	function openMenu(x, y) {
		const items = [];
		if (can.move) {
			items.push(['move', 'DoliTalkMove', 'fa-arrows-alt']);
		}
		const p = currentPlace();
		items.push(p.fold ? ['unfold', 'DoliTalkUnfold', 'fa-expand'] : ['fold', 'DoliTalkFold', 'fa-compress']);
		if (S.prefs.bubble && can.move && !samePlace(p, S.place)) {
			items.push(['reset', 'DoliTalkResetPlace', 'fa-undo']);
		}
		items.unshift(quiet() && S.me.s === 'busy' ? ['unbusy', 'DoliTalkStopBusy', 'fa-bell'] : ['busy', 'DoliTalkBusyHour', 'fa-bell-slash'], ['status', 'DoliTalkChangeStatus', 'fa-circle']);
		if (anyUnread()) {
			items.unshift(['readall', 'DoliTalkReadAll', 'fa-check-double']);
		}
		if (detached()) {
			items.push(['dock', 'DoliTalkDockPanel', 'fa-link']);
		}
		if (APP_URL && can.messaging) {
			items.push(['app', 'DoliTalkOpenApp', 'fa-external-link-alt']);
			if (QR) {
				items.push(['phone', 'DoliTalkPhone', 'fa-mobile-alt']);
			}
		}
		S.menuHead = 0;
		fillMenu(items, x, y);
	}
	/** The menu, near the pointer: items [action, key of the text, picto] */
	function fillMenu(items, x, y) {
		const menu = ui.menu;
		menu.textContent = '';
		items.forEach(([act, key, ic]) => {
			const it = el('button', 'dolitalk-menuitem');
			it.type = 'button';
			it.setAttribute('role', 'menuitem');
			it.setAttribute('data-menu', act);
			it.appendChild(icon(ic));
			it.appendChild(el('span', '', t(key)));
			menu.appendChild(it);
		});
		menu.hidden = false;
		const r = menu.getBoundingClientRect();
		menu.style.left = Math.max(4, Math.min(x, window.innerWidth - r.width - 4)) + 'px';
		menu.style.top = Math.max(4, Math.min(y, window.innerHeight - r.height - 4)) + 'px';
		const first = menu.querySelector('button');
		if (first) {
			first.focus();
		}
	}
	function closeMenu() {
		if (ui && !ui.menu.hidden) {
			ui.menu.hidden = true;
		}
	}
	function menuAction(act) {
		closeMenu();
		if (act.startsWith('h-')) {
			headAction(act, S.menuHead);
			return;
		}
		if (act === 'move') {
			startMove();
		} else if (act === 'fold') {
			fold(true);
		} else if (act === 'unfold') {
			fold(false);
		} else if (act === 'reset') {
			savePlace(null);
		} else if (act === 'readall') {
			readAll();
		} else if (act === 'busy') {
			chooseStatus('busy', '60', S.me.m || '', '0');
		} else if (act === 'unbusy') {
			chooseStatus('', '0', S.me.m || '', '0');
		} else if (act === 'status') {
			toggle(true).then(() => selectTab('status'));
			return;
		} else if (act === 'dock') {
			dock();
		} else if (act === 'app') {
			openApp();
		} else if (act === 'phone') {
			toggle(true).then(() => selectTab('phone'));
			return;
		}
		if (act !== 'move') {
			ui.button.focus();
		}
	}
	/** Action of the menu of a portrait */
	function headAction(act, id) {
		const c = summaryEntry(id);
		const back = () => {
			const h = ui.headsBox.querySelector('[data-head="' + id + '"]');
			(h || ui.button).focus();
		};
		if (act === 'h-open') {
			removeHead(id);
			S.tab = 'talks';
			S.listTab = 'talks';
			openEntry(id);
			return;
		}
		if (act === 'h-close') {
			// The conversation stays unread
			removeHead(id);
			ui.button.focus();
			return;
		}
		if (!c) {
			return;
		}
		if (act === 'h-read') {
			readFromPreview(c).then(back);
		} else if (act === 'h-preview-off' || act === 'h-preview-on') {
			setPreviewOff(id, act === 'h-preview-off');
			back();
		} else if (act === 'h-mute' || act === 'h-unmute') {
			muteEntry(c, act === 'h-mute');
			ui.button.focus();
		}
	}
	function bindMenu() {
		const b = ui.button;
		b.addEventListener('contextmenu', (e) => {
			e.preventDefault();
			openMenu(e.clientX, e.clientY);
		});
		b.addEventListener('keydown', (e) => {
			if (e.key === 'ContextMenu' || (e.key === 'F10' && e.shiftKey)) {
				e.preventDefault();
				const r = b.getBoundingClientRect();
				openMenu(r.left, r.top - 8);
			}
		});
		// Long press on a touch screen
		let press = 0;
		b.addEventListener('touchstart', (e) => {
			const touch = e.touches[0];
			press = setTimeout(() => {
				press = -1;
				openMenu(touch.clientX, touch.clientY);
			}, 600);
		}, { passive: true });
		['touchend', 'touchmove', 'touchcancel'].forEach(ev => b.addEventListener(ev, (e) => {
			if (press === -1 && ev === 'touchend') {
				// The press opened the menu: no click
				e.preventDefault();
			}
			clearTimeout(press);
			press = 0;
		}));
		ui.menu.addEventListener('click', (e) => {
			const it = e.target.closest('[data-menu]');
			if (it) {
				menuAction(it.getAttribute('data-menu'));
			}
		});
		ui.menu.addEventListener('keydown', (e) => {
			const items = Array.from(ui.menu.querySelectorAll('button'));
			const i = items.indexOf(document.activeElement);
			if (e.key === 'Escape') {
				closeMenu();
				const h = S.menuHead ? ui.headsBox.querySelector('[data-head="' + S.menuHead + '"]') : null;
				(h || b).focus();
			} else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				items[(i + (e.key === 'ArrowDown' ? 1 : items.length - 1)) % items.length].focus();
			}
		});
		document.addEventListener('pointerdown', (e) => {
			if (!ui.menu.hidden && !ui.menu.contains(e.target)) {
				closeMenu();
			}
		}, true);
	}

	// ---------- Interface ----------

	function el(tag, cls, text) {
		const e = document.createElement(tag);
		if (tag === 'form') {
			// Our forms are only driven by their submit event. A page script doing $('form').submit()
			// (sirene module for example) would otherwise natively submit them too, and this last
			// navigation (GET on the current page) would cancel the post of the real form of the page.
			e.submit = function () {};
		}
		if (cls) {
			e.className = cls;
		}
		if (text !== undefined && text !== null) {
			e.textContent = text;
		}
		return e;
	}
	function icon(name) {
		const i = el('span', 'fas ' + name);
		i.setAttribute('aria-hidden', 'true');
		return i;
	}
	function iconButton(cls, ic, label) {
		const b = el('button', cls);
		b.type = 'button';
		b.title = label;
		b.setAttribute('aria-label', label);
		b.appendChild(icon(ic));
		return b;
	}
	/** Round icon button « low emphasis » of Dolibarr (class of the core from 24, same look given by the module before) */
	function toolButton(cls, ic, label, act) {
		const b = el('button', 'btn-low-emphasis --btn-icon dolitalk-tool' + (cls ? ' ' + cls : ''));
		b.type = 'button';
		b.title = label;
		b.setAttribute('aria-label', label);
		b.setAttribute('data-act', act);
		const i = el('span', ic);
		i.setAttribute('aria-hidden', 'true');
		b.appendChild(i);
		return b;
	}
	/** Photo made on the server (DoliTalkMessage::people(), action=photo), never a text of a user */
	function photo(html) {
		const ph = el('span', 'dolitalk-photo');
		if (html) {
			ph.innerHTML = html;
		} else {
			ph.appendChild(icon('fa-user'));
		}
		return ph;
	}
	/** A mention, a reference of an object or a link: in this order of the regular expression */
	const TOKENS = /(\bhttps?:\/\/[^\s<>"']+)|@\{(\d{1,10})\}|(?<![\p{L}\p{N}_&#/])#([\p{L}\p{N}][\p{L}\p{N}_\-/.]{0,62}[\p{L}\p{N}])/gu;
	/**
	 * Text of a message, built node by node (never HTML): http(s) links clickable, mentions « @{id} » shown with the
	 * name (stressed when it is him), « #reference » linked to its card when the server said the reader may open it
	 */
	function richText(text, refs) {
		const frag = document.createDocumentFragment();
		const re = new RegExp(TOKENS.source, 'gu');
		let last = 0;
		let m;
		while ((m = re.exec(text)) !== null) {
			let end = m.index + m[0].length;
			frag.appendChild(document.createTextNode(text.slice(last, m.index)));
			if (m[1]) {
				let link = m[1];
				// Punctuation at the end of a sentence is not part of the link
				const trail = link.match(/[.,;:!?)\]]+$/);
				if (trail) {
					link = link.slice(0, -trail[0].length);
					end = m.index + link.length;
				}
				const a = el('a', '', link);
				a.href = link;
				a.target = '_blank';
				a.rel = 'noopener noreferrer nofollow';
				frag.appendChild(a);
			} else if (m[2]) {
				const id = parseInt(m[2], 10);
				const sp = el('span', 'dolitalk-mention' + (id === me ? ' dolitalk-mention-me' : ''), '@' + person(id).name);
				frag.appendChild(sp);
			} else {
				const ref = (refs || {})[m[3]];
				if (ref && ref.url) {
					const a = el('a', 'dolitalk-ref', '#' + m[3]);
					a.href = ref.url;
					if (FULL) {
						// The application (or Inbox) holds the messaging only: a card opens in another tab
						a.target = '_blank';
						a.rel = 'noopener';
					}
					frag.appendChild(a);
				} else {
					frag.appendChild(document.createTextNode('#' + m[3]));
				}
			}
			last = end;
			re.lastIndex = end;
		}
		frag.appendChild(document.createTextNode(text.slice(last)));
		return frag;
	}
	/** Text of a message in one line (previews, quotes): mentions with the name */
	function plainText(text) {
		return String(text || '').replace(/@\{(\d{1,10})\}/g, (x, id) => '@' + person(parseInt(id, 10)).name);
	}
	function when(ts) {
		const d = new Date(ts * 1000);
		const sameDay = d.toDateString() === new Date().toDateString();
		const time = d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
		return sameDay ? time : d.toLocaleDateString([], { day: '2-digit', month: '2-digit' }) + ' ' + time;
	}
	function short(ts) {
		const d = new Date(ts * 1000);
		return d.toDateString() === new Date().toDateString() ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString([], { day: '2-digit', month: '2-digit' });
	}
	function person(id) {
		return S.people[id] || { name: '?', photo: '' };
	}
	function titleOf(conv) {
		if (conv.kind === 'object') {
			return conv.label || t('DoliTalkThread');
		}
		const entry = conv.id ? summaryEntry(conv.id) : null;
		if (entry && entry.type === 'group') {
			return entry.label;
		}
		return person(conv.with || (entry ? entry.with : 0)).name;
	}

	function build() {
		const root = el('div', 'dolitalk-root' + (EMBED ? ' dolitalk-embed' : ''));
		root.setAttribute('data-dol-floating', 'dolitalk');
		root.setAttribute('data-dol-floating-order', '100');

		const button = iconButton('dolitalk-button', 'fa-comments', 'DoliTalk');
		button.setAttribute('aria-haspopup', 'dialog');
		button.setAttribute('aria-expanded', 'false');
		const badge = el('span', 'dolitalk-badge');
		badge.hidden = true;
		button.appendChild(badge);
		// His own status on the bubble, like the dot of a portrait
		const meDot = el('span', 'dolitalk-medot');
		button.appendChild(meDot);

		const headsBox = el('div', 'dolitalk-heads');
		headsBox.setAttribute('role', 'group');
		// The thread of the card of the page, just above the bubble, below the heads of the people
		const cardHead = el('button', 'dolitalk-cardhead');
		cardHead.type = 'button';
		cardHead.hidden = true;

		const panel = el('section', 'dolitalk-panel');
		panel.hidden = true;
		panel.setAttribute('role', 'dialog');
		panel.setAttribute('aria-label', 'DoliTalk');

		const head = el('header', 'dolitalk-head');
		const back = iconButton('dolitalk-hbtn dolitalk-back', 'fa-arrow-left', t('DoliTalkBack'));
		// Portrait of the one he talks to, with his status (conversation only)
		const headAvatar = el('span', 'dolitalk-headavatar');
		headAvatar.hidden = true;
		const titleBox = el('span', 'dolitalk-titlebox');
		const title = el('span', 'dolitalk-title', 'DoliTalk');
		const subtitle = el('span', 'dolitalk-subtitle');
		subtitle.hidden = true;
		titleBox.appendChild(title);
		titleBox.appendChild(subtitle);
		const statusBtn = el('button', 'dolitalk-hbtn dolitalk-statusbtn');
		statusBtn.type = 'button';
		const mute = iconButton('dolitalk-hbtn dolitalk-mute', 'fa-bell', t('DoliTalkMute'));
		// Group: its members, its name, leave it
		const members = iconButton('dolitalk-hbtn dolitalk-membersbtn', 'fa-users', t('DoliTalkGroupInfo'));
		members.hidden = true;
		// Calls (lot T8): voice and video, in direct conversations and groups
		const callAudio = iconButton('dolitalk-hbtn dolitalk-callbtn', 'fa-phone', t('DoliTalkCallAudio'));
		const callVideo = iconButton('dolitalk-hbtn dolitalk-callbtn', 'fa-video', t('DoliTalkCallVideo'));
		callAudio.hidden = true;
		callVideo.hidden = true;
		callAudio.addEventListener('click', () => startCall(false));
		callVideo.addEventListener('click', () => startCall(true));
		// Details of the conversation (third column), shown or not by the user when there is room for it
		// Search in the conversation (0.20.0)
		const findBtn = iconButton('dolitalk-hbtn dolitalk-findbtn', 'fa-search', t('DoliTalkFind'));
		findBtn.hidden = true;
		findBtn.setAttribute('aria-pressed', 'false');
		const infoBtn = iconButton('dolitalk-hbtn dolitalk-infobtn', 'fa-info-circle', t('DoliTalkDetails'));
		infoBtn.hidden = true;
		const settings = iconButton('dolitalk-hbtn', 'fa-cog', t('DoliTalkSettings'));
		const wide = iconButton('dolitalk-hbtn dolitalk-widebtn', 'fa-expand-alt', t('DoliTalkWide'));
		const close = iconButton('dolitalk-hbtn dolitalk-closebtn', 'fa-times', t('DoliTalkClose'));
		[back, headAvatar, titleBox, statusBtn, callAudio, callVideo, members, mute, findBtn, infoBtn, settings, wide, close].forEach(n => head.appendChild(n));
		// The open panel is moved by its header (§5.7)
		head.tabIndex = 0;
		head.setAttribute('aria-roledescription', t('DoliTalkPanelHeader'));
		head.title = t('DoliTalkPanelMoveHelp');

		const tabs = el('nav', 'dolitalk-tabs');
		tabs.setAttribute('role', 'tablist');

		const body = el('div', 'dolitalk-body');
		const side = el('div', 'dolitalk-side');
		const view = el('div', 'dolitalk-view');
		const list = el('div', 'dolitalk-list');
		list.setAttribute('role', 'log');
		list.setAttribute('aria-live', 'polite');
		const typing = el('div', 'dolitalk-typing opacitymedium');
		typing.hidden = true;
		const gone = el('div', 'dolitalk-gone opacitymedium', t('DoliTalkGone'));
		gone.hidden = true;
		const notice = el('div', 'dolitalk-notice');
		notice.hidden = true;
		notice.setAttribute('role', 'status');
		const form = el('form', 'dolitalk-compose');
		const input = el('textarea', 'dolitalk-input');
		input.rows = 1;
		input.maxLength = parseInt(ctx('maxLength', 4000), 10) || 4000;
		input.placeholder = t('DoliTalkWrite');
		input.setAttribute('aria-label', t('DoliTalkWrite'));
		const send = iconButton('dolitalk-send', 'fa-paper-plane', t('DoliTalkSend'));
		send.type = 'submit';
		// Files: the clip, a drop on the conversation, or a paste (a screenshot)
		const attach = iconButton('dolitalk-attach', 'fa-paperclip', t('DoliTalkAttach'));
		attach.hidden = UPLOAD_MAX_KB <= 0;
		const picker = el('input');
		picker.type = 'file';
		picker.multiple = true;
		picker.hidden = true;
		picker.tabIndex = -1;
		attach.addEventListener('click', () => picker.click());
		picker.addEventListener('change', () => {
			addFiles(Array.from(picker.files || []));
			picker.value = '';
		});
		// One pill: the clip, the emojis, the text and the send button inside the same field
		const emojiBtn = el('button', 'dolitalk-emojibtn');
		emojiBtn.type = 'button';
		emojiBtn.title = t('DoliTalkEmoji');
		emojiBtn.setAttribute('aria-label', t('DoliTalkEmoji'));
		emojiBtn.setAttribute('aria-haspopup', 'dialog');
		emojiBtn.setAttribute('aria-expanded', 'false');
		const smile = el('span', 'far fa-smile');
		smile.setAttribute('aria-hidden', 'true');
		emojiBtn.appendChild(smile);
		const field = el('div', 'dolitalk-field');
		field.appendChild(attach);
		field.appendChild(emojiBtn);
		field.appendChild(input);
		field.appendChild(send);
		form.appendChild(picker);
		form.appendChild(field);
		// Narrow panel on a card: « Linked threads (n) », or the way back to the thread of the card
		const relatedBar = el('div', 'dolitalk-relatedbar');
		relatedBar.hidden = true;
		// Bar of the search in the conversation: field, « 3 / 12 », older, newer, close
		const find = el('div', 'dolitalk-find');
		find.hidden = true;
		find.setAttribute('role', 'search');
		const findInput = el('input', 'dolitalk-findinput');
		findInput.type = 'search';
		findInput.placeholder = t('DoliTalkFindPlaceholder');
		findInput.setAttribute('aria-label', t('DoliTalkFindPlaceholder'));
		const findCount = el('span', 'dolitalk-findcount opacitymedium');
		findCount.setAttribute('aria-live', 'polite');
		const findOlder = iconButton('dolitalk-findnav', 'fa-chevron-up', t('DoliTalkFindOlder'));
		const findNewer = iconButton('dolitalk-findnav', 'fa-chevron-down', t('DoliTalkFindNewer'));
		const findClose = iconButton('dolitalk-findnav', 'fa-times', t('DoliTalkFindClose'));
		[findInput, findCount, findOlder, findNewer, findClose].forEach(n => find.appendChild(n));
		view.appendChild(relatedBar);
		view.appendChild(find);
		view.appendChild(list);
		view.appendChild(typing);
		view.appendChild(gone);
		view.appendChild(notice);
		// The message answered, above the field
		const replyBar = el('div', 'dolitalk-replybar');
		replyBar.hidden = true;
		view.appendChild(replyBar);
		// Files chosen, not sent yet
		const tray = el('div', 'dolitalk-tray');
		tray.hidden = true;
		view.appendChild(tray);
		if (UPLOAD_MAX_KB > 0) {
			view.setAttribute('data-drop', t('DoliTalkDropHere'));
			let depth = 0;
			const hasFiles = (e) => e.dataTransfer && Array.from(e.dataTransfer.types || []).includes('Files');
			view.addEventListener('dragenter', (e) => {
				if (hasFiles(e) && !form.hidden) {
					depth++;
					view.classList.add('dolitalk-dropping');
				}
			});
			view.addEventListener('dragleave', () => {
				depth = Math.max(0, depth - 1);
				if (!depth) {
					view.classList.remove('dolitalk-dropping');
				}
			});
			view.addEventListener('dragover', (e) => {
				if (hasFiles(e) && !form.hidden) {
					e.preventDefault();
					e.dataTransfer.dropEffect = 'copy';
				}
			});
			view.addEventListener('drop', (e) => {
				depth = 0;
				view.classList.remove('dolitalk-dropping');
				if (hasFiles(e) && !form.hidden) {
					e.preventDefault();
					addFiles(Array.from(e.dataTransfer.files || []));
				}
			});
			input.addEventListener('paste', (e) => {
				const files = Array.from((e.clipboardData && e.clipboardData.files) || []);
				if (files.length) {
					e.preventDefault();
					addFiles(files);
				}
			});
		}
		view.appendChild(form);
		body.appendChild(side);
		body.appendChild(view);
		// Two columns and nothing open yet: a word instead of an empty half
		const pick = el('div', 'dolitalk-pick opacitymedium');
		pick.appendChild(icon('fa-comments'));
		pick.appendChild(el('span', '', t('DoliTalkPickTalk')));
		pick.hidden = true;
		body.appendChild(pick);
		// Third column: who, the cards named, the files sent (renderInfo)
		const info = el('aside', 'dolitalk-info');
		info.hidden = true;
		info.setAttribute('aria-label', t('DoliTalkDetails'));
		body.appendChild(info);

		panel.appendChild(head);
		panel.appendChild(tabs);
		panel.appendChild(body);
		// Grips to change its size, on the edges and the corners
		const grips = ['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw'].map(dir => {
			const g = el('div', 'dolitalk-grip dolitalk-grip-' + dir);
			g.setAttribute('data-grip', dir);
			g.setAttribute('aria-hidden', 'true');
			g.hidden = true;
			panel.appendChild(g);
			return g;
		});
		root.appendChild(panel);
		root.appendChild(headsBox);
		root.appendChild(cardHead);
		root.appendChild(button);

		const corner = el('div', 'dolitalk-corner');
		corner.hidden = true;
		const moveHelp = el('div', 'dolitalk-movehelp', t('DoliTalkMoveHelp'));
		moveHelp.hidden = true;
		moveHelp.setAttribute('role', 'status');
		const menu = el('div', 'dolitalk-menu');
		menu.setAttribute('role', 'menu');
		menu.hidden = true;
		root.appendChild(moveHelp);
		document.body.appendChild(root);
		document.body.appendChild(corner);
		document.body.appendChild(menu);

		const dialog = el('dialog', 'dolitalk-dialog');
		const dialogText = el('p', '', t('DoliTalkConfirmErase'));
		dialog.appendChild(dialogText);
		const actions = el('div', 'dolitalk-dialog-actions');
		const cancel = el('button', 'dolitalk-btn dolitalk-btn-secondary', t('DoliTalkCancel'));
		cancel.type = 'button';
		// Destructive action: the red button of Dolibarr
		const confirm = el('button', 'butActionDelete dolitalk-btn dolitalk-btn-danger dolitalk-dialog-delete', t('DoliTalkErase'));
		confirm.type = 'button';
		actions.appendChild(cancel);
		actions.appendChild(confirm);
		dialog.appendChild(actions);
		document.body.appendChild(dialog);

		button.addEventListener('click', () => {
			if (S.moving || Date.now() - (S.droppedAt || 0) < 400) {
				return;
			}
			// Folded on the edge: the tab opens the panel at once, and it stays folded (unfolded by the menu or the settings)
			toggle();
		});
		close.addEventListener('click', () => toggle(false));
		back.addEventListener('click', () => (isScreen(S.tab) ? screenBack() : showList()));
		members.addEventListener('click', () => {
			if (S.conv && S.conv.kind === 'group' && S.conv.id) {
				openGroup(S.conv.id, 'conv');
			}
		});
		settings.addEventListener('click', () => selectTab(S.tab === 'settings' ? S.listTab : 'settings'));
		findBtn.addEventListener('click', () => (S.find ? closeFind() : openFind()));
		findInput.addEventListener('input', () => {
			clearTimeout(S.timers.find);
			S.timers.find = setTimeout(runFind, 300);
		});
		// Enter: the next older one, Shift+Enter: the newer one, Escape: closed (the bubble keeps its own Escape)
		findInput.addEventListener('keydown', (e) => {
			if (e.key === 'Enter') {
				e.preventDefault();
				stepFind(e.shiftKey ? -1 : 1);
			} else if (e.key === 'Escape') {
				e.preventDefault();
				e.stopPropagation();
				closeFind();
			}
		});
		findOlder.addEventListener('click', () => stepFind(1));
		findNewer.addEventListener('click', () => stepFind(-1));
		findClose.addEventListener('click', () => closeFind());
		infoBtn.addEventListener('click', () => {
			S.infoOff = !S.infoOff;
			local(store + '-info-off', '0', S.infoOff ? '1' : '0');
			layout();
		});
		statusBtn.addEventListener('click', () => selectTab(S.tab === 'status' ? S.listTab : 'status'));
		// « Enlarge »: a shortcut between his usual size and a large one, where the panel is
		wide.addEventListener('click', () => {
			S.big = !S.big;
			layout();
			if (S.open) {
				animateIn();
			}
		});
		mute.addEventListener('click', () => toggleMute());
		tabs.addEventListener('click', (e) => {
			const b = e.target.closest('[data-tab]');
			if (b) {
				selectTab(b.getAttribute('data-tab'));
			}
		});
		tabs.addEventListener('keydown', (e) => {
			if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') {
				return;
			}
			const all = Array.from(tabs.querySelectorAll('[data-tab]'));
			const i = all.indexOf(document.activeElement);
			const next = all[(i + (e.key === 'ArrowRight' ? 1 : all.length - 1)) % all.length];
			next.focus();
			selectTab(next.getAttribute('data-tab'));
		});
		form.addEventListener('submit', (e) => {
			e.preventDefault();
			submit();
		});
		input.addEventListener('keydown', (e) => {
			// Enter sends (or picks the colleague offered after « @ »), Shift + Enter goes to the next line
			if (e.key === 'Enter' && !e.shiftKey && !e.isComposing && !mentions.open() && !(emojis && emojis.open())) {
				e.preventDefault();
				submit();
			}
		});
		// Escape closes on its release when pressed briefly: held, it only hides the bubbles for a moment
		input.addEventListener('keyup', (e) => {
			if (e.key === 'Escape' && S.escShort) {
				// A brief Escape closes the list of « @ » first, then gives up the reply, then closes the panel
				if (mentions.wasOpen() || (emojis && emojis.wasOpen())) {
					return;
				}
				if (S.conv && S.conv.replyTo) {
					S.conv.replyTo = 0;
					renderReplyBar();
					draftTyped();
					return;
				}
				toggle(false);
			}
		});
		input.addEventListener('input', () => {
			grow(input);
			sendTyping();
			draftTyped();
		});
		panel.addEventListener('keyup', (e) => {
			if (e.key === 'Escape' && S.escShort && e.target !== input && !e.target.closest('.dolitalk-change')) {
				toggle(false);
			}
		});
		cancel.addEventListener('click', () => dialog.close());
		// The wheel over the panel scrolls what is under it in the panel, or nothing: never the page behind (the header,
		// the tabs, the field to write or a short list cannot pass it on)
		panel.addEventListener('wheel', (e) => {
			let n = e.target;
			while (n && n !== panel) {
				const st = window.getComputedStyle(n);
				const scrollable = /(auto|scroll)/.test(st.overflowY) && n.scrollHeight > n.clientHeight + 1;
				if (scrollable) {
					const up = e.deltaY < 0;
					const can = up ? n.scrollTop > 0 : n.scrollTop + n.clientHeight < n.scrollHeight - 1;
					if (can) {
						return;
					}
					break;
				}
				n = n.parentElement;
			}
			e.preventDefault();
		}, { passive: false });
		list.addEventListener('click', onListClick);
		list.addEventListener('mouseover', placeTools);
		list.addEventListener('focusin', placeTools);
		list.addEventListener('pointerdown', startSelecting);
		side.addEventListener('click', onSideClick);
		window.addEventListener('resize', () => {
			applyPlace();
			placePanel();
			renderHeads(false);
		});
		document.addEventListener('dolibarr:floating:changed', (e) => {
			if (!e.detail || e.detail.name !== 'dolitalk') {
				requestAnimationFrame(applyPlace);
			}
		});
		// Heads closed or added in another tab
		window.addEventListener('storage', (e) => {
			if (e.key === store + '-heads') {
				renderHeads(false);
			}
		});

		return { headAvatar, pick, info, infoBtn, find, findBtn, findInput, findCount, findOlder, findNewer, grips, root, button, badge, meDot, headsBox, cardHead, panel, head, back, title, subtitle, statusBtn, members, mute, wide, callAudio, callVideo, relatedBar, tabs, body, side, view, list, typing, gone, notice, replyBar, tray, form, field, input, emojiBtn, send, dialog, dialogText, confirm, corner, moveHelp, menu };
	}
	function grow(input) {
		input.style.height = 'auto';
		// scrollHeight leaves out the borders (a theme may give some): added, else a scrollbar shows on one line
		const borders = input.offsetHeight - input.clientHeight;
		const full = input.scrollHeight + borders;
		input.style.height = Math.min(full, 140) + 'px';
		// The scrollbar only once the field reached its largest height
		input.style.overflowY = full > 140 ? 'auto' : 'hidden';
	}

	// ---------- Tabs ----------

	function tabList() {
		const list = [];
		if (S.card) {
			list.push({ id: 'card', label: t('DoliTalkTabCard'), icon: 'fa-file-alt', count: () => S.card.unread });
		}
		if (can.messaging) {
			list.push({ id: 'talks', label: t('DoliTalkTabTalks'), icon: 'fa-comments', count: talksUnread });
			list.push({ id: 'people', label: t('DoliTalkTabPeople'), icon: 'fa-user-friends', count: () => 0 });
		}
		return list.concat(S.extraTabs);
	}
	function talksUnread() {
		return S.summary.reduce((n, c) => n + (c.muted ? 0 : c.unread), 0);
	}
	/** A conversation of his list has unread messages (muted ones too: « Mark all as read » takes them) */
	function anyUnread() {
		return S.summary.some(c => c.unread > 0);
	}
	/**
	 * « Mark all as read » (0.22.0): every conversation of his list up to its last message, then the counts, the heads
	 * and the notifications of the system follow
	 */
	async function readAll() {
		if (!anyUnread()) {
			return;
		}
		let r;
		try {
			r = await call('readall', {}, true);
		} catch (e) {
			fail(e);
			return;
		}
		(r.conversations || []).forEach(id => {
			const entry = summaryEntry(id);
			if (entry) {
				entry.unread = 0;
			}
			const conv = convById(id);
			if (conv) {
				conv.unread = 0;
				conv.lastRead = Math.max(conv.lastRead, conv.lastId);
			}
			removeHead(id);
			closePushNotices(id);
		});
		await refreshSummary(false).catch(() => {});
		renderHeads(false);
		renderCounts();
	}
	function renderTabs() {
		const box = ui.tabs;
		box.textContent = '';
		const list = tabList();
		// One column: a conversation opened from a list takes the whole panel (Back returns to the list); the thread of
		// the card is a tab itself, its tabs stay
		box.hidden = list.length < 2 || (ui.panel.classList.contains('dolitalk-in-conv') && !S.wide && S.tab !== 'card');
		list.forEach(tab => {
			const b = el('button', 'dolitalk-tab' + (S.tab === tab.id ? ' dolitalk-tab-on' : ''));
			b.type = 'button';
			b.setAttribute('role', 'tab');
			b.setAttribute('data-tab', tab.id);
			b.setAttribute('aria-selected', S.tab === tab.id ? 'true' : 'false');
			b.tabIndex = S.tab === tab.id ? 0 : -1;
			b.appendChild(icon(tab.icon || 'fa-circle'));
			b.appendChild(el('span', 'dolitalk-tablabel', tab.label));
			const n = typeof tab.count === 'function' ? (parseInt(tab.count(), 10) || 0) : 0;
			if (n > 0) {
				b.appendChild(el('span', 'dolitalk-count', n > 99 ? '99+' : String(n)));
			}
			box.appendChild(b);
		});
	}
	/** Tab shown when the panel opens: the card with unread messages, else the conversations with some, else the last one */
	function defaultTab() {
		const ids = tabList().map(x => x.id);
		if (S.card && S.card.unread > 0) {
			return 'card';
		}
		if (can.messaging && talksUnread() > 0) {
			return 'talks';
		}
		const last = local(store + '-tab', '');
		return ids.includes(last) ? last : ids[0];
	}
	function selectTab(id) {
		const tab = tabList().find(x => x.id === id);
		if (!tab && !isScreen(id)) {
			return;
		}
		S.tab = id;
		if (!isScreen(id)) {
			local(store + '-tab', '', id);
		}
		if (id === 'talks' || id === 'people') {
			S.listTab = id;
		}
		if (id === 'card') {
			openConv(S.card);
			return;
		}
		// Narrow panel: the list replaces the conversation; wide: both stay (not the thread of the card, which is
		// only shown on its tab)
		if (!S.wide || S.conv === S.card) {
			draftFlush();
			S.conv = null;
		}
		renderSide();
		layout();
		if (id === 'talks') {
			refreshSummary(false).catch(() => {});
		} else if (id === 'people') {
			searchColleagues(S.search);
			const field = ui.side.querySelector('.dolitalk-search');
			if (field) {
				field.focus();
			}
		}
	}
	function renderSide() {
		const side = ui.side;
		const id = S.tab === 'card' ? S.listTab : S.tab;
		side.textContent = '';
		side.setAttribute('data-side', id);
		if ((S.tab === 'card' && S.related.length) || S.tab === 'related') {
			side.setAttribute('data-side', 'related');
			renderRelated(side);
			return;
		}
		const extra = S.extraTabs.find(x => x.id === id);
		if (extra) {
			try {
				extra.render(side);
			} catch (e) {
				// the tab of another module
			}
			return;
		}
		if (id === 'settings') {
			renderSettings();
		} else if (id === 'status') {
			renderStatus();
		} else if (id === 'group') {
			renderGroup();
		} else if (id === 'groupnew') {
			renderGroupNew();
		} else if (id === 'groupsall') {
			renderGroupsAll();
		} else if (id === 'phone') {
			renderPhone();
		} else if (id === 'people') {
			const field = el('input', 'dolitalk-search');
			field.type = 'search';
			field.placeholder = t('DoliTalkSearchColleague');
			field.setAttribute('aria-label', t('DoliTalkSearchColleague'));
			field.value = S.search;
			let timer = 0;
			field.addEventListener('input', () => {
				clearTimeout(timer);
				timer = setTimeout(() => searchColleagues(field.value), 250);
			});
			side.appendChild(field);
			side.appendChild(el('div', 'dolitalk-rows'));
			renderPeople();
		} else {
			// Search in his conversations: the field stays while the list is drawn again under it
			const field = el('input', 'dolitalk-search dolitalk-talksearch');
			field.type = 'search';
			field.placeholder = t('DoliTalkSearchMessages');
			field.setAttribute('aria-label', t('DoliTalkSearchMessages'));
			field.value = S.talkSearch;
			let timer = 0;
			field.addEventListener('input', () => {
				clearTimeout(timer);
				timer = setTimeout(() => searchTalks(field.value), 300);
			});
			field.addEventListener('keyup', (e) => {
				// A brief Escape empties the search first, then closes the panel
				if (e.key === 'Escape' && S.escShort && field.value) {
					e.stopPropagation();
					field.value = '';
					searchTalks('');
				}
			});
			side.appendChild(field);
			side.appendChild(el('div', 'dolitalk-rows'));
			renderTalks();
		}
	}
	async function searchTalks(text) {
		const q = String(text || '').trim();
		S.talkSearch = q;
		if (q.length < 2) {
			S.hits = null;
			renderTalks();
			return;
		}
		try {
			const r = await call('search', { q });
			if (S.talkSearch !== q) {
				return;
			}
			Object.assign(S.people, r.people || {});
			S.hits = r.results || [];
		} catch (e) {
			fail(e);
			S.hits = [];
		}
		renderTalks();
	}
	/** Text with what was searched stressed (built node by node) */
	function marked(text, q) {
		const frag = document.createDocumentFragment();
		const low = text.toLowerCase();
		const needle = q.toLowerCase();
		let at = 0;
		let i;
		while (needle && (i = low.indexOf(needle, at)) >= 0) {
			frag.appendChild(document.createTextNode(text.slice(at, i)));
			frag.appendChild(el('mark', 'dolitalk-mark', text.slice(i, i + needle.length)));
			at = i + needle.length;
		}
		frag.appendChild(document.createTextNode(text.slice(at)));
		return frag;
	}
	function renderHits(box) {
		if (!S.hits) {
			box.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkSearching')));
			return;
		}
		if (!S.hits.length) {
			box.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoResult', S.talkSearch)));
			return;
		}
		S.hits.forEach((h, i) => {
			const b = rowButton('dolitalk-hit', { 'data-hit': String(i) });
			b.appendChild(h.type === 'direct' ? photoWithDot(person(h.with).photo, h.with) : groupPhoto(h.type === 'object' ? 'fa-file-alt' : 'fa-users'));
			const mid = el('span', 'dolitalk-rowmain');
			const top = el('span', 'dolitalk-rowtop');
			top.appendChild(el('span', 'dolitalk-rowname', h.type === 'direct' ? person(h.with).name : h.label));
			top.appendChild(el('span', 'dolitalk-rowtime opacitymedium', short(h.at)));
			mid.appendChild(top);
			const txt = el('span', 'dolitalk-hittext');
			txt.appendChild(document.createTextNode((h.u === me ? t('DoliTalkYou') : person(h.u).name.split(' ')[0]) + ' : '));
			// Found by the name of a file sent with the message
			const hitText = h.file && !plainText(h.text).toLowerCase().includes(S.talkSearch.toLowerCase()) ? h.file : plainText(h.text);
			txt.appendChild(marked(hitText, S.talkSearch));
			mid.appendChild(txt);
			b.appendChild(mid);
			box.appendChild(b);
		});
	}
	/** A result: its conversation opened on the message (the thread of a card: its card) */
	async function openHit(h) {
		if (h.type === 'object') {
			if (S.card && S.card.id === h.c) {
				await toggle(true);
				selectTab('card');
			} else if (h.url && FULL) {
				window.open(h.url + '#dolitalk', '_blank', 'noopener');
			} else if (h.url) {
				window.location.href = h.url + '#dolitalk';
			}
			return;
		}
		const conv = convFor(h.c, 0);
		await openConv(conv);
		// Older messages loaded until the one found is there
		let pages = 0;
		while (S.conv === conv && !conv.messages.has(h.m) && conv.more && pages < 20) {
			await loadOlder(conv).catch(() => {});
			pages++;
		}
		if (S.conv === conv) {
			renderMessages(false);
			showMessage(h.m);
		}
	}
	function rowButton(cls, attrs) {
		const b = el('button', 'dolitalk-row ' + cls);
		b.type = 'button';
		Object.keys(attrs).forEach(k => b.setAttribute(k, attrs[k]));
		return b;
	}
	function renderTalks() {
		const box = ui.side.querySelector('.dolitalk-rows');
		if (!box || (S.tab !== 'talks' && !(S.tab === 'card' && S.listTab === 'talks'))) {
			return;
		}
		box.textContent = '';
		if (S.talkSearch.length >= 2) {
			renderHits(box);
			return;
		}
		// Groups: make one, or see all of them (right « Manage all the groups »)
		if (can.groupsCreate || can.groupsManage) {
			const bar = el('div', 'dolitalk-talksbar');
			if (can.groupsCreate) {
				const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
				b.type = 'button';
				b.setAttribute('data-side-act', 'groupnew');
				b.appendChild(icon('fa-plus'));
				b.appendChild(el('span', '', t('DoliTalkNewGroup')));
				bar.appendChild(b);
			}
			if (can.groupsManage) {
				const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
				b.type = 'button';
				b.setAttribute('data-side-act', 'groupsall');
				b.appendChild(icon('fa-users-cog'));
				b.appendChild(el('span', '', t('DoliTalkAllGroups')));
				bar.appendChild(b);
			}
			box.appendChild(bar);
		}
		const active = S.summary.filter(c => !c.archived && !c.left);
		const old = S.summary.filter(c => c.archived || c.left);
		if (S.summaryLoaded && !active.length && !old.length) {
			box.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoTalks')));
			return;
		}
		// Unread first, then the most recent
		const byDate = (a, b) => (b.last.at - a.last.at) || (b.id - a.id);
		active.slice().sort((a, b) => ((b.unread > 0) - (a.unread > 0)) || byDate(a, b)).forEach(c => box.appendChild(talkRow(c)));
		// Archived groups and the ones he left: read only or to join again, folded at the bottom
		if (old.length) {
			const more = el('details', 'dolitalk-oldtalks');
			more.open = S.oldTalksOpen;
			more.addEventListener('toggle', () => {
				S.oldTalksOpen = more.open;
			});
			more.appendChild(el('summary', 'opacitymedium', t('DoliTalkOldTalks', old.length)));
			old.slice().sort(byDate).forEach(c => more.appendChild(talkRow(c)));
			box.appendChild(more);
		}
	}
	/**
	 * Open a conversation of the list. The thread of a card is read on its card (where its key is given): the card is
	 * opened, with the panel on it (#dolitalk), unless it is the card of this page.
	 */
	function openEntry(id) {
		const c = summaryEntry(id);
		if (c && c.type === 'object') {
			if (S.card && S.card.id === id) {
				toggle(true).then(() => selectTab('card'));
			} else if (c.url && FULL) {
				window.open(c.url + '#dolitalk', '_blank', 'noopener');
			} else if (c.url) {
				window.location.href = c.url + '#dolitalk';
			}
			return;
		}
		openConv(convFor(id, 0));
	}
	/** Round picture of a group */
	function groupPhoto(ic) {
		const ph = el('span', 'dolitalk-photo dolitalk-photo-icon');
		ph.appendChild(icon(ic || 'fa-users'));
		return ph;
	}
	/** A row of the list « Conversations » */
	function talkRow(c) {
		const who = person(c.with);
		// A group left: its screen (« Join »), never its messages
		const attrs = c.left ? { 'data-group': String(c.id) } : { 'data-conv': String(c.id) };
		const b = rowButton((c.unread > 0 ? ' dolitalk-unread' : '') + (S.conv && S.conv.id === c.id ? ' dolitalk-row-on' : '') + (c.gone || c.left ? ' dolitalk-row-gone' : ''), attrs);
		b.appendChild(c.type === 'direct' ? photoWithDot(who.photo, c.with) : groupPhoto(c.type === 'object' ? 'fa-file-alt' : 'fa-users'));
		const mid = el('span', 'dolitalk-rowmain');
		const top = el('span', 'dolitalk-rowtop');
		top.appendChild(el('span', 'dolitalk-rowname', c.type !== 'direct' ? c.label : who.name));
		top.appendChild(el('span', 'dolitalk-rowtime opacitymedium', short(c.last.at)));
		const preview = el('span', 'dolitalk-rowtext opacitymedium');
		const draft = !c.left && !c.gone && !c.archived ? draftOfEntry(c) : null;
		if (draft) {
			// What he began to write, before the last message (as WhatsApp)
			preview.classList.remove('opacitymedium');
			preview.classList.add('dolitalk-rowdraft');
			preview.appendChild(el('span', 'dolitalk-draftlabel', t('DoliTalkDraft') + ' : '));
			preview.appendChild(document.createTextNode(plainText(draft.t).replace(/\s+/g, ' ')));
		} else if (c.left) {
			preview.textContent = t('DoliTalkGroupLeftShort');
		} else if (!c.last.id) {
			preview.textContent = t('DoliTalkGroupNoMessage');
		} else if (c.last.deleted) {
			preview.textContent = t('DoliTalkRemoved');
		} else {
			const author = c.last.u === me ? t('DoliTalkYou') : (c.type !== 'direct' ? person(c.last.u).name.split(' ')[0] : '');
			const what = c.last.call ? '\u{1F4DE} ' + t('DoliTalkCallShort') : (c.last.text ? plainText(c.last.text) : (c.last.files ? '\u{1F4CE} ' + t('DoliTalkFilesCount', c.last.files) : ''));
			preview.textContent = (author ? author + ' : ' : '') + what;
		}
		mid.appendChild(top);
		mid.appendChild(preview);
		b.appendChild(mid);
		if (c.archived) {
			b.appendChild(el('span', 'dolitalk-tag', t('DoliTalkArchived')));
		}
		if (c.muted) {
			const mu = icon('fa-bell-slash');
			mu.classList.add('opacitymedium');
			mu.title = t('DoliTalkMuted');
			b.appendChild(mu);
		}
		if (c.unread > 0) {
			b.appendChild(el('span', 'dolitalk-count' + (c.muted ? ' dolitalk-count-muted' : ''), c.unread > 99 ? '99+' : String(c.unread)));
		}
		return b;
	}
	async function searchColleagues(text) {
		S.search = String(text || '').trim();
		try {
			const r = await call('colleagues', { search: S.search });
			S.colleagues = r.colleagues || [];
			takePresence(r.presence);
			S.colleagues.forEach(c => {
				S.people[c.id] = { name: c.name, photo: c.photo };
			});
			renderPeople();
		} catch (e) {
			fail(e);
		}
	}
	function renderPeople() {
		const box = ui.side.querySelector('.dolitalk-rows');
		if (!box || S.tab !== 'people') {
			return;
		}
		box.textContent = '';
		if (!S.colleagues.length) {
			box.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkNoColleague')));
			return;
		}
		S.colleagues.forEach(c => {
			const b = rowButton('', { 'data-with': String(c.id), 'data-conv': String(c.conversation || 0) });
			b.appendChild(photoWithDot(c.photo, c.id));
			const mid = el('span', 'dolitalk-rowmain');
			mid.appendChild(el('span', 'dolitalk-rowname', c.name));
			const st = presenceOf(c.id);
			const sub = [st && st.s !== 'online' && st.s !== 'offline' ? statusText(st) : (st && st.m ? st.m : ''), c.job].filter(Boolean).join(' · ');
			if (sub) {
				mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', sub));
			}
			b.appendChild(mid);
			box.appendChild(b);
		});
	}
	function onSideClick(e) {
		const act = e.target.closest('[data-side-act]');
		if (act) {
			selectTab(act.getAttribute('data-side-act'));
			return;
		}
		const b = e.target.closest('.dolitalk-row');
		if (!b) {
			return;
		}
		if (b.hasAttribute('data-related')) {
			const r = b.getAttribute('data-related');
			const conv = r === 'card' ? S.card : convById(parseInt(r, 10) || 0);
			if (conv) {
				openConv(conv);
			}
			return;
		}
		if (b.hasAttribute('data-hit')) {
			const h = (S.hits || [])[parseInt(b.getAttribute('data-hit'), 10)];
			if (h) {
				openHit(h);
			}
			return;
		}
		const g = parseInt(b.getAttribute('data-group'), 10) || 0;
		if (g) {
			openGroup(g, S.tab === 'groupsall' ? 'groupsall' : 'talks');
			return;
		}
		const c = parseInt(b.getAttribute('data-conv'), 10) || 0;
		const w = parseInt(b.getAttribute('data-with'), 10) || 0;
		if (c) {
			openEntry(c);
		} else {
			openConv(convFor(0, w));
		}
	}

	// ---------- Settings of the user ----------

	function renderSettings() {
		const side = ui.side;
		const p = S.prefs.sounds;
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkSounds')));
		const on = el('label', 'dolitalk-setrow');
		const box = el('input');
		box.type = 'checkbox';
		box.checked = !!p.on;
		on.appendChild(box);
		on.appendChild(el('span', '', t('DoliTalkSoundsOn')));
		side.appendChild(on);
		const sliders = [];
		[['direct', 'DoliTalkSoundDirect'], ['group', 'DoliTalkSoundGroup'], ['mention', 'DoliTalkSoundMention']].concat(CALLS ? [['call', 'DoliTalkSoundCall']] : []).forEach(([sound, key]) => {
			const row = el('div', 'dolitalk-setrow');
			const id = 'dolitalk-vol-' + sound;
			const label = el('label', 'dolitalk-setlabel', t(key));
			label.htmlFor = id;
			const range = el('input', 'dolitalk-range');
			range.type = 'range';
			range.id = id;
			range.min = '0';
			range.max = '100';
			range.step = '5';
			range.value = String(p[sound]);
			range.disabled = !p.on;
			const listen = iconButton('dolitalk-listen', 'fa-play', t('DoliTalkListen'));
			listen.disabled = !p.on;
			listen.addEventListener('click', () => play(sound, (parseInt(range.value, 10) || 0) / 100));
			range.addEventListener('change', () => {
				p[sound] = parseInt(range.value, 10) || 0;
				saveSounds();
				play(sound, p[sound] / 100);
			});
			row.appendChild(label);
			row.appendChild(range);
			row.appendChild(listen);
			side.appendChild(row);
			sliders.push(range, listen);
		});
		box.addEventListener('change', () => {
			p.on = box.checked ? 1 : 0;
			sliders.forEach(s => {
				s.disabled = !p.on;
			});
			saveSounds();
		});
		// Notifications of the browser: off until the user asks for them (the browser asks him too)
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkNotifications')));
		renderPushSettings(side);
		if (!('Notification' in window)) {
			side.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkNotificationsUnsupported')));
		} else {
			const nrow = el('label', 'dolitalk-setrow');
			const nbox = el('input');
			nbox.type = 'checkbox';
			nbox.checked = !!p.notify && Notification.permission === 'granted';
			nrow.appendChild(nbox);
			nrow.appendChild(el('span', '', t('DoliTalkNotificationsOn')));
			side.appendChild(nrow);
			const nhelp = el('p', 'dolitalk-sethelp opacitymedium', t(Notification.permission === 'denied' ? 'DoliTalkNotificationsDenied' : 'DoliTalkNotificationsHelp'));
			side.appendChild(nhelp);
			nbox.addEventListener('change', async () => {
				if (nbox.checked && Notification.permission !== 'granted') {
					const answer = await Notification.requestPermission().catch(() => 'denied');
					if (answer !== 'granted') {
						nbox.checked = false;
						nhelp.textContent = t('DoliTalkNotificationsDenied');
					}
				}
				p.notify = nbox.checked ? 1 : 0;
				saveSounds();
			});
		}
		renderPreviewSettings(side);
		renderEmojiSettings(side);
		renderAppSettings(side);
		renderInboxSettings(side);
		// His trusted devices (lot RT6b): filled when the server answers
		if (can.messaging) {
			side.appendChild(el('div', 'dolitalk-devices'));
			renderDevices();
		}
		if (FULL) {
			return;
		}
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkBubble')));
		const acts = el('div', 'dolitalk-setacts');
		const place = currentPlace();
		const buttons = [];
		if (can.move) {
			buttons.push(['move', 'DoliTalkMove']);
		}
		buttons.push(currentPlace().fold ? ['unfold', 'DoliTalkUnfold'] : ['fold', 'DoliTalkFold']);
		if (S.prefs.bubble && can.move && !samePlace(place, S.place)) {
			buttons.push(['reset', 'DoliTalkResetPlace']);
		}
		const icons = { move: 'fa-arrows-alt', fold: 'fa-compress', unfold: 'fa-expand', reset: 'fa-undo' };
		buttons.forEach(([act, key]) => {
			const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
			b.type = 'button';
			b.appendChild(icon(icons[act]));
			b.appendChild(el('span', '', t(key)));
			b.addEventListener('click', () => menuAction(act));
			acts.appendChild(b);
		});
		side.appendChild(acts);
		side.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkBubbleHelp')));
	}
	function saveSounds() {
		call('prefs', { name: 'sounds', value: JSON.stringify(S.prefs.sounds) }, true).catch(fail);
	}

	// ---------- Panel ----------

	function layout() {
		if (!ui) {
			return;
		}
		const small = window.innerWidth <= SMALL;
		const inConv = !!S.conv && !isScreen(S.tab) && !S.extraTabs.some(x => x.id === S.tab);
		// Two columns (list and conversation) as soon as the panel is wide enough: S.wide follows its size
		S.wide = twoColumns();
		// The thread of the card is a tab of its own: one column, unless threads of linked objects are listed beside it
		const wide = S.wide && (S.tab !== 'card' || S.related.length > 0);
		ui.panel.classList.toggle('dolitalk-wide', wide);
		ui.panel.classList.toggle('dolitalk-in-conv', inConv);
		ui.view.hidden = !inConv && !wide;
		ui.side.hidden = inConv && !wide && !isScreen(S.tab);
		if (wide && !S.conv) {
			ui.view.hidden = true;
		}
		ui.pick.hidden = !(wide && ui.view.hidden);
		// Details beside the conversation, when the panel fills its place and is wide enough
		const infoFits = FULL && wide && !ui.view.hidden && !!S.conv && S.tab !== 'card' && sizeOf().w >= INFO_MIN;
		ui.infoBtn.hidden = !infoFits;
		ui.infoBtn.setAttribute('aria-pressed', infoFits && !S.infoOff ? 'true' : 'false');
		ui.info.hidden = !infoFits || !!S.infoOff;
		scheduleInfo();
		ui.wide.hidden = small;
		const wb = ui.wide.querySelector('.fas');
		if (wb) {
			wb.className = 'fas ' + (S.big ? 'fa-compress-alt' : 'fa-expand-alt');
		}
		ui.wide.title = t(S.big ? 'DoliTalkNarrow' : 'DoliTalkWide');
		ui.wide.setAttribute('aria-label', ui.wide.title);
		renderTabs();
		renderHeader();
		placePanel();
	}
	function renderHeader() {
		if (!ui) {
			return;
		}
		const conv = S.conv;
		const inConv = !!conv && ui.panel.classList.contains('dolitalk-in-conv');
		// Back: from a conversation to its list (narrow panel), from the screens of the groups to where they came from
		const groupScreen = S.tab === 'group' || S.tab === 'groupnew' || S.tab === 'groupsall' || S.tab === 'phone' || S.tab === 'related';
		ui.back.hidden = groupScreen ? false : (!inConv || S.wide || S.tab === 'card');
		ui.title.textContent = inConv ? titleOf(conv) : screenTitle();
		renderRelatedBar();
		// Status of the colleague of a direct conversation under his name; a group says it is one (archived or not)
		const st = inConv && conv.kind === 'direct' ? presenceOf(conv.with) : null;
		let sub = st ? statusText(st) : (inConv && conv.kind === 'object' && conv.label ? t('DoliTalkThread') : '');
		if (inConv && conv.kind === 'group') {
			sub = t('DoliTalkGroup') + (conv.archived ? ' · ' + t('DoliTalkArchived') : '');
		}
		ui.subtitle.hidden = !sub;
		ui.subtitle.textContent = sub;
		ui.head.classList.toggle('dolitalk-head-conv', inConv);
		// In a conversation the header is about the other one: his portrait and his dot, not the status of the user
		ui.headAvatar.textContent = '';
		ui.headAvatar.hidden = !inConv;
		if (inConv) {
			if (conv.kind === 'direct') {
				ui.headAvatar.appendChild(photoWithDot(person(conv.with).photo, conv.with));
			} else {
				// A card: a square with the icon of its kind, like its head beside the bubble; people stay round
				const ph = el('span', 'dolitalk-photo dolitalk-photo-icon' + (conv.kind === 'object' ? ' dolitalk-photo-doc' : ''));
				ph.appendChild(icon(conv.kind === 'object' ? objectIcon(conv.element) : 'fa-users'));
				ui.headAvatar.appendChild(ph);
			}
		}
		ui.statusBtn.hidden = inConv;
		ui.findBtn.hidden = !(can.messaging && inConv && conv.id > 0);
		scheduleInfo();
		ui.members.hidden = !(inConv && conv.kind === 'group' && conv.id > 0);
		const callable = CALLS && inConv && (conv.kind === 'direct' || conv.kind === 'group') && conv.id > 0 && !conv.archived && !conv.gone;
		ui.callAudio.hidden = !callable;
		ui.callVideo.hidden = !callable;
		// The field says who will receive what is typed
		ui.input.placeholder = inConv ? (conv.kind === 'object' ? t('DoliTalkWriteOn', titleOf(conv)) : t('DoliTalkWriteTo', titleOf(conv))) : t('DoliTalkWrite');
		ui.input.setAttribute('aria-label', ui.input.placeholder);
		const canMute = inConv && conv.kind !== 'object' && conv.id > 0;
		// Thread of a card: the same bell follows it (list « Conversations ») or not
		const canFollow = inConv && conv.kind === 'object' && can.messaging;
		ui.mute.hidden = !canMute && !canFollow;
		if (canFollow) {
			const ic = ui.mute.querySelector('.fas');
			ic.className = 'fas ' + (conv.following ? 'fa-bell' : 'fa-bell-slash');
			ui.mute.title = t(conv.following ? 'DoliTalkUnfollow' : 'DoliTalkFollow');
			ui.mute.setAttribute('aria-label', ui.mute.title);
			ui.mute.setAttribute('aria-pressed', conv.following ? 'true' : 'false');
		} else if (canMute) {
			const ic = ui.mute.querySelector('.fas');
			ic.className = 'fas ' + (conv.muted ? 'fa-bell-slash' : 'fa-bell');
			ui.mute.title = t(conv.muted ? 'DoliTalkUnmute' : 'DoliTalkMute');
			ui.mute.setAttribute('aria-label', ui.mute.title);
			ui.mute.setAttribute('aria-pressed', conv.muted ? 'true' : 'false');
		}
	}
	/** The panel opens on the side where there is room, or where the user put it */
	function placePanel() {
		if (!ui || !S.open || window.innerWidth <= SMALL || FULL) {
			ui && ['top', 'bottom', 'left', 'right', 'maxHeight', 'maxWidth', 'position', 'width', 'height'].forEach(k => {
				ui.panel.style[k] = '';
			});
			ui && ui.panel.classList.remove('dolitalk-detached');
			return;
		}
		if ((S.panelDrag && S.panelDrag.moved) || S.resizing) {
			return;
		}
		applySize();
		if (detached()) {
			placeDetached(S.prefs.panel);
			showGrips(['n', 's', 'e', 'w', 'ne', 'nw', 'se', 'sw']);
			return;
		}
		ui.panel.classList.remove('dolitalk-detached');
		ui.panel.style.position = '';
		const r = ui.button.getBoundingClientRect();
		const above = r.top - topLimit() - 10;
		const below = window.innerHeight - r.bottom - 10;
		const up = above >= below;
		Object.assign(ui.panel.style, {
			bottom: up ? (SIZE + 10) + 'px' : 'auto',
			top: up ? 'auto' : (SIZE + 10) + 'px',
			maxHeight: Math.max(240, (up ? above : below) - 10) + 'px',
		});
		const width = ui.panel.offsetWidth || PANEL.w;
		const toRight = r.left + width <= window.innerWidth - 8;
		ui.panel.style.left = toRight ? '0' : 'auto';
		ui.panel.style.right = toRight ? 'auto' : '0';
		// Beside the bubble, the panel grows on its free sides only
		const v = up ? 'n' : 's';
		const h = toRight ? 'e' : 'w';
		showGrips([v, h, v + h]);
	}

	// ---------- Search in the open conversation (0.20.0) ----------

	function openFind() {
		if (!S.conv || !S.conv.id) {
			return;
		}
		S.find = { conv: S.conv, q: '', hits: [], i: -1, busy: false };
		ui.find.hidden = false;
		ui.findBtn.setAttribute('aria-pressed', 'true');
		ui.findInput.value = '';
		paintFindCount();
		ui.findInput.focus();
	}
	function closeFind(keepFocus) {
		if (!S.find) {
			return;
		}
		clearTimeout(S.timers.find);
		S.find = null;
		ui.find.hidden = true;
		ui.findBtn.setAttribute('aria-pressed', 'false');
		paintFind();
		scheduleInfo();
		if (!keepFocus) {
			ui.input.focus();
		}
	}
	async function runFind() {
		const f = S.find;
		if (!f) {
			return;
		}
		const q = ui.findInput.value.trim();
		f.q = q;
		f.hits = [];
		f.i = -1;
		if (q.length < 2) {
			paintFindCount();
			paintFind();
			scheduleInfo();
			return;
		}
		f.busy = true;
		paintFindCount();
		try {
			const r = await call('search', { q, c: f.conv.id });
			if (S.find !== f || f.q !== q) {
				return;
			}
			Object.assign(S.people, r.people || {});
			f.hits = r.results || [];
		} catch (e) {
			if (S.find === f) {
				fail(e);
			}
		}
		f.busy = false;
		if (S.find !== f) {
			return;
		}
		scheduleInfo();
		if (f.hits.length) {
			goFind(0);
		} else {
			paintFindCount();
			paintFind();
		}
	}
	/** 1: the next older occurrence, -1: the newer one (round) */
	function stepFind(dir) {
		const f = S.find;
		if (f && f.hits.length) {
			goFind((f.i + dir + f.hits.length) % f.hits.length);
		}
	}
	/** An occurrence: older messages loaded until it is there (as a result of the search of all), shown in the middle */
	async function goFind(i) {
		const f = S.find;
		const conv = f.conv;
		f.i = i;
		paintFindCount();
		scheduleInfo();
		await jumpTo(conv, f.hits[i].m, () => S.find === f && f.i === i);
	}
	/** A message of the open conversation: older messages loaded until it is there, shown in the middle */
	async function jumpTo(conv, mid, still) {
		let pages = 0;
		while (S.conv === conv && (!still || still()) && !conv.messages.has(mid) && conv.more && pages < 20) {
			await loadOlder(conv).catch(() => {});
			pages++;
		}
		if (S.conv !== conv || (still && !still())) {
			return;
		}
		renderMessages(false);
		showMessage(mid);
	}
	function paintFindCount() {
		const f = S.find;
		if (!f) {
			return;
		}
		ui.findCount.textContent = f.busy ? t('DoliTalkSearching') : (f.q.length < 2 ? '' : (f.hits.length ? (f.i + 1) + ' / ' + f.hits.length : t('DoliTalkFindNone')));
		ui.findOlder.disabled = !f.hits.length;
		ui.findNewer.disabled = !f.hits.length;
	}
	/**
	 * Occurrences stressed in the messages drawn: the words by the highlights of CSS (the messages stay as they are),
	 * the message of the current one framed
	 */
	function paintFind() {
		if (!ui) {
			return;
		}
		ui.list.querySelectorAll('.dolitalk-findhit').forEach(r => r.classList.remove('dolitalk-findhit', 'dolitalk-findcur'));
		const hl = !!(window.CSS && CSS.highlights && typeof Highlight === 'function');
		if (hl) {
			CSS.highlights.delete('dolitalk-find');
		}
		const f = S.find;
		if (!f || f.q.length < 2 || !f.hits.length || S.conv !== f.conv) {
			return;
		}
		const cur = f.hits[f.i] ? f.hits[f.i].m : 0;
		const ids = new Set(f.hits.map(h => h.m));
		const needle = f.q.toLowerCase();
		const ranges = [];
		ui.list.querySelectorAll('.dolitalk-msg[data-id]').forEach(row => {
			const id = parseInt(row.getAttribute('data-id'), 10);
			if (!ids.has(id)) {
				return;
			}
			row.classList.add('dolitalk-findhit');
			row.classList.toggle('dolitalk-findcur', id === cur);
			if (!hl) {
				return;
			}
			const walker = document.createTreeWalker(row, NodeFilter.SHOW_TEXT);
			let n;
			while ((n = walker.nextNode())) {
				const low = n.nodeValue.toLowerCase();
				let at = 0;
				let k;
				while ((k = low.indexOf(needle, at)) >= 0) {
					const r = new Range();
					r.setStart(n, k);
					r.setEnd(n, k + needle.length);
					ranges.push(r);
					at = k + needle.length;
				}
			}
		});
		if (hl && ranges.length) {
			CSS.highlights.set('dolitalk-find', new Highlight(...ranges));
		}
	}
	/** The occurrences listed at the top of the details (when shown): who, when, the extract; a click goes there */
	function renderFindHits(box) {
		const f = S.find;
		if (!f || f.q.length < 2 || S.conv !== f.conv) {
			return;
		}
		const sec = el('section', 'dolitalk-infosec dolitalk-infofind');
		sec.appendChild(el('h4', 'dolitalk-infotitle', t('DoliTalkFindResults', f.hits.length)));
		if (!f.hits.length && !f.busy) {
			sec.appendChild(el('p', 'dolitalk-infoempty opacitymedium', t('DoliTalkFindNone')));
		}
		f.hits.forEach((h, i) => {
			const b = el('button', 'dolitalk-infohit' + (i === f.i ? ' dolitalk-infohit-cur' : ''));
			b.type = 'button';
			if (i === f.i) {
				b.setAttribute('aria-current', 'true');
			}
			const top = el('span', 'dolitalk-infohit-top');
			top.appendChild(el('span', 'dolitalk-infohit-who', h.u === me ? t('DoliTalkYou') : person(h.u).name));
			top.appendChild(el('span', 'dolitalk-infohit-at opacitymedium', short(h.at)));
			b.appendChild(top);
			const txt = el('span', 'dolitalk-infohit-text');
			const plain = plainText(h.text);
			txt.appendChild(marked(h.file && !plain.toLowerCase().includes(f.q.toLowerCase()) ? h.file : plain, f.q));
			b.appendChild(txt);
			b.addEventListener('click', () => goFind(i));
			sec.appendChild(b);
		});
		box.appendChild(sec);
	}

	// ---------- Details of the conversation: third column (0.19.0) ----------

	function scheduleInfo() {
		if (!ui || ui.info.hidden || S.infoQueued) {
			return;
		}
		S.infoQueued = true;
		requestAnimationFrame(() => {
			S.infoQueued = false;
			renderInfo();
		});
	}
	/** Job, mail and card of a colleague (action=profile), asked once; null until the server answered */
	function profileOf(id) {
		S.profiles = S.profiles || {};
		if (!(id in S.profiles)) {
			S.profiles[id] = null;
			call('profile', { u: id }).then((r) => {
				S.profiles[id] = r;
				scheduleInfo();
			}).catch(() => {
				S.profiles[id] = {};
			});
		}
		return S.profiles[id];
	}
	function infoButton(ic, label, run) {
		const b = el('button', 'dolitalk-infoact');
		b.type = 'button';
		b.appendChild(icon(ic));
		b.appendChild(el('span', '', label));
		b.addEventListener('click', run);
		return b;
	}
	function infoLink(ic, label, href) {
		const a = el('a', 'dolitalk-infoact');
		a.href = href;
		a.target = '_blank';
		a.rel = 'noopener';
		a.appendChild(icon(ic));
		a.appendChild(el('span', '', label));
		return a;
	}
	/** Mark of the files of the messages loaded: one more or one less, the list of the server is asked again */
	function filesSig(conv) {
		let n = 0;
		conv.messages.forEach(m => {
			n += !m.deleted && m.files ? m.files.length : 0;
		});
		return conv.id + ':' + n;
	}
	/** Files of the conversation from the server (first page and total), asked when the details show it */
	function loadFiles(conv, more) {
		const cur = S.files && S.files.cid === conv.id ? S.files : null;
		const sig = filesSig(conv);
		if (cur && cur.loading) {
			return;
		}
		if (!more && cur && cur.sig === sig) {
			return;
		}
		const st = more && cur ? cur : { cid: conv.id, sig, total: 0, list: [], more: false, loading: false };
		st.loading = true;
		S.files = st;
		const before = more && st.list.length ? st.list[st.list.length - 1].id : 0;
		call('files', Object.assign(target(conv), before ? { before } : {})).then((r) => {
			Object.assign(S.people, r.people || {});
			st.total = r.total || 0;
			st.list = (before ? st.list : []).concat(r.files || []);
			st.more = !!r.more;
		}).catch(() => {}).then(() => {
			st.loading = false;
			if (!before) {
				st.sig = sig;
			}
			scheduleInfo();
		});
	}
	/** The 5 most recent files and the total: from the server, the messages loaded until it answered */
	function filesOf5(conv) {
		loadFiles(conv, false);
		const st = S.files && S.files.cid === conv.id && !S.files.loading ? S.files : null;
		if (st && st.sig === filesSig(conv)) {
			return { list: st.list.slice(0, 5), total: st.total };
		}
		const files = [];
		Array.from(conv.messages.values()).sort((a, b) => b.id - a.id).forEach(m => {
			if (!m.deleted && m.files) {
				m.files.forEach(f => files.push(Object.assign({ m: m.id }, f)));
			}
		});
		return { list: files.slice(0, 5), total: st ? st.total : files.length };
	}
	/** A file of the details: opened in the viewer; its message in the conversation by the small button */
	function infoFile(conv, f, list, i) {
		const row = el('div', 'dolitalk-infofilerow');
		const a = el('a', 'dolitalk-infofile');
		a.href = fileUrl(conv, f, false);
		a.title = f.name;
		a.appendChild(icon(fileIcon(f)));
		a.appendChild(el('span', 'dolitalk-infofile-name', f.name));
		a.appendChild(el('span', 'dolitalk-infofile-size', sizeText(f.size)));
		a.addEventListener('click', (e) => {
			if (e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey) {
				e.preventDefault();
				openFile(conv, list, i);
			}
		});
		row.appendChild(a);
		if (f.m) {
			const go = iconButton('dolitalk-infofile-go', 'fa-comment-dots', t('DoliTalkFileShowMessage'));
			go.addEventListener('click', () => jumpTo(conv, f.m));
			row.appendChild(go);
		}
		return row;
	}
	/** All the files of the conversation, in the place of the details, by page */
	function renderAllFiles(box, conv) {
		loadFiles(conv, false);
		const st = S.files && S.files.cid === conv.id ? S.files : null;
		const back = el('button', 'dolitalk-infoback');
		back.type = 'button';
		back.appendChild(icon('fa-arrow-left'));
		back.appendChild(el('span', '', t('DoliTalkDetails')));
		back.addEventListener('click', () => {
			S.filesAll = 0;
			renderInfo();
		});
		box.appendChild(back);
		const sec = el('section', 'dolitalk-infosec dolitalk-infoallfiles');
		sec.appendChild(el('h4', 'dolitalk-infotitle', t('DoliTalkFilesTitle', st ? st.total : '')));
		if (!st || (st.loading && !st.list.length)) {
			sec.appendChild(el('p', 'dolitalk-infoempty opacitymedium', t('DoliTalkSearching')));
		}
		(st ? st.list : []).forEach((f, i) => {
			const item = infoFile(conv, f, st.list, i);
			const who = el('span', 'dolitalk-infofile-meta opacitymedium', (f.u === me ? t('DoliTalkYou') : person(f.u).name) + ' · ' + short(f.at));
			item.querySelector('.dolitalk-infofile').appendChild(who);
			sec.appendChild(item);
		});
		if (st && st.more) {
			const more = el('button', 'dolitalk-infoall', t('DoliTalkFilesMore'));
			more.type = 'button';
			more.disabled = st.loading;
			more.addEventListener('click', () => {
				loadFiles(conv, true);
				renderInfo();
			});
			sec.appendChild(more);
		}
		box.appendChild(sec);
	}
	/** Who (portrait, job, status, mail, card), the cards named in the messages loaded, the files sent there */
	function renderInfo() {
		const box = ui.info;
		const conv = S.conv;
		box.textContent = '';
		if (!conv || box.hidden) {
			return;
		}
		if (S.filesAll && S.filesAll === conv.id) {
			renderAllFiles(box, conv);
			return;
		}
		S.filesAll = 0;
		renderFindHits(box);
		const card = el('div', 'dolitalk-infocard');
		const acts = el('div', 'dolitalk-infoacts');
		if (conv.kind === 'direct') {
			const ph = photoWithDot(person(conv.with).photo, conv.with);
			ph.classList.add('dolitalk-intro-photo');
			card.appendChild(ph);
			card.appendChild(el('strong', 'dolitalk-infoname', titleOf(conv)));
			const p = profileOf(conv.with);
			if (p && p.job) {
				card.appendChild(el('span', 'dolitalk-infosub', p.job));
			}
			const st = presenceOf(conv.with);
			if (st) {
				card.appendChild(el('span', 'dolitalk-infosub', statusText(st)));
			}
			// In Inbox: a mail to him, written there
			const I = EMBED ? Dolibarr.tools.inbox : null;
			if (p && p.email && I && typeof I.compose === 'function') {
				acts.appendChild(infoButton('fa-envelope', t('DoliTalkWriteMail'), () => I.compose({ to: p.email })));
			}
			if (p && p.card) {
				acts.appendChild(infoLink('fa-id-card', t('DoliTalkUserCard'), p.card));
			}
		} else {
			const ph = el('span', 'dolitalk-photo dolitalk-photo-icon dolitalk-intro-photo' + (conv.kind === 'object' ? ' dolitalk-photo-doc' : ''));
			ph.appendChild(icon(conv.kind === 'object' ? objectIcon(conv.element) : 'fa-users'));
			card.appendChild(ph);
			card.appendChild(el('strong', 'dolitalk-infoname', titleOf(conv)));
			card.appendChild(el('span', 'dolitalk-infosub', t(conv.kind === 'object' ? 'DoliTalkThread' : 'DoliTalkGroup')));
			if (conv.kind === 'group' && conv.id) {
				acts.appendChild(infoButton('fa-users', t('DoliTalkGroupInfo'), () => openGroup(conv.id, 'conv')));
			}
			const entry = conv.id ? summaryEntry(conv.id) : null;
			if (conv.kind === 'object' && entry && entry.url) {
				acts.appendChild(infoLink('fa-external-link-alt', t('DoliTalkOpenCard'), entry.url));
			}
		}
		if (acts.childNodes.length) {
			card.appendChild(acts);
		}
		box.appendChild(card);
		// Cards named (#reference) that the reader may open
		const refs = Object.keys(conv.refs || {}).filter(k => conv.refs[k] && conv.refs[k].url);
		if (refs.length) {
			const sec = el('section', 'dolitalk-infosec');
			sec.appendChild(el('h4', 'dolitalk-infotitle', t('DoliTalkInfoRefs')));
			refs.forEach(k => {
				const a = el('a', 'dolitalk-inforef', '#' + k);
				a.href = conv.refs[k].url;
				a.target = '_blank';
				a.rel = 'noopener';
				sec.appendChild(a);
			});
			box.appendChild(sec);
		}
		// The files, the most recent first: 5 here, all of them behind the link
		const files = filesOf5(conv);
		const shown = files.list;
		if (shown.length) {
			const sec = el('section', 'dolitalk-infosec');
			sec.appendChild(el('h4', 'dolitalk-infotitle', t('DoliTalkInfoFiles')));
			shown.forEach((f, i) => sec.appendChild(infoFile(conv, f, shown, i)));
			if (files.total > shown.length) {
				const all = el('button', 'dolitalk-infoall', t('DoliTalkInfoAllFiles', files.total));
				all.type = 'button';
				all.addEventListener('click', () => {
					S.filesAll = conv.id;
					renderInfo();
				});
				sec.appendChild(all);
			}
			box.appendChild(sec);
		}
		if (!refs.length && !shown.length) {
			box.appendChild(el('p', 'dolitalk-infoempty opacitymedium', t('DoliTalkInfoEmpty')));
		}
	}

	// ---------- Size of the panel: grips on its edges, two columns when wide enough ----------

	function detached() {
		return !!(S.prefs.panel && S.prefs.panel.v);
	}
	/** Size wanted (his size, or the large one of « Enlarge »), kept inside the window */
	function sizeOf() {
		if (APP) {
			return { w: window.innerWidth, h: window.innerHeight };
		}
		if (EMBED) {
			// The space of Inbox
			return { w: ui.root.clientWidth || window.innerWidth, h: ui.root.clientHeight || window.innerHeight };
		}
		const pl = S.prefs.panel || {};
		const w = S.big ? PANEL.bigW : (pl.width || PANEL.w);
		const h = S.big ? PANEL.bigH : (pl.height || PANEL.h);
		return {
			w: Math.max(PANEL.minW, Math.min(w, window.innerWidth - 16)),
			h: Math.max(PANEL.minH, Math.min(h, window.innerHeight - topLimit() - 16)),
		};
	}
	function twoColumns() {
		return window.innerWidth > SMALL && sizeOf().w >= PANEL.two;
	}
	function applySize() {
		const sz = sizeOf();
		Object.assign(ui.panel.style, { width: sz.w + 'px', height: sz.h + 'px', maxWidth: 'calc(100vw - 16px)' });
	}
	function showGrips(dirs) {
		ui.grips.forEach(g => {
			g.hidden = !dirs.includes(g.getAttribute('data-grip'));
		});
	}
	/** Position of the panel kept, without its size */
	function positionOf(pl) {
		return pl && pl.v ? { v: pl.v, h: pl.h, x: pl.x, y: pl.y } : {};
	}
	/** Size of the panel kept, without its position */
	function sizeOnly(pl) {
		const out = {};
		if (pl && pl.width) {
			out.width = pl.width;
		}
		if (pl && pl.height) {
			out.height = pl.height;
		}
		return out;
	}
	function bindResize() {
		ui.grips.forEach(g => {
			g.addEventListener('pointerdown', (e) => {
				if (e.button !== 0) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				g.setPointerCapture(e.pointerId);
				const r = ui.panel.getBoundingClientRect();
				S.resizing = { dir: g.getAttribute('data-grip'), x: e.clientX, y: e.clientY, r, moved: false };
				ui.panel.classList.add('dolitalk-resizing');
			});
			g.addEventListener('pointermove', (e) => {
				const d = S.resizing;
				if (!d) {
					return;
				}
				d.moved = true;
				resizeTo(d, e.clientX - d.x, e.clientY - d.y);
			});
			const end = () => {
				const d = S.resizing;
				S.resizing = null;
				ui.panel.classList.remove('dolitalk-resizing');
				if (d && d.moved) {
					keepSize();
				}
			};
			g.addEventListener('pointerup', end);
			g.addEventListener('pointercancel', end);
			// Double click on a grip: back to the default size
			g.addEventListener('dblclick', () => {
				S.big = false;
				const next = positionOf(S.prefs.panel);
				savePanel(Object.keys(next).length ? next : null);
				layout();
			});
		});
	}
	/** New box of the panel while a grip is dragged: the opposite edges stay where they are */
	function resizeTo(d, dx, dy) {
		const a = panelArea();
		let { left, top, right, bottom } = d.r;
		if (d.dir.includes('e')) {
			right = Math.min(a.right - 8, Math.max(left + PANEL.minW, right + dx));
		}
		if (d.dir.includes('w')) {
			left = Math.max(a.left + 8, Math.min(right - PANEL.minW, left + dx));
		}
		if (d.dir.includes('s')) {
			bottom = Math.min(a.bottom - 8, Math.max(top + PANEL.minH, bottom + dy));
		}
		if (d.dir.includes('n')) {
			top = Math.max(a.top, Math.min(bottom - PANEL.minH, top + dy));
		}
		S.big = false;
		const wasTwo = S.wide;
		S.prefs.panel = Object.assign({}, S.prefs.panel || {}, { width: Math.round(right - left), height: Math.round(bottom - top) });
		Object.assign(ui.panel.style, { width: (right - left) + 'px', height: (bottom - top) + 'px', maxHeight: 'none' });
		if (detached()) {
			Object.assign(ui.panel.style, { left: left + 'px', top: top + 'px' });
		}
		// Crossing the width of two columns: the layout changes at once
		if (twoColumns() !== wasTwo) {
			const keep = S.resizing;
			S.resizing = null;
			layout();
			S.resizing = keep;
			Object.assign(ui.panel.style, { width: (right - left) + 'px', height: (bottom - top) + 'px', maxHeight: 'none' });
			if (detached()) {
				Object.assign(ui.panel.style, { left: left + 'px', top: top + 'px' });
			}
		}
	}
	/** The size (and the place when detached) is kept for the user */
	function keepSize() {
		const r = ui.panel.getBoundingClientRect();
		const next = Object.assign({}, detached() ? panelPlaceFrom(r.left, r.top) : {}, { width: Math.round(r.width), height: Math.round(r.height) });
		savePanel(next);
		layout();
	}
	// ---------- Moving the open panel (§5.7 of the analysis) ----------

	/** Rectangle where the panel may be: the window, under the top menu of Dolibarr */
	function panelArea() {
		return { left: 0, top: topLimit(), right: window.innerWidth, bottom: window.innerHeight };
	}
	/** Left and top of the panel, kept whole on screen */
	function clampPanel(left, top, w, h) {
		const a = panelArea();
		return {
			left: Math.max(a.left, Math.min(left, a.right - w)),
			top: Math.max(a.top, Math.min(top, a.bottom - h)),
		};
	}
	function setPanelBox(left, top) {
		const p = ui.panel;
		const a = panelArea();
		p.classList.add('dolitalk-detached');
		p.style.maxHeight = Math.max(240, a.bottom - a.top - 2 * 8) + 'px';
		const w = p.offsetWidth || 380;
		const h = p.offsetHeight || 520;
		const c = clampPanel(left, top, w, h);
		Object.assign(p.style, { position: 'fixed', left: c.left + 'px', top: c.top + 'px', right: 'auto', bottom: 'auto' });
		return c;
	}
	/** Put the panel at the place kept: corner and distances, so it follows changes of size of the window */
	function placeDetached(pl) {
		const p = ui.panel;
		p.classList.add('dolitalk-detached');
		const sz = sizeOf();
		const w = sz.w;
		const h = sz.h;
		const left = pl.h === 'left' ? pl.x : window.innerWidth - pl.x - w;
		const top = pl.v === 'top' ? pl.y : window.innerHeight - pl.y - h;
		setPanelBox(left, top);
	}
	/** Corner and distances of the panel where it was left: near an edge it sticks with the margin, never over a bubble */
	function panelPlaceFrom(left, top) {
		const p = ui.panel;
		const w = p.offsetWidth;
		const h = p.offsetHeight;
		const a = panelArea();
		left = left - a.left < SNAP ? a.left + MARGIN : left;
		left = a.right - (left + w) < SNAP ? a.right - w - MARGIN : left;
		top = top - a.top < SNAP ? a.top : top;
		top = a.bottom - (top + h) < SNAP ? a.bottom - h - MARGIN : top;
		// Left over a floating bubble of another module: pushed above it
		obstacles(null, true).forEach(o => {
			if (o.left < left + w && o.right > left && o.top < top + h && o.bottom > top) {
				top = Math.max(a.top, o.top - GAP - h);
			}
		});
		const c = clampPanel(left, top, w, h);
		const v = c.top + h / 2 < window.innerHeight / 2 ? 'top' : 'bottom';
		const hh = c.left + w / 2 < window.innerWidth / 2 ? 'left' : 'right';
		return {
			v, h: hh,
			x: Math.round(hh === 'left' ? c.left : window.innerWidth - c.left - w),
			y: Math.round(v === 'top' ? c.top : window.innerHeight - c.top - h),
		};
	}
	/** Back beside the bubble, with its size */
	function dock() {
		const size = sizeOnly(S.prefs.panel);
		savePanel(Object.keys(size).length ? size : null);
	}
	function savePanel(value) {
		S.prefs.panel = value;
		placePanel();
		call('prefs', { name: 'panel', value: value ? JSON.stringify(value) : '' }, true).catch(fail);
	}
	function bindPanelMove() {
		const head = ui.head;
		const movable = () => S.open && window.innerWidth > SMALL && !FULL;
		head.addEventListener('pointerdown', (e) => {
			if (e.button !== 0 || e.target.closest('button') || !movable()) {
				return;
			}
			const r = ui.panel.getBoundingClientRect();
			S.panelDrag = { x: e.clientX, y: e.clientY, left: r.left, top: r.top, moved: false, id: e.pointerId };
			// Captured at once: a quick move leaves the header before the first event; no selection of the page text
			e.preventDefault();
			head.setPointerCapture(e.pointerId);
		});
		head.addEventListener('pointermove', (e) => {
			const d = S.panelDrag;
			if (!d) {
				return;
			}
			// A few pixels first: the buttons of the header stay clickable
			if (!d.moved && Math.abs(e.clientX - d.x) + Math.abs(e.clientY - d.y) < 5) {
				return;
			}
			if (!d.moved) {
				d.moved = true;
				ui.panel.classList.add('dolitalk-dragging');
			}
			setPanelBox(d.left + e.clientX - d.x, d.top + e.clientY - d.y);
		});
		const drop = () => {
			const d = S.panelDrag;
			S.panelDrag = null;
			if (!d || !d.moved) {
				return;
			}
			ui.panel.classList.remove('dolitalk-dragging');
			const r = ui.panel.getBoundingClientRect();
			savePanel(Object.assign(sizeOnly(S.prefs.panel), panelPlaceFrom(r.left, r.top)));
		};
		head.addEventListener('pointerup', drop);
		head.addEventListener('pointercancel', drop);
		// Double click: back beside the bubble
		head.addEventListener('dblclick', (e) => {
			if (!e.target.closest('button') && detached()) {
				dock();
			}
		});
		// Keyboard: Alt + arrows on the header (Shift: 1 px)
		let keyTimer = 0;
		head.addEventListener('keydown', (e) => {
			const d = { ArrowLeft: [-10, 0], ArrowRight: [10, 0], ArrowUp: [0, -10], ArrowDown: [0, 10] }[e.key];
			if (!d || !e.altKey || e.target !== head || !movable()) {
				return;
			}
			e.preventDefault();
			const r = ui.panel.getBoundingClientRect();
			if (e.shiftKey) {
				// Alt + Shift + arrows: size (right and bottom edges)
				resizeTo({ dir: 'se', r }, d[0], d[1]);
				clearTimeout(keyTimer);
				keyTimer = setTimeout(keepSize, 400);
				return;
			}
			const c = setPanelBox(r.left + d[0], r.top + d[1]);
			clearTimeout(keyTimer);
			keyTimer = setTimeout(() => savePanel(Object.assign(sizeOnly(S.prefs.panel), panelPlaceFrom(c.left, c.top))), 400);
		});
	}

	// ---------- Escape held: the floating bubbles step aside (convention of the floating bubbles, §5.5) ----------

	/**
	 * Escape held for 300 ms hides the bubble, its panel and the heads until it is released, like the memos of
	 * QuickMemo, without depending on it: nothing is closed, what is being typed stays. A brief press keeps its role
	 * (close, give up a change), done on its release. The event dolibarr:floating:peek tells the other bubbles.
	 */
	const PEEK_MS = 300;
	function bindPeek() {
		let timer = 0;
		let down = 0;
		const peek = (on) => {
			if (!!S.peeking === on) {
				return;
			}
			S.peeking = on;
			ui.root.classList.toggle('dolitalk-peek', on);
			if (on) {
				closeMenu();
			}
			document.dispatchEvent(new CustomEvent('dolibarr:floating:peek', { detail: { on, name: 'dolitalk' } }));
		};
		document.addEventListener('keydown', (e) => {
			if (e.key !== 'Escape' || e.repeat || down) {
				return;
			}
			down = Date.now();
			S.escShort = false;
			// Not while the bubble is moved, nor over a window of confirmation or the menu (Escape closes them)
			if (S.moving || ui.dialog.open || !ui.menu.hidden) {
				return;
			}
			timer = setTimeout(() => peek(true), PEEK_MS);
		}, true);
		document.addEventListener('keyup', (e) => {
			if (e.key !== 'Escape') {
				return;
			}
			clearTimeout(timer);
			// Read by the handlers of the bubble during this same release
			S.escShort = !!down && !S.peeking && Date.now() - down < PEEK_MS;
			down = 0;
			peek(false);
		}, true);
		// The window loses the focus while Escape is held: everything comes back
		window.addEventListener('blur', () => {
			clearTimeout(timer);
			down = 0;
			peek(false);
		});
		// Another bubble tells it hides (it detected the key itself, or has no own detection)
		document.addEventListener('dolibarr:floating:peek', (e) => {
			if (e.detail && e.detail.name !== 'dolitalk') {
				ui.root.classList.toggle('dolitalk-peek', !!e.detail.on || !!S.peeking);
			}
		});
	}

	// ---------- Motion: the panel grows from the bubble and goes back into it ----------

	function motion() {
		return !(window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches);
	}
	/** The scale of the panel starts from the centre of the bubble, wherever both are */
	function panelOrigin() {
		const b = ui.button.getBoundingClientRect();
		const p = ui.panel.getBoundingClientRect();
		ui.panel.style.transformOrigin = Math.round(b.left + b.width / 2 - p.left) + 'px ' + Math.round(b.top + b.height / 2 - p.top) + 'px';
	}
	function animateIn() {
		const p = ui.panel;
		p.classList.remove('dolitalk-anim-out');
		// The application is the panel itself: it is there at once, it does not grow from a bubble (John)
		if (!motion() || FULL) {
			return;
		}
		// After the placement of this turn
		requestAnimationFrame(() => {
			panelOrigin();
			p.classList.remove('dolitalk-anim-in');
			void p.offsetWidth;
			p.classList.add('dolitalk-anim-in');
		});
	}
	function hidePanel() {
		const p = ui.panel;
		if (!motion() || p.hidden) {
			p.hidden = true;
			return;
		}
		panelOrigin();
		p.classList.remove('dolitalk-anim-in');
		p.classList.add('dolitalk-anim-out');
		let done = false;
		const end = () => {
			if (done) {
				return;
			}
			done = true;
			p.classList.remove('dolitalk-anim-out');
			if (!S.open) {
				p.hidden = true;
			}
		};
		p.addEventListener('animationend', end, { once: true });
		setTimeout(end, 260);
	}

	async function toggle(open) {
		if (APP && S.open && open !== true) {
			// The application is the panel: it never closes
			return;
		}
		S.open = open === undefined ? !S.open : !!open;
		if (!S.open) {
			draftFlush();
		}
		closeMenu();
		if (S.open) {
			ui.panel.hidden = false;
			animateIn();
		} else {
			hidePanel();
		}
		ui.root.classList.toggle('dolitalk-open', S.open);
		ui.button.setAttribute('aria-expanded', S.open ? 'true' : 'false');
		// Heads first: the badge of the button leaves out their unread (no flash of a count taken back)
		renderHeads(false);
		renderCounts();
		if (!S.open) {
			clearTimeout(S.timers.view);
			if (!EMBED) {
				ui.button.focus();
			}
			return;
		}
		if (!S.tab || isScreen(S.tab) || !tabList().some(x => x.id === S.tab)) {
			S.tab = defaultTab();
		}
		if (S.tab === 'card') {
			selectTab('card');
		} else if (S.conv && S.tab !== 'people') {
			openConv(S.conv);
		} else {
			selectTab(S.tab);
		}
	}
	function showList() {
		draftFlush();
		S.conv = null;
		hideTyping();
		if (S.tab === 'card') {
			S.tab = S.listTab;
		}
		renderSide();
		layout();
	}
	async function openConv(conv) {
		if (!conv) {
			return;
		}
		if (EMBED && S.embedOn && Dolibarr.tools.inbox.route().space !== 'dolitalk') {
			// From a head, the mail shown: its space opens on the conversation
			S.embedConv = conv;
			Dolibarr.tools.inbox.go('#/dolitalk');
			return;
		}
		if (!S.open) {
			S.open = true;
			ui.panel.hidden = false;
			animateIn();
			ui.root.classList.add('dolitalk-open');
			ui.button.setAttribute('aria-expanded', 'true');
			renderHeads(false);
		}
		if (conv.related && (S.tab === 'card' || S.tab === 'related')) {
			// A linked thread is read from the card: its tab stays
			S.tab = 'card';
		} else if (conv !== S.card && (S.tab === 'card' || isScreen(S.tab))) {
			S.tab = S.listTab;
		}
		if (S.find && S.find.conv !== conv) {
			closeFind(true);
		}
		draftFlush();
		S.conv = conv;
		hideTyping();
		if (S.wide) {
			renderSide();
		}
		layout();
		renderMessages('force');
		draftRestore(conv);
		if (conv.id) {
			removeHead(conv.id);
		}
		try {
			if (!conv.loaded) {
				await loadFirst(conv);
			} else {
				await loadNew(conv);
			}
		} catch (e) {
			fail(e);
		}
		if (S.conv !== conv) {
			return;
		}
		if (conv.replyTo && !conv.messages.has(conv.replyTo)) {
			// The message answered by a draft is no longer there to be shown: never a hidden answer
			conv.replyTo = 0;
		}
		renderMessages('force');
		renderHeader();
		renderCompose();
		ui.input.focus();
		scheduleRead();
		scheduleView();
	}
	function renderCompose() {
		scheduleInfo();
		const conv = S.conv;
		const gone = !!conv && conv.gone;
		// Archived group: read only, the same place says why
		const archived = !!conv && conv.archived;
		ui.gone.textContent = archived ? t('DoliTalkGroupArchivedNote') : t('DoliTalkGone');
		ui.gone.hidden = !gone && !archived;
		ui.form.hidden = gone || archived;
		renderReplyBar();
		renderTray();
		renderNotice();
	}
	function renderCounts() {
		if (!ui) {
			return;
		}
		const total = talksUnread() + (S.card && !(S.card.id && summaryEntry(S.card.id)) ? S.card.unread : 0);
		// Without what the visible heads already show (the full count stays for the screen readers and the icon)
		const n = S.open ? 0 : Math.max(0, total - (S.headsUnread || 0) - (S.cardHeadUnread || 0));
		const before = parseInt(ui.badge.getAttribute('data-n'), 10) || 0;
		ui.badge.hidden = n <= 0;
		ui.badge.textContent = n > 99 ? '99+' : String(n);
		ui.badge.setAttribute('data-n', String(n));
		// A new unread message: the badge gives a small bump
		if (n > before && motion()) {
			ui.badge.classList.remove('dolitalk-bump');
			void ui.badge.offsetWidth;
			ui.badge.classList.add('dolitalk-bump');
		}
		ui.button.setAttribute('aria-label', 'DoliTalk' + (total > 0 ? ' (' + total + ')' : ''));
		// Other modules showing who writes to him (CollabTrack): Dolibarr.tools.talk.unreadFrom(user)
		document.dispatchEvent(new CustomEvent('dolitalk:unread', { detail: { total } }));
		if (APP) {
			appBadge(total);
		}
		if (EMBED && S.embedOn && Dolibarr.tools.inbox) {
			// Like the badge of the bubble: without what the heads beside it already show, none while the space is shown
			Dolibarr.tools.inbox.railBadge('dolitalk', S.prefs.inbox.count ? n : n > 0);
		}
		ui.button.title = 'DoliTalk';
		if (S.open) {
			renderTabs();
		}
	}
	/** Head of a conversation: portrait, name, status, and what it is */
	function intro(conv, empty) {
		const box = el('div', 'dolitalk-intro');
		if (conv.kind === 'direct') {
			const ph = photoWithDot(person(conv.with).photo, conv.with);
			ph.classList.add('dolitalk-intro-photo');
			box.appendChild(ph);
		} else {
			const ph = el('span', 'dolitalk-photo dolitalk-photo-icon dolitalk-intro-photo' + (conv.kind === 'object' ? ' dolitalk-photo-doc' : ''));
			ph.appendChild(icon(conv.kind === 'object' ? objectIcon(conv.element) : 'fa-users'));
			box.appendChild(ph);
		}
		box.appendChild(el('strong', 'dolitalk-intro-name', titleOf(conv)));
		const st = conv.kind === 'direct' ? presenceOf(conv.with) : null;
		if (st) {
			box.appendChild(el('span', 'dolitalk-intro-status opacitymedium', statusText(st)));
		}
		let txt;
		if (conv.kind === 'object') {
			txt = empty ? t('DoliTalkEmpty') : t('DoliTalkIntroThread');
		} else if (conv.kind === 'group') {
			txt = empty ? t('DoliTalkFirstGroupMessage', titleOf(conv)) : t('DoliTalkIntroGroup', titleOf(conv));
		} else {
			txt = empty ? t('DoliTalkFirstMessage', titleOf(conv)) : t('DoliTalkIntroDirect', titleOf(conv));
		}
		box.appendChild(el('span', 'dolitalk-intro-text opacitymedium', txt));
		return box;
	}
	function renderMessages(toBottom) {
		if (!ui || !S.conv) {
			return;
		}
		const conv = S.conv;
		const list = ui.list;
		const atBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 40;
		const keepFrom = list.scrollHeight - list.scrollTop;
		list.textContent = '';
		if (conv.more) {
			const older = el('button', 'dolitalk-older', t('DoliTalkOlder'));
			older.type = 'button';
			older.setAttribute('data-act', 'older');
			list.appendChild(older);
		}
		const ids = Array.from(conv.messages.keys()).sort((a, b) => a - b);
		// Start of the history: who this conversation is with
		if (!conv.more && conv.loaded) {
			list.appendChild(intro(conv, !ids.length));
		}
		let prevUser = 0;
		// Messages arrived since the last drawing slide in (not the first page, not the older ones)
		const shown = conv.shownMax || 0;
		ids.forEach(id => {
			const m = conv.messages.get(id);
			const mine = m.u === me;
			const row = el('div', 'dolitalk-msg' + (mine ? ' dolitalk-mine' : '') + (m.deleted ? ' dolitalk-deleted' : '') + (shown && id > shown ? ' dolitalk-msg-in' : ''));
			row.setAttribute('data-id', String(m.id));
			const author = conv.authors[m.u] || person(m.u);
			if (m.u !== prevUser) {
				const meta = el('div', 'dolitalk-meta');
				if (!mine) {
					meta.appendChild(photo(author.photo));
				}
				meta.appendChild(el('span', 'dolitalk-author', mine ? t('DoliTalkMe') : author.name));
				meta.appendChild(el('span', 'dolitalk-time opacitymedium', when(m.at)));
				row.appendChild(meta);
			}
			const bubble = el('div', 'dolitalk-text');
			if (m.deleted) {
				bubble.textContent = t('DoliTalkRemoved');
			} else {
				if (m.call) {
					bubble.appendChild(callCard(conv, m, author));
				}
				if (m.reply) {
					bubble.appendChild(quoteOf(conv, m.reply, true));
				}
				if (m.files && m.files.length) {
					bubble.appendChild(filesOf(conv, m.files));
				}
				if (m.text) {
					bubble.appendChild(richText(m.text, conv.refs));
					// One to three emojis alone: drawn large, without the bubble
					if (!m.call && !m.reply && !(m.files && m.files.length) && emojiOnly(m.text)) {
						bubble.classList.add('dolitalk-jumbo');
					}
				}
				if (m.edited) {
					bubble.appendChild(el('span', 'dolitalk-edited opacitymedium', ' ' + t('DoliTalkEdited')));
				}
			}
			row.appendChild(bubble);
			if (!m.deleted && !m.call && !conv.archived && !conv.gone) {
				// Small floating bar on the top corner of the bubble: on hover or focus with a mouse, from the « ⋯ »
				// button on a touch screen. Buttons « low emphasis » of Dolibarr, outlined icons. Reply on every
				// message, change and remove on his own ones.
				bubble.classList.add('dolitalk-hastools');
				const more = toolButton('dolitalk-more', 'fas fa-ellipsis-h', t('DoliTalkMessageActions'), 'more');
				more.setAttribute('aria-expanded', 'false');
				const tools = el('span', 'dolitalk-tools');
				tools.setAttribute('role', 'group');
				tools.setAttribute('aria-label', t('DoliTalkMessageActions'));
				tools.appendChild(toolButton('', 'far fa-smile', t('DoliTalkReact'), 'react'));
				tools.appendChild(toolButton('', 'fas fa-reply', t('DoliTalkReply'), 'reply'));
				if (mine) {
					tools.appendChild(toolButton('', 'far fa-edit', t('DoliTalkChange'), 'change'));
					tools.appendChild(el('span', 'dolitalk-toolsep'));
					tools.appendChild(toolButton('dolitalk-tool-danger', 'far fa-trash-alt', t('DoliTalkErase'), 'erase'));
				}
				bubble.appendChild(more);
				bubble.appendChild(tools);
			}
			if (!m.deleted && m.reactions && Object.keys(m.reactions).length) {
				row.appendChild(reactionsOf(conv, m));
			}
			list.appendChild(row);
			prevUser = m.u;
		});
		conv.shownMax = ids.length ? Math.max(shown, ids[ids.length - 1]) : shown;
		if (toBottom && (atBottom || toBottom === 'force')) {
			list.scrollTop = list.scrollHeight;
		} else {
			list.scrollTop = list.scrollHeight - keepFrom;
		}
		paintFind();
	}
	async function toggleMute() {
		const conv = S.conv;
		if (conv && conv.kind === 'object') {
			try {
				const r = await call('follow', Object.assign(target(conv), { on: conv.following ? 0 : 1 }), true);
				conv.following = !!r.following;
				conv.id = parseInt(r.conversation, 10) || conv.id;
				renderHeader();
				refreshSummary(false).catch(() => {});
			} catch (e) {
				fail(e);
			}
			return;
		}
		if (!conv || !conv.id) {
			return;
		}
		const on = !conv.muted;
		// Shown at once, put back if the server refuses
		conv.muted = on;
		const entry = summaryEntry(conv.id);
		if (entry) {
			entry.muted = on;
		}
		renderHeader();
		renderCounts();
		try {
			await call('mute', { c: conv.id, on: on ? 1 : 0 }, true);
		} catch (e) {
			conv.muted = !on;
			if (entry) {
				entry.muted = !on;
			}
			renderHeader();
			renderCounts();
			fail(e);
		}
	}
	async function submit() {
		const conv = S.conv;
		const text = mentions.encode(emojis.finish(ui.input.value.trim()));
		const files = conv ? conv.pending.slice() : [];
		if (!conv || (!text && !files.length) || ui.send.disabled) {
			return;
		}
		ui.send.disabled = true;
		ui.tray.classList.toggle('dolitalk-sending', files.length > 0);
		// Kept as it is until the server took it: a failure leaves the draft
		draftFlush();
		try {
			const params = Object.assign(target(conv), { text });
			if (conv.replyTo) {
				params.reply = conv.replyTo;
			}
			const r = files.length ? await callForm('post', params, files) : await call('post', params, true);
			conv.pending = [];
			renderTray();
			draftClear(conv);
			ui.input.value = '';
			mentions.reset();
			emojis.reset();
			conv.replyTo = 0;
			renderReplyBar();
			grow(ui.input);
			take(conv, r);
			conv.loaded = true;
			conv.member = true;
			conv.lastRead = Math.max(conv.lastRead, r.lastRead || 0);
			if (conv === S.card && !S.realtime) {
				// With Real time its own event counts it
				conv.total++;
				conv.lastMsg = { u: me, at: Math.floor(Date.now() / 1000) };
			}
			if (S.conv === conv) {
				renderMessages('force');
				renderHeader();
				scheduleView();
			}
			// A thread written in is followed: it joins the list « Conversations »
			if (conv.kind !== 'object' || !summaryEntry(conv.id)) {
				refreshSummary(false).catch(() => {});
			}
		} catch (e) {
			if (e.code === 'gone') {
				conv.gone = true;
				renderCompose();
			}
			fail(e);
		} finally {
			ui.send.disabled = false;
			ui.tray.classList.remove('dolitalk-sending');
			ui.input.focus();
		}
	}
	/**
	 * The bar of a message goes beside its bubble, on the inner side (left for an own one, right for a colleague); when
	 * the bubble leaves no room there (long text, narrow panel) it goes above it instead, never cut by the edge
	 */
	function placeTools(e) {
		// Touch screens: the « ⋯ » already puts the bar above the bubble
		if (window.matchMedia('(hover: none)').matches) {
			return;
		}
		const bubble = e.target.closest ? e.target.closest('.dolitalk-hastools') : null;
		const tools = bubble ? bubble.querySelector(':scope > .dolitalk-tools') : null;
		if (!tools) {
			return;
		}
		const box = bubble.getBoundingClientRect();
		const edge = ui.list.getBoundingClientRect().left + ui.list.clientLeft;
		// clientWidth: without the scrollbar
		const room = bubble.closest('.dolitalk-mine') ? box.left - edge : edge + ui.list.clientWidth - box.right;
		bubble.classList.toggle('dolitalk-tools-above', room < tools.offsetWidth + 8);
	}
	/** Text being selected with the mouse: the bars stay hidden until the button is released */
	function startSelecting(e) {
		if (e.pointerType !== 'mouse' || e.button !== 0 || e.target.closest('button, a, input, textarea, [data-act]')) {
			return;
		}
		const list = ui.list;
		const stop = (ev) => {
			// The blur of the field left by this very click is not the one of the window
			if (ev.type === 'blur' && ev.target !== window) {
				return;
			}
			list.classList.remove('dolitalk-selecting');
			['pointerup', 'pointercancel', 'blur'].forEach(n => window.removeEventListener(n, stop, true));
		};
		list.classList.add('dolitalk-selecting');
		['pointerup', 'pointercancel', 'blur'].forEach(n => window.addEventListener(n, stop, true));
	}
	function onListClick(e) {
		const btn = e.target.closest('[data-act]');
		const conv = S.conv;
		if (!btn || !conv) {
			return;
		}
		const act = btn.getAttribute('data-act');
		if (act === 'older') {
			loadOlder(conv).then(() => renderMessages(false)).catch(fail);
			return;
		}
		if (act === 'more') {
			// Touch screen: the « ⋯ » button opens the tools of this message, closes the others
			const open = !btn.closest('.dolitalk-msg').classList.contains('dolitalk-tools-open');
			ui.list.querySelectorAll('.dolitalk-tools-open').forEach(r => {
				r.classList.remove('dolitalk-tools-open');
				const b = r.querySelector('.dolitalk-more');
				if (b) {
					b.setAttribute('aria-expanded', 'false');
				}
			});
			if (open) {
				btn.closest('.dolitalk-msg').classList.add('dolitalk-tools-open');
				btn.setAttribute('aria-expanded', 'true');
			}
			return;
		}
		const row = btn.closest('.dolitalk-msg');
		const id = row ? parseInt(row.getAttribute('data-id'), 10) : 0;
		if (!id) {
			return;
		}
		if (act === 'calljoin') {
			joinCall(conv, parseInt(btn.getAttribute('data-call'), 10) || 0);
		} else if (act === 'react') {
			openReactPick(row, id);
		} else if (act === 'reactpick' || act === 'reacttoggle') {
			const code = btn.getAttribute('data-r');
			const m = conv.messages.get(id);
			const mine = m && m.reactions ? Object.keys(m.reactions).find(k => m.reactions[k].includes(me)) : '';
			closeReactPick();
			react(conv, id, mine === code ? '' : code);
		} else if (act === 'reply') {
			startReply(conv, id);
		} else if (act === 'quote') {
			showMessage(parseInt(btn.getAttribute('data-quote'), 10) || 0);
		} else if (act === 'change') {
			startChange(row, id);
		} else if (act === 'erase') {
			ask(t('DoliTalkConfirmErase'), t('DoliTalkErase')).then(async (yes) => {
				if (!yes) {
					return;
				}
				try {
					const r = await call('erase', Object.assign(target(conv), { msg: id }), true);
					take(conv, r);
					renderMessages(false);
				} catch (err) {
					fail(err);
				}
			});
		}
	}
	function startChange(row, id) {
		const conv = S.conv;
		const m = conv.messages.get(id);
		const bubble = row.querySelector('.dolitalk-text');
		if (!m || !bubble || row.querySelector('.dolitalk-change')) {
			return;
		}
		const area = el('textarea', 'dolitalk-change');
		// Mentions shown with their names, encoded again when sent
		// One list of « @ » for the box being changed: the one of a box closed before goes
		ui.panel.querySelectorAll('.dolitalk-mentions-edit').forEach(x => x.remove());
		const picks = mentionPicker(area, 'dolitalk-mentions-edit');
		ui.panel.querySelectorAll('.dolitalk-emojisuggest-edit').forEach(x => x.remove());
		const emo = emojiField(area, null, 'dolitalk-emojisuggest-edit');
		area.value = picks.decode(m.text || '');
		area.maxLength = parseInt(ctx('maxLength', 4000), 10) || 4000;
		area.setAttribute('aria-label', t('DoliTalkChange'));
		bubble.replaceWith(area);
		grow(area);
		area.focus();
		area.addEventListener('keyup', (e) => {
			// Brief Escape: the change is given up (after closing the list of « @ »); held, the change stays while the
			// bubbles are hidden
			if (e.key === 'Escape' && S.escShort && !picks.wasOpen() && !emo.wasOpen()) {
				e.stopPropagation();
				renderMessages(false);
			}
		});
		area.addEventListener('keydown', async (e) => {
			if (e.key === 'Escape') {
				e.preventDefault();
			} else if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
				if (picks.open() || emo.open()) {
					return;
				}
				e.preventDefault();
				const text = picks.encode(emo.finish(area.value.trim()));
				if (!text || text === m.text) {
					renderMessages(false);
					return;
				}
				try {
					const r = await call('change', Object.assign(target(conv), { msg: id, text }), true);
					take(conv, r);
				} catch (err) {
					fail(err);
				}
				renderMessages(false);
			}
		});
		area.addEventListener('input', () => grow(area));
	}

	// ---------- Replies and mentions (lot T4a) ----------

	/** Quote of the message answered: its author and the start of its text; a click shows the message */
	function quoteOf(conv, q, clickable) {
		const b = el(clickable ? 'button' : 'div', 'dolitalk-quote');
		if (clickable) {
			b.type = 'button';
			b.setAttribute('data-act', 'quote');
			b.setAttribute('data-quote', String(q.id));
			b.title = t('DoliTalkShowQuoted');
		}
		const who = q.u ? (q.u === me ? t('DoliTalkMe') : (conv.authors[q.u] || person(q.u)).name) : '';
		if (who) {
			b.appendChild(el('strong', 'dolitalk-quote-who', who));
		}
		const qt = q.deleted ? t('DoliTalkRemoved') : (q.text ? plainText(q.text) : (q.files ? '\u{1F4CE} ' + t('DoliTalkFilesCount', q.files) : ''));
		b.appendChild(el('span', 'dolitalk-quote-text', qt));
		return b;
	}
	function startReply(conv, id) {
		conv.replyTo = id;
		renderReplyBar();
		draftTyped();
		ui.input.focus();
	}
	/** Above the field: the message answered, with a cross to give up */
	function renderReplyBar() {
		const bar = ui.replyBar;
		const conv = S.conv;
		const m = conv && conv.replyTo ? conv.messages.get(conv.replyTo) : null;
		bar.textContent = '';
		bar.hidden = !m || ui.form.hidden;
		if (bar.hidden) {
			return;
		}
		bar.appendChild(icon('fa-reply'));
		const q = quoteOf(conv, { id: m.id, u: m.u, text: m.text, deleted: m.deleted, files: (m.files || []).length }, false);
		q.prepend(el('span', 'dolitalk-quote-label', t('DoliTalkReplyingTo')));
		bar.appendChild(q);
		const x = iconButton('dolitalk-hbtn dolitalk-replyx', 'fa-times', t('DoliTalkCancelReply'));
		x.addEventListener('click', () => {
			conv.replyTo = 0;
			renderReplyBar();
			draftTyped();
			ui.input.focus();
		});
		bar.appendChild(x);
	}
	/** Show a message of the conversation (from a quote): scrolled to and lit a moment */
	function showMessage(id) {
		const row = ui.list.querySelector('.dolitalk-msg[data-id="' + id + '"]');
		if (!row) {
			if (Dolibarr.tools.setEventMessage) {
				Dolibarr.tools.setEventMessage(t('DoliTalkQuotedNotLoaded'), 'warnings');
			}
			return;
		}
		row.scrollIntoView({ block: 'center', behavior: motion() ? 'smooth' : 'auto' });
		row.classList.remove('dolitalk-flash');
		void row.offsetWidth;
		row.classList.add('dolitalk-flash');
	}

	/**
	 * « @ » in a field: the colleagues who may be mentioned in the open conversation (asked to the server, which checks
	 * the rights of each one), chosen with the arrows and Enter or Tab, or a click. The field shows « @Name »; the
	 * message holds « @{id} » (encode), and a text read back shows the names again (decode).
	 */
	function mentionPicker(area, cls) {
		const picked = new Map();
		const box = el('div', 'dolitalk-mentions' + (cls ? ' ' + cls : ''));
		box.setAttribute('role', 'listbox');
		box.hidden = true;
		ui.panel.appendChild(box);
		let found = [];
		let index = 0;
		let start = -1;
		let timer = 0;
		let seq = 0;
		let escaped = false;
		const hide = () => {
			box.hidden = true;
			found = [];
			start = -1;
			area.removeAttribute('aria-activedescendant');
		};
		const place = () => {
			const pr = ui.panel.getBoundingClientRect();
			const ar = area.getBoundingClientRect();
			box.style.left = Math.max(6, ar.left - pr.left) + 'px';
			box.style.bottom = Math.max(6, pr.bottom - ar.top + 4) + 'px';
			box.style.width = Math.min(280, Math.max(200, ar.width)) + 'px';
		};
		const draw = () => {
			box.textContent = '';
			if (!found.length) {
				hide();
				return;
			}
			found.forEach((p, i) => {
				const o = el('div', 'dolitalk-mentionopt' + (i === index ? ' dolitalk-mentionopt-on' : ''));
				o.id = 'dolitalk-mention-' + i;
				o.setAttribute('role', 'option');
				o.setAttribute('aria-selected', i === index ? 'true' : 'false');
				o.appendChild(photoWithDot(p.photo, p.id));
				o.appendChild(el('span', '', p.name));
				// mousedown: the field keeps the focus
				o.addEventListener('mousedown', (e) => {
					e.preventDefault();
					choose(i);
				});
				box.appendChild(o);
			});
			box.hidden = false;
			area.setAttribute('aria-activedescendant', 'dolitalk-mention-' + index);
			place();
		};
		const choose = (i) => {
			const p = found[i];
			if (!p || start < 0) {
				return;
			}
			const caret = area.selectionStart;
			const before = area.value.slice(0, start) + '@' + p.name + ' ';
			area.value = before + area.value.slice(caret);
			area.setSelectionRange(before.length, before.length);
			picked.set(p.name, p.id);
			S.people[p.id] = { name: p.name, photo: p.photo };
			hide();
			area.dispatchEvent(new Event('input'));
		};
		const search = () => {
			const caret = area.selectionStart;
			const m = area.value.slice(0, caret).match(/(?:^|\s)@([^\s@{}]{0,30})$/u);
			if (!m || !S.conv) {
				hide();
				return;
			}
			start = caret - m[1].length - 1;
			const q = m[1];
			const mine = ++seq;
			clearTimeout(timer);
			timer = setTimeout(async () => {
				try {
					const r = await call('mentionable', Object.assign(target(S.conv), { search: q }));
					if (mine !== seq) {
						return;
					}
					found = r.people || [];
					index = 0;
					draw();
				} catch (e) {
					hide();
				}
			}, 150);
		};
		area.addEventListener('input', search);
		area.addEventListener('click', search);
		area.addEventListener('blur', () => setTimeout(hide, 150));
		area.addEventListener('keydown', (e) => {
			if (box.hidden) {
				return;
			}
			if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
				e.preventDefault();
				index = (index + (e.key === 'ArrowDown' ? 1 : found.length - 1)) % found.length;
				draw();
			} else if (e.key === 'Enter' || e.key === 'Tab') {
				e.preventDefault();
				// Only the choice: the field does not send (or save) on this Enter
				e.stopImmediatePropagation();
				choose(index);
			} else if (e.key === 'Escape') {
				escaped = true;
				hide();
			}
		});
		const quote = (x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
		return {
			open: () => !box.hidden,
			/** Escape just closed the list (read once by the release of the key) */
			wasOpen: () => {
				const was = escaped;
				escaped = false;
				return was;
			},
			encode: (text) => {
				// Longest names first: « @Anne Marie » before « @Anne »
				Array.from(picked.keys()).sort((a, b) => b.length - a.length).forEach(name => {
					text = text.replace(new RegExp('@' + quote(name) + '(?![\\p{L}\\p{N}])', 'gu'), '@{' + picked.get(name) + '}');
				});
				return text;
			},
			decode: (text) => String(text || '').replace(/@\{(\d{1,10})\}/g, (x, id) => {
				const name = person(parseInt(id, 10)).name;
				picked.set(name, parseInt(id, 10));
				return '@' + name;
			}),
			reset: () => {
				picked.clear();
				hide();
			},
		};
	}

	// ---------- Emojis (0.17.0) ----------

	// Smileys typed, turned into emojis after a space or a new line (Backspace right after gives the text back)
	const SMILEYS = {
		':)': '\u{1F642}', ':-)': '\u{1F642}', ';)': '\u{1F609}', ';-)': '\u{1F609}', ':D': '\u{1F604}', ':-D': '\u{1F604}',
		':(': '\u{1F641}', ':-(': '\u{1F641}', ':P': '\u{1F61B}', ':-P': '\u{1F61B}', ':p': '\u{1F61B}', ':-p': '\u{1F61B}',
		':o': '\u{1F62E}', ':-o': '\u{1F62E}', ':O': '\u{1F62E}', ':-O': '\u{1F62E}', ":'(": '\u{1F622}', ':/': '\u{1F615}',
		':-/': '\u{1F615}', ':|': '\u{1F610}', ':-|': '\u{1F610}', ':*': '\u{1F618}', ':-*': '\u{1F618}', 'B-)': '\u{1F60E}',
		'xD': '\u{1F606}', 'XD': '\u{1F606}', '^^': '\u{1F60A}', '<3': '❤️', '</3': '\u{1F494}',
	};
	// Groups of the picker: the recent ones first, then those of Unicode (ids of js/dolitalk-emoji.json)
	const EMOJI_GROUPS = [
		['recent', 'DoliTalkEmojiRecent', '\u{1F552}'], ['smileys', 'DoliTalkEmojiSmileys', '\u{1F642}'],
		['people', 'DoliTalkEmojiPeople', '\u{1F44B}'], ['nature', 'DoliTalkEmojiNature', '\u{1F33F}'],
		['food', 'DoliTalkEmojiFood', '\u{1F355}'], ['travel', 'DoliTalkEmojiTravel', '\u{1F697}'],
		['activities', 'DoliTalkEmojiActivities', '⚽'], ['objects', 'DoliTalkEmojiObjects', '\u{1F4A1}'],
		['symbols', 'DoliTalkEmojiSymbols', '✅'], ['flags', 'DoliTalkEmojiFlags', '\u{1F3C1}'],
	];
	// Before anything is chosen: the usual ones of a team
	const EMOJI_FIRST = ['\u{1F44D}', '\u{1F64F}', '\u{1F602}', '✅', '\u{1F642}', '\u{1F389}', '\u{1F44C}', '☕'];
	const EMOJI_RECENT_MAX = 24;
	const EMOJI_COLS = 8;
	let emojiData = null;
	let emojiSaveTimer = 0;

	/** Lower case, without accents: « Café » is found by « cafe » */
	function emojiFold(s) {
		return String(s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
	}
	/** The emojis of the picker, read once (about 60 KB, only when asked) */
	function emojiLoad() {
		if (!emojiData) {
			const L = Dolibarr.tools.langs;
			const locale = String((L && typeof L.currentLocale === 'string' && L.currentLocale) || Dolibarr.getContextVar('MAIN_LANG_DEFAULT', 'en_US'));
			// Columns of an emoji: the emoji, its English name, then fr, de, it, es
			const col = { fr: 2, de: 3, it: 4, es: 5 }[locale.slice(0, 2)] || 1;
			emojiData = fetch(String(ctx('emojiData', '')), { credentials: 'same-origin' })
				.then(r => {
					if (!r.ok) {
						throw new Error('emoji');
					}
					return r.json();
				})
				.then(d => {
					const items = [];
					const byChar = new Map();
					(d.groups || []).forEach(g => (g.items || []).forEach(it => {
						const own = String(it[col] || '').split(',')[0].trim();
						// The words of every language: a colleague may search in his own one
						const item = { e: it[0], g: g.id, name: own || it[1], words: ' ' + emojiFold(it.slice(1).join(' ').replace(/[,:]/g, ' ')), own: ' ' + emojiFold(String(it[col] || '').replace(/[,:]/g, ' ')) };
						items.push(item);
						byChar.set(item.e, item);
					}));
					return { items, byChar };
				})
				.catch(e => {
					emojiData = null;
					throw e;
				});
		}
		return emojiData;
	}
	/**
	 * Emojis whose words start with what is typed: first those whose name in the language of the user starts with it,
	 * then the other words of his language, then the other languages (the order of Unicode inside each rank)
	 */
	function emojiSearch(data, query, max) {
		const parts = emojiFold(query).trim().split(/\s+/).filter(Boolean);
		if (!parts.length) {
			return [];
		}
		const first = ' ' + parts[0];
		// An emoji without words in his language keeps its English name: never in the first ranks
		const rank = (it) => (!it.own.includes(first) ? 2 : (emojiFold(' ' + it.name).startsWith(first) ? 0 : 1));
		return data.items.filter(it => parts.every(p => it.words.includes(' ' + p)))
			.map((it, i) => ({ it, i, r: rank(it) }))
			.sort((a, b) => a.r - b.r || a.i - b.i)
			.slice(0, max)
			.map(x => x.it);
	}
	function emojiRecent() {
		const r = (S.prefs.emoji.recent || []).slice();
		EMOJI_FIRST.forEach(e => {
			if (r.length < EMOJI_COLS && !r.includes(e)) {
				r.push(e);
			}
		});
		return r;
	}
	function emojiUsed(e) {
		const p = S.prefs.emoji;
		p.recent = [e].concat((p.recent || []).filter(x => x !== e)).slice(0, EMOJI_RECENT_MAX);
		clearTimeout(emojiSaveTimer);
		emojiSaveTimer = setTimeout(saveEmoji, 1500);
	}
	function saveEmoji() {
		call('prefs', { name: 'emoji', value: JSON.stringify(S.prefs.emoji) }, true).catch(fail);
	}
	/** A message of one to three emojis alone (drawn large) */
	function emojiOnly(text) {
		const s = String(text || '').trim();
		if (!s || s.length > 60 || /[0-9#*]/.test(s) || !/^[\p{Extended_Pictographic}\p{Emoji_Component}\s]+$/u.test(s) || !/[\p{Extended_Pictographic}\p{Regional_Indicator}]/u.test(s)) {
			return false;
		}
		let n = 0;
		if (typeof Intl !== 'undefined' && Intl.Segmenter) {
			for (const part of new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(s)) {
				n += /\S/.test(part.segment) ? 1 : 0;
			}
		} else {
			n = (s.match(/\p{Extended_Pictographic}/gu) || []).length;
		}
		return n >= 1 && n <= 3;
	}
	/** Text put at the caret of a field, as if typed (the undo of the browser keeps it when it can) */
	function emojiInsert(area, text) {
		area.focus();
		let done = false;
		try {
			done = document.execCommand('insertText', false, text);
		} catch (e) {
			done = false;
		}
		if (!done) {
			area.setRangeText(text, area.selectionStart, area.selectionEnd, 'end');
			area.dispatchEvent(new Event('input'));
		}
	}
	/** Place of a box of the panel above a field, on its left */
	function emojiPlace(box, anchor, width) {
		const pr = ui.panel.getBoundingClientRect();
		const ar = anchor.getBoundingClientRect();
		// Narrow panel (a phone): the whole width
		const w = pr.width <= SMALL ? pr.width - 12 : Math.min(width, pr.width - 12);
		box.style.width = w + 'px';
		box.style.left = Math.max(6, Math.min(ar.left - pr.left, pr.width - w - 6)) + 'px';
		box.style.bottom = Math.max(6, pr.bottom - ar.top + 6) + 'px';
		box.style.maxHeight = Math.max(160, ar.top - pr.top - 12) + 'px';
	}

	/**
	 * Emojis of a field: the smileys typed, the list of « :word », and the picker of its button (the field to write only)
	 *
	 * @param {HTMLTextAreaElement} area   Field
	 * @param {HTMLButtonElement|null} btn Button of the picker
	 * @param {string} [cls]               Class of its list (the one of a message being changed)
	 */
	function emojiField(area, btn, cls) {
		// ----- Smileys typed -----
		let last = null;
		let hintBox = null;
		const hint = (from) => {
			// Said the first times only: Backspace gives the text back
			const seen = parseInt(local(store + '-emojihint', '0'), 10) || 0;
			if (seen >= 3) {
				return;
			}
			local(store + '-emojihint', '', String(seen + 1));
			if (!hintBox) {
				hintBox = el('div', 'dolitalk-emojihint');
				hintBox.setAttribute('role', 'status');
				ui.panel.appendChild(hintBox);
			}
			hintBox.textContent = t('DoliTalkEmojiUndo', from);
			hintBox.hidden = false;
			emojiPlace(hintBox, area, 280);
			hintBox.style.maxHeight = '';
			clearTimeout(hintBox.timer);
			hintBox.timer = setTimeout(() => {
				hintBox.hidden = true;
			}, 3500);
		};
		area.addEventListener('input', (e) => {
			const typed = e.inputType === 'insertLineBreak' ? '\n' : (e.inputType === 'insertText' ? e.data : null);
			if (!S.prefs.emoji.smileys || (typed !== ' ' && typed !== '\n') || area.selectionStart !== area.selectionEnd) {
				return;
			}
			const caret = area.selectionStart;
			const m = area.value.slice(0, caret - 1).match(/(?:^|\s)(\S{2,4})$/);
			if (!m || !Object.prototype.hasOwnProperty.call(SMILEYS, m[1])) {
				return;
			}
			const to = SMILEYS[m[1]];
			const at = caret - 1 - m[1].length;
			area.setRangeText(to, at, caret - 1, 'end');
			area.setSelectionRange(at + to.length + 1, at + to.length + 1);
			last = { at, from: m[1], to };
			hint(m[1]);
		});
		area.addEventListener('keydown', (e) => {
			if (e.key === 'Backspace' && last && area.selectionStart === area.selectionEnd && area.selectionStart === last.at + last.to.length + 1
				&& area.value.slice(last.at, last.at + last.to.length) === last.to) {
				e.preventDefault();
				// The smiley comes back, without the space typed after it
				area.setRangeText(last.from, last.at, last.at + last.to.length + 1, 'end');
				last = null;
				if (hintBox) {
					hintBox.hidden = true;
				}
				area.dispatchEvent(new Event('input'));
				return;
			}
			if (!['Shift', 'Control', 'Alt', 'Meta'].includes(e.key)) {
				last = null;
			}
		});

		// ----- List of « :word » -----
		const box = el('div', 'dolitalk-emojisuggest' + (cls ? ' ' + cls : ''));
		box.setAttribute('role', 'listbox');
		box.setAttribute('aria-label', t('DoliTalkEmoji'));
		box.hidden = true;
		ui.panel.appendChild(box);
		let found = [];
		let index = 0;
		let start = -1;
		let seq = 0;
		let escaped = false;
		const hide = () => {
			box.hidden = true;
			found = [];
			start = -1;
			area.removeAttribute('aria-activedescendant');
		};
		const draw = () => {
			box.textContent = '';
			if (!found.length) {
				hide();
				return;
			}
			const row = el('div', 'dolitalk-emojisuggest-row');
			found.forEach((it, i) => {
				const o = el('div', 'dolitalk-emojicell' + (i === index ? ' dolitalk-emojicell-on' : ''), it.e);
				o.id = 'dolitalk-emojiopt-' + (cls ? 'e' : 'c') + i;
				o.setAttribute('role', 'option');
				o.setAttribute('aria-selected', i === index ? 'true' : 'false');
				o.setAttribute('aria-label', it.name);
				// mousedown: the field keeps the focus
				o.addEventListener('mousedown', (e) => {
					e.preventDefault();
					choose(i);
				});
				row.appendChild(o);
			});
			box.appendChild(row);
			box.appendChild(el('div', 'dolitalk-emojisuggest-name', found[index].name));
			box.hidden = false;
			if (hintBox) {
				hintBox.hidden = true;
			}
			area.setAttribute('aria-activedescendant', 'dolitalk-emojiopt-' + (cls ? 'e' : 'c') + index);
			emojiPlace(box, area, 330);
			box.style.maxHeight = '';
		};
		const choose = (i) => {
			const it = found[i];
			if (!it || start < 0) {
				return;
			}
			const caret = area.selectionStart;
			area.setRangeText(it.e, start, caret, 'end');
			emojiUsed(it.e);
			hide();
			area.dispatchEvent(new Event('input'));
		};
		const search = () => {
			const caret = area.selectionStart;
			// « : » then two letters at least, after a space or at the start (never « 10:30 » nor an address)
			const m = area.value.slice(0, caret).match(/(?:^|\s):([\p{L}][\p{L}\p{N}_'-]{1,23})$/u);
			if (!m) {
				seq++;
				hide();
				return;
			}
			const mine = ++seq;
			emojiLoad().then(data => {
				if (mine !== seq) {
					return;
				}
				start = area.selectionStart - m[1].length - 1;
				found = emojiSearch(data, m[1], EMOJI_COLS);
				index = 0;
				draw();
			}).catch(hide);
		};
		area.addEventListener('input', search);
		area.addEventListener('blur', () => setTimeout(hide, 150));
		area.addEventListener('keydown', (e) => {
			if (box.hidden) {
				return;
			}
			if (['ArrowDown', 'ArrowUp', 'ArrowLeft', 'ArrowRight'].includes(e.key)) {
				e.preventDefault();
				const step = e.key === 'ArrowRight' || e.key === 'ArrowDown' ? 1 : found.length - 1;
				index = (index + step) % found.length;
				draw();
			} else if (e.key === 'Enter' || e.key === 'Tab') {
				e.preventDefault();
				// Only the choice: the field does not send (or save) on this Enter
				e.stopImmediatePropagation();
				choose(index);
			} else if (e.key === 'Escape') {
				escaped = true;
				hide();
			}
		});

		// ----- Picker of the button -----
		let picker = null;
		const closePicker = (focus) => {
			if (!picker || picker.box.hidden) {
				return;
			}
			picker.box.hidden = true;
			btn.setAttribute('aria-expanded', 'false');
			document.removeEventListener('mousedown', picker.outside, true);
			if (focus) {
				area.focus();
			}
		};
		const cellOf = (it) => {
			const b = el('button', 'dolitalk-emojicell', it.e);
			b.type = 'button';
			b.setAttribute('data-e', it.e);
			b.setAttribute('aria-label', it.name);
			b.tabIndex = -1;
			return b;
		};
		const buildPicker = () => {
			const p = { box: el('div', 'dolitalk-emojipicker') };
			p.box.setAttribute('role', 'dialog');
			p.box.setAttribute('aria-label', t('DoliTalkEmoji'));
			p.box.hidden = true;
			const top = el('div', 'dolitalk-emojitop');
			p.search = el('input', 'dolitalk-emojisearch');
			p.search.type = 'search';
			p.search.placeholder = t('DoliTalkEmojiSearch');
			p.search.setAttribute('aria-label', t('DoliTalkEmojiSearch'));
			p.search.autocomplete = 'off';
			top.appendChild(p.search);
			p.tabs = el('div', 'dolitalk-emojitabs');
			p.tabs.setAttribute('role', 'tablist');
			EMOJI_GROUPS.forEach(([id, key, ic]) => {
				const b = el('button', 'dolitalk-emojitab', ic);
				b.type = 'button';
				b.title = t(key);
				b.setAttribute('aria-label', t(key));
				b.setAttribute('role', 'tab');
				b.setAttribute('data-g', id);
				p.tabs.appendChild(b);
			});
			p.grid = el('div', 'dolitalk-emojigrid');
			p.foot = el('div', 'dolitalk-emojifoot');
			p.box.appendChild(top);
			p.box.appendChild(p.tabs);
			p.box.appendChild(p.grid);
			p.box.appendChild(p.foot);
			ui.panel.appendChild(p.box);
			const footDefault = () => {
				p.foot.textContent = '';
				p.foot.appendChild(el('span', 'opacitymedium', t('DoliTalkEmojiShiftHelp')));
			};
			const show = (e) => {
				const it = p.data && p.data.byChar.get(e);
				p.foot.textContent = '';
				p.foot.appendChild(el('span', 'dolitalk-emojifoot-big', e));
				p.foot.appendChild(el('strong', '', it ? it.name : ''));
			};
			p.draw = (query) => {
				p.grid.textContent = '';
				p.grid.scrollTop = 0;
				const q = String(query || '').trim();
				const section = (id, label, list) => {
					if (!list.length) {
						return;
					}
					const h = el('div', 'dolitalk-emojigroup', label);
					h.setAttribute('data-g', id);
					p.grid.appendChild(h);
					const cells = el('div', 'dolitalk-emojicells');
					list.forEach(it => cells.appendChild(cellOf(it)));
					p.grid.appendChild(cells);
				};
				if (q) {
					const hits = emojiSearch(p.data, q, 200);
					if (!hits.length) {
						p.grid.appendChild(el('div', 'dolitalk-emojinone opacitymedium', t('DoliTalkEmojiNone', q)));
					}
					section('search', t('DoliTalkEmojiResults'), hits);
				} else {
					section('recent', t('DoliTalkEmojiRecent'), emojiRecent().map(e => p.data.byChar.get(e) || { e, name: '' }));
					EMOJI_GROUPS.slice(1).forEach(([id, key]) => section(id, t(key), p.data.items.filter(it => it.g === id)));
				}
				p.tabs.hidden = !!q;
				const first = p.grid.querySelector('.dolitalk-emojicell');
				if (first) {
					first.tabIndex = 0;
				}
				markTab();
				footDefault();
			};
			const markTab = () => {
				let cur = 'recent';
				const top = p.grid.scrollTop + 6;
				p.grid.querySelectorAll('.dolitalk-emojigroup').forEach(h => {
					if (h.offsetTop - p.grid.offsetTop <= top) {
						cur = h.getAttribute('data-g');
					}
				});
				p.tabs.querySelectorAll('[data-g]').forEach(b => {
					const on = b.getAttribute('data-g') === cur;
					b.classList.toggle('dolitalk-emojitab-on', on);
					b.setAttribute('aria-selected', on ? 'true' : 'false');
				});
			};
			const pick = (b, keep) => {
				const e = b.getAttribute('data-e');
				emojiInsert(area, e);
				emojiUsed(e);
				if (keep) {
					// Shift: several in a row, the picker stays open
					b.focus();
				} else {
					closePicker(true);
				}
			};
			p.search.addEventListener('input', () => p.draw(p.search.value));
			p.search.addEventListener('keydown', (e) => {
				const first = p.grid.querySelector('.dolitalk-emojicell');
				if (e.key === 'ArrowDown' && first) {
					e.preventDefault();
					first.focus();
				} else if (e.key === 'Enter') {
					e.preventDefault();
					if (first && p.search.value.trim()) {
						pick(first, e.shiftKey);
					}
				}
			});
			p.tabs.addEventListener('click', (e) => {
				const b = e.target.closest('[data-g]');
				if (!b) {
					return;
				}
				const h = p.grid.querySelector('.dolitalk-emojigroup[data-g="' + b.getAttribute('data-g') + '"]');
				if (h) {
					p.grid.scrollTop = h.offsetTop - p.grid.offsetTop;
				}
			});
			p.grid.addEventListener('scroll', markTab, { passive: true });
			p.grid.addEventListener('click', (e) => {
				const b = e.target.closest('[data-e]');
				if (b) {
					pick(b, e.shiftKey);
				}
			});
			p.grid.addEventListener('mouseover', (e) => {
				const b = e.target.closest('[data-e]');
				if (b) {
					show(b.getAttribute('data-e'));
				}
			});
			p.grid.addEventListener('focusin', (e) => {
				const b = e.target.closest('[data-e]');
				if (b) {
					show(b.getAttribute('data-e'));
				}
			});
			// Arrows move in the grid, line by line (the cells of a line: same top)
			p.grid.addEventListener('keydown', (e) => {
				const b = e.target.closest('[data-e]');
				if (!b) {
					return;
				}
				const all = Array.from(p.grid.querySelectorAll('.dolitalk-emojicell'));
				const i = all.indexOf(b);
				let to = -1;
				if (e.key === 'ArrowRight') {
					to = i + 1;
				} else if (e.key === 'ArrowLeft') {
					to = i - 1;
				} else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
					const r = b.getBoundingClientRect();
					const cand = all.filter(c => {
						const cr = c.getBoundingClientRect();
						return e.key === 'ArrowDown' ? cr.top > r.top + 4 : cr.top < r.top - 4;
					});
					const line = e.key === 'ArrowDown' ? cand.filter(c => c.getBoundingClientRect().top === cand[0].getBoundingClientRect().top) : cand.filter(c => c.getBoundingClientRect().top === cand[cand.length - 1].getBoundingClientRect().top);
					let best = null;
					line.forEach(c => {
						if (!best || Math.abs(c.getBoundingClientRect().left - r.left) < Math.abs(best.getBoundingClientRect().left - r.left)) {
							best = c;
						}
					});
					if (best) {
						to = all.indexOf(best);
					} else if (e.key === 'ArrowUp') {
						e.preventDefault();
						p.search.focus();
						return;
					}
				} else if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					pick(b, e.shiftKey);
					return;
				}
				if (to >= 0 && to < all.length) {
					e.preventDefault();
					all[to].focus();
					all[to].scrollIntoView({ block: 'nearest' });
				}
			});
			p.box.addEventListener('keydown', (e) => {
				if (e.key === 'Escape') {
					e.preventDefault();
					e.stopPropagation();
					// Its release reaches the field: read by wasOpen(), the panel stays open
					escaped = true;
					closePicker(true);
				}
			});
			// Escape is handled on its release by the panel: kept in the picker
			p.box.addEventListener('keyup', (e) => {
				if (e.key === 'Escape') {
					e.stopPropagation();
				}
			});
			p.outside = (e) => {
				if (!p.box.contains(e.target) && !btn.contains(e.target)) {
					closePicker(false);
				}
			};
			return p;
		};
		const openPicker = async () => {
			if (!picker) {
				picker = buildPicker();
			}
			picker.box.hidden = false;
			btn.setAttribute('aria-expanded', 'true');
			emojiPlace(picker.box, ui.field, 340);
			document.addEventListener('mousedown', picker.outside, true);
			picker.search.value = '';
			picker.grid.textContent = '';
			picker.foot.textContent = '';
			if (!picker.data) {
				picker.grid.appendChild(el('div', 'dolitalk-emojinone opacitymedium', t('DoliTalkLoading')));
			}
			try {
				picker.data = await emojiLoad();
			} catch (e) {
				picker.grid.textContent = '';
				picker.grid.appendChild(el('div', 'dolitalk-emojinone opacitymedium', t('DoliTalkEmojiUnavailable')));
				return;
			}
			if (picker.box.hidden) {
				return;
			}
			picker.draw('');
			// On a phone the keyboard would hide the picker: the search gets the focus on a computer only
			if (window.innerWidth > SMALL) {
				picker.search.focus();
			}
		};
		if (btn) {
			btn.addEventListener('click', () => {
				if (picker && !picker.box.hidden) {
					closePicker(true);
				} else {
					hide();
					openPicker();
				}
			});
		}

		return {
			open: () => !box.hidden,
			/** Escape just closed the list (read once by the release of the key) */
			wasOpen: () => {
				const was = escaped;
				escaped = false;
				return was;
			},
			/** Text sent: a smiley typed at its very end is turned too */
			finish: (text) => (!S.prefs.emoji.smileys ? text : text.replace(/(^|\s)(\S{2,4})$/, (x, sp, tok) => (Object.prototype.hasOwnProperty.call(SMILEYS, tok) ? sp + SMILEYS[tok] : x))),
			reset: () => {
				last = null;
				hide();
				closePicker(false);
			},
		};
	}
	/** Section « Emojis » of the settings */
	function renderEmojiSettings(side) {
		if (!can.messaging) {
			return;
		}
		const box = el('div', 'dolitalk-emojiset');
		box.appendChild(el('p', 'dolitalk-setlabel', t('DoliTalkEmoji')));
		const row = el('label', 'dolitalk-setrow');
		const check = el('input');
		check.type = 'checkbox';
		check.checked = !!S.prefs.emoji.smileys;
		check.addEventListener('change', () => {
			S.prefs.emoji.smileys = check.checked ? 1 : 0;
			saveEmoji();
		});
		row.appendChild(check);
		row.appendChild(el('span', '', t('DoliTalkEmojiSmileysOn')));
		box.appendChild(row);
		box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkEmojiSmileysHelp')));
		side.appendChild(box);
	}

	// ---------- Reactions and files (lot T4b) ----------

	function sizeText(bytes) {
		const b = parseInt(bytes, 10) || 0;
		if (b < 1024) {
			return t('DoliTalkSizeB', b);
		}
		if (b < 1024 * 1024) {
			return t('DoliTalkSizeKb', Math.round(b / 1024));
		}
		return t('DoliTalkSizeMb', (b / 1024 / 1024).toLocaleString([], { maximumFractionDigits: b < 10 * 1024 * 1024 ? 1 : 0 }));
	}
	/** Address of a file of the conversation: the server checks the conversation again before sending it */
	function fileUrl(conv, f, thumb) {
		const q = new URLSearchParams(Object.assign({ action: 'file' }, target(conv), { file: f.id }));
		if (thumb) {
			q.append('thumb', '1');
		}
		return url + '?' + q.toString();
	}
	function fileIcon(f) {
		const n = String(f.name || '').toLowerCase();
		if (/\.pdf$/.test(n)) {
			return 'fa-file-pdf';
		}
		if (/\.(docx?|odt|rtf)$/.test(n)) {
			return 'fa-file-word';
		}
		if (/\.(xlsx?|ods|csv)$/.test(n)) {
			return 'fa-file-excel';
		}
		if (/\.(zip|rar|7z|gz|tar)$/.test(n)) {
			return 'fa-file-archive';
		}
		if (/\.(png|jpe?g|gif|webp|bmp|svg|tiff?)$/.test(n)) {
			return 'fa-file-image';
		}
		return 'fa-file';
	}
	/** Files of a message: images as thumbnails, other files as cards; a click shows them in the viewer (openFile) */
	function filesOf(conv, files) {
		const box = el('div', 'dolitalk-files');
		const images = files.filter(f => f.image);
		// A plain click opens the viewer, Ctrl or middle click keeps the link of the browser (new tab)
		const plain = e => e.button === 0 && !e.ctrlKey && !e.metaKey && !e.shiftKey && !e.altKey;
		if (images.length) {
			const grid = el('div', 'dolitalk-images dolitalk-images-' + Math.min(images.length, 3));
			images.forEach((f, i) => {
				const a = el('a', 'dolitalk-image');
				a.href = fileUrl(conv, f, false);
				a.target = '_blank';
				a.rel = 'noopener';
				a.title = f.name;
				a.addEventListener('click', (e) => {
					if (plain(e)) {
						e.preventDefault();
						openFile(conv, images, i);
					}
				});
				const img = el('img');
				img.src = fileUrl(conv, f, true);
				img.alt = f.name;
				img.loading = 'lazy';
				// An image that arrives after the drawing keeps the end of the conversation in view
				img.addEventListener('load', () => {
					const list = ui.list;
					if (list.contains(img) && list.scrollHeight - list.scrollTop - list.clientHeight < img.clientHeight + 80) {
						list.scrollTop = list.scrollHeight;
					}
				});
				a.appendChild(img);
				grid.appendChild(a);
			});
			box.appendChild(grid);
		}
		files.filter(f => !f.image).forEach(f => {
			const card = el('div', 'dolitalk-filecard');
			const open = el('a', 'dolitalk-fileopen');
			open.href = fileUrl(conv, f, false);
			open.title = t('DoliTalkOpenFile', f.name);
			const ic = icon(fileIcon(f));
			ic.classList.add('dolitalk-fileicon');
			open.appendChild(ic);
			const txt = el('span', 'dolitalk-filetxt');
			txt.appendChild(el('span', 'dolitalk-filename', f.name));
			txt.appendChild(el('span', 'dolitalk-filesize opacitymedium', sizeText(f.size)));
			open.appendChild(txt);
			const dl = el('a', 'dolitalk-filedl');
			dl.href = fileUrl(conv, f, false);
			dl.setAttribute('download', f.name);
			dl.title = t('DoliTalkDownload', f.name);
			dl.setAttribute('aria-label', dl.title);
			dl.appendChild(icon('fa-download'));
			open.addEventListener('click', (e) => {
				if (plain(e)) {
					e.preventDefault();
					openFile(conv, [f], 0, () => dl.click());
				}
			});
			card.appendChild(open);
			card.appendChild(dl);
			box.appendChild(card);
		});
		return box;
	}

	// ---------- Viewer of the files ----------

	/** Viewers of other modules per file (hook dolitalkFileViewers), asked once */
	const viewersCache = new Map();
	function viewersOf(conv, f) {
		const k = (conv.id || conv.element + conv.objectId) + ':' + f.id;
		if (!viewersCache.has(k)) {
			viewersCache.set(k, DEVICE ? Promise.resolve([]) : call('viewers', Object.assign(target(conv), { file: f.id }))
				.then(r => r.viewers || [], () => []));
		}
		return viewersCache.get(k);
	}
	function isPdf(f) {
		return /\.pdf$/i.test(String(f.name || ''));
	}
	/** Address of the file shown by the browser itself: an image, or a PDF asked inline */
	function inlineUrl(conv, f) {
		return fileUrl(conv, f, false) + (isPdf(f) ? '&inline=1' : '');
	}
	/**
	 * Show a file over the page: the first viewer of another module (DocStudio...) when one answers, else the image,
	 * else the PDF in the viewer of the browser; anything else goes to fallback (download)
	 * @param {object}   conv     Conversation
	 * @param {object[]} files    Files that the arrows go through (the images of the message)
	 * @param {number}   index    File shown first
	 * @param {Function} fallback Nothing can show the file
	 */
	async function openFile(conv, files, index, fallback) {
		const f = files[index];
		const viewers = await viewersOf(conv, f);
		// On a phone, the browser often downloads a PDF instead of showing it in a page
		const native = f.image || (isPdf(f) && !DEVICE);
		if (!viewers.length && !native) {
			if (fallback) {
				fallback();
			}
			return;
		}
		const v = fileViewer();
		v.show(conv, files, index, viewers);
	}
	let viewerUi = null;
	function fileViewer() {
		if (viewerUi) {
			return viewerUi;
		}
		const dialog = el('dialog', 'dolitalk-viewer');
		const bar = el('div', 'dolitalk-viewer-bar');
		const name = el('span', 'dolitalk-viewer-name');
		const pick = el('select', 'dolitalk-viewer-pick');
		pick.setAttribute('aria-label', t('DoliTalkOpenWith'));
		const tab = el('a', 'dolitalk-hbtn dolitalk-viewer-tab');
		tab.target = '_blank';
		tab.rel = 'noopener';
		tab.title = t('DoliTalkOpenInTab');
		tab.setAttribute('aria-label', tab.title);
		tab.appendChild(icon('fa-external-link-alt'));
		const dl = el('a', 'dolitalk-hbtn dolitalk-viewer-dl');
		dl.appendChild(icon('fa-download'));
		const close = iconButton('dolitalk-hbtn dolitalk-viewer-close', 'fa-times', t('DoliTalkClose'));
		bar.appendChild(name);
		bar.appendChild(pick);
		bar.appendChild(tab);
		bar.appendChild(dl);
		bar.appendChild(close);
		const stage = el('div', 'dolitalk-viewer-stage');
		const prev = iconButton('dolitalk-viewer-nav dolitalk-viewer-prev', 'fa-chevron-left', t('DoliTalkPrevious'));
		const next = iconButton('dolitalk-viewer-nav dolitalk-viewer-next', 'fa-chevron-right', t('DoliTalkNext'));
		dialog.appendChild(bar);
		dialog.appendChild(stage);
		dialog.appendChild(prev);
		dialog.appendChild(next);
		document.body.appendChild(dialog);

		const st = { conv: null, files: [], index: 0, viewers: [] };
		function fill(viewer) {
			const f = st.files[st.index];
			stage.textContent = '';
			let shown;
			if (viewer) {
				shown = el('iframe', 'dolitalk-viewer-frame');
				shown.src = viewer.url;
				shown.title = f.name;
				tab.href = viewer.url.replace(/([?&])embed=2(&|$)/, '$1').replace(/[?&]$/, '');
			} else if (f.image) {
				shown = el('img', 'dolitalk-viewer-img');
				shown.src = fileUrl(st.conv, f, false);
				shown.alt = f.name;
				tab.href = shown.src;
			} else {
				shown = el('iframe', 'dolitalk-viewer-frame');
				shown.src = inlineUrl(st.conv, f);
				shown.title = f.name;
				tab.href = shown.src;
			}
			stage.appendChild(shown);
		}
		async function showIndex(i) {
			st.index = i;
			const f = st.files[i];
			name.textContent = f.name;
			dialog.setAttribute('aria-label', f.name);
			dl.href = fileUrl(st.conv, f, false);
			dl.setAttribute('download', f.name);
			dl.title = t('DoliTalkDownload', f.name);
			dl.setAttribute('aria-label', dl.title);
			prev.hidden = next.hidden = st.files.length < 2;
			st.viewers = i === st.first ? st.viewers : await viewersOf(st.conv, f);
			st.first = -1;
			pick.textContent = '';
			st.viewers.forEach((v, k) => {
				const o = el('option', '', v.label);
				o.value = String(k);
				pick.appendChild(o);
			});
			// The choice only when there is one: the first viewer is the one of the user, else of the administrator
			pick.hidden = st.viewers.length < 2;
			fill(st.viewers[0] || null);
		}
		function step(d) {
			if (st.files.length > 1) {
				showIndex((st.index + d + st.files.length) % st.files.length);
			}
		}
		pick.addEventListener('change', () => fill(st.viewers[parseInt(pick.value, 10)] || null));
		close.addEventListener('click', () => dialog.close());
		prev.addEventListener('click', () => step(-1));
		next.addEventListener('click', () => step(1));
		dialog.addEventListener('keydown', (e) => {
			if ((e.key === 'ArrowLeft' || e.key === 'ArrowRight') && e.target.tagName !== 'SELECT') {
				e.preventDefault();
				step(e.key === 'ArrowLeft' ? -1 : 1);
			}
		});
		// A click on the dark around the file closes
		dialog.addEventListener('click', (e) => {
			if (e.target === dialog || e.target === stage) {
				dialog.close();
			}
		});
		// Nothing keeps loading once closed (a video, a large PDF)
		dialog.addEventListener('close', () => {
			stage.textContent = '';
		});
		viewerUi = {
			show(conv, files, index, viewers) {
				st.conv = conv;
				st.files = files;
				st.viewers = viewers;
				st.first = index;
				if (!dialog.open) {
					dialog.showModal();
				}
				showIndex(index);
				close.focus();
			},
		};
		return viewerUi;
	}
	/** Reactions under a bubble: emoji and number, his own one stressed, the names on hover */
	function reactionsOf(conv, m) {
		const box = el('div', 'dolitalk-reactions');
		Object.keys(m.reactions).forEach(code => {
			const users = m.reactions[code] || [];
			if (!REACTIONS[code] || !users.length) {
				return;
			}
			const mine = users.includes(me);
			const b = el('button', 'dolitalk-reaction' + (mine ? ' dolitalk-reaction-mine' : ''));
			b.type = 'button';
			b.setAttribute('data-act', 'reacttoggle');
			b.setAttribute('data-r', code);
			b.setAttribute('aria-pressed', mine ? 'true' : 'false');
			const names = users.map(u => (u === me ? t('DoliTalkMe') : (conv.authors[u] || person(u)).name)).join(', ');
			b.title = names;
			b.setAttribute('aria-label', REACTIONS[code] + ' ' + names);
			b.appendChild(el('span', 'dolitalk-reaction-emoji', REACTIONS[code]));
			if (users.length > 1) {
				b.appendChild(el('span', 'dolitalk-reaction-n', String(users.length)));
			}
			box.appendChild(b);
		});
		return box;
	}
	let reactPick = null;
	function closeReactPick() {
		if (reactPick) {
			reactPick.remove();
			reactPick = null;
		}
	}
	/** The six reactions over a message (like WhatsApp: no picker of emojis) */
	function openReactPick(row, id) {
		const again = reactPick && reactPick.getAttribute('data-for') === String(id);
		closeReactPick();
		if (again) {
			return;
		}
		const conv = S.conv;
		const m = conv.messages.get(id);
		const mine = m && m.reactions ? Object.keys(m.reactions).find(k => m.reactions[k].includes(me)) : '';
		const pick = el('div', 'dolitalk-reactpick');
		pick.setAttribute('role', 'group');
		pick.setAttribute('aria-label', t('DoliTalkReact'));
		pick.setAttribute('data-for', String(id));
		Object.keys(REACTIONS).forEach(code => {
			const b = el('button', 'dolitalk-reactopt' + (mine === code ? ' dolitalk-reactopt-on' : ''), REACTIONS[code]);
			b.type = 'button';
			b.setAttribute('data-act', 'reactpick');
			b.setAttribute('data-r', code);
			b.title = t('DoliTalkReaction_' + code);
			b.setAttribute('aria-label', b.title);
			pick.appendChild(b);
		});
		row.appendChild(pick);
		reactPick = pick;
		pick.querySelector('button').focus();
	}
	document.addEventListener('pointerdown', (e) => {
		if (reactPick && !e.target.closest('.dolitalk-reactpick') && !e.target.closest('[data-act="react"]')) {
			closeReactPick();
		}
	}, true);
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Escape' && reactPick) {
			closeReactPick();
		}
	});
	async function react(conv, id, code) {
		// Shown at once, set right by the answer
		const m = conv.messages.get(id);
		if (m) {
			const was = m.reactions || {};
			const next = {};
			Object.keys(was).forEach(k => {
				const users = was[k].filter(u => u !== me);
				if (users.length) {
					next[k] = users;
				}
			});
			if (code) {
				next[code] = (next[code] || []).concat([me]);
			}
			m.reactions = next;
			renderMessages(false);
		}
		try {
			const r = await call('react', Object.assign(target(conv), { msg: id, r: code }), true);
			take(conv, r);
		} catch (e) {
			fail(e);
			await reloadOne(conv, id).catch(() => {});
		}
		if (S.conv === conv) {
			renderMessages(false);
		}
	}
	/** Files chosen (clip, drop, paste): checked here first (number, size), sent with the next message */
	function addFiles(files) {
		const conv = S.conv;
		if (!conv || !files.length || UPLOAD_MAX_KB <= 0) {
			return;
		}
		const tooBig = files.filter(f => f.size > UPLOAD_MAX_KB * 1024);
		if (tooBig.length) {
			fail({ code: 'too_big' });
		}
		files = files.filter(f => f.size <= UPLOAD_MAX_KB * 1024);
		if (conv.pending.length + files.length > MAX_FILES) {
			fail({ code: 'too_many' });
			files = files.slice(0, Math.max(0, MAX_FILES - conv.pending.length));
		}
		files.forEach(f => {
			// A pasted screenshot has no useful name
			if (!f.name || f.name === 'image.png') {
				const d = new Date();
				const stamp = d.getFullYear() + String(d.getMonth() + 1).padStart(2, '0') + String(d.getDate()).padStart(2, '0') + '-' + String(d.getHours()).padStart(2, '0') + String(d.getMinutes()).padStart(2, '0') + String(d.getSeconds()).padStart(2, '0');
				f = new File([f], t('DoliTalkScreenshot') + '-' + stamp + '.png', { type: f.type || 'image/png' });
			}
			conv.pending.push(f);
		});
		renderTray();
		ui.input.focus();
	}
	/** Files waiting above the field: a thumbnail for images, the name and the size, a cross */
	function renderTray() {
		const tray = ui.tray;
		const conv = S.conv;
		tray.querySelectorAll('img').forEach(img => URL.revokeObjectURL(img.src));
		tray.textContent = '';
		const list = conv && !ui.form.hidden ? conv.pending : [];
		tray.hidden = !list.length;
		list.forEach((f, i) => {
			const chip = el('div', 'dolitalk-trayfile');
			if (/^image\/(png|jpe?g|gif|webp)$/.test(f.type)) {
				const img = el('img');
				img.src = URL.createObjectURL(f);
				img.alt = '';
				chip.appendChild(img);
			} else {
				const ic = icon(fileIcon(f));
				ic.classList.add('dolitalk-fileicon');
				chip.appendChild(ic);
			}
			const txt = el('span', 'dolitalk-filetxt');
			txt.appendChild(el('span', 'dolitalk-filename', f.name));
			txt.appendChild(el('span', 'dolitalk-filesize opacitymedium', sizeText(f.size)));
			chip.appendChild(txt);
			const x = iconButton('dolitalk-hbtn dolitalk-trayx', 'fa-times', t('DoliTalkUnattach', f.name));
			x.addEventListener('click', () => {
				conv.pending.splice(i, 1);
				renderTray();
				ui.input.focus();
			});
			chip.appendChild(x);
			tray.appendChild(chip);
		});
	}

	// ---------- DoliTalk in the application of the module Inbox (0.18.0) ----------

	/** Icon of its space in the rail of Inbox: drawn with strokes, as the icons of Inbox (Tabler message-circle, MIT) */
	const INBOX_ICON = '<svg class="ibx-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
		+ '<path d="M3 20l1.3 -3.9c-2.324 -3.437 -1.426 -7.872 2.1 -10.374c3.526 -2.501 8.59 -2.296 11.845 .48c3.255 2.777 3.695 7.266 1.029 10.501c-2.666 3.235 -7.615 4.215 -11.574 2.293l-4.7 1"/></svg>';
	/**
	 * A space of Inbox, its icon above the switch of the theme: the panel fills it and is open while it is shown.
	 * Leaving the space closes it (unread counted, nothing marked as read, sounds as with the bubble closed).
	 */
	function startEmbed() {
		const I = Dolibarr.tools.inbox;
		if (!I || typeof I.registerSpace !== 'function') {
			return;
		}
		document.documentElement.classList.add('dolitalk-embedhtml');
		S.embedOn = true;
		I.registerSpace({
			id: 'dolitalk',
			label: () => 'DoliTalk',
			place: 'tools',
			iconHtml: INBOX_ICON,
			render(box) {
				if (ui.root.parentElement !== box) {
					box.appendChild(ui.root);
				}
				// Asked before the space was shown: a screen (menu of the icon) or a conversation (a head)
				const screen = S.embedScreen;
				const conv = S.embedConv;
				S.embedScreen = '';
				S.embedConv = null;
				const then = () => {
					if (conv) {
						openConv(conv);
					} else if (screen) {
						selectTab(screen);
					}
				};
				if (!S.open) {
					toggle(true).then(then);
				} else if (conv || screen) {
					then();
				} else {
					layout();
				}
			},
			menu: embedMenu,
			destroy() {
				S.embedOn = false;
				if (S.open) {
					toggle(false);
				}
				ui.root.remove();
				dock.remove();
			},
		});
		// The heads (portraits of who writes, the preview of his message) in the rail above its icon, out of the
		// space: seen from the mail as beside the bubble on the pages of Dolibarr
		const dock = el('div', 'dolitalk-root dolitalk-headsdock');
		dock.appendChild(ui.headsBox);
		document.body.appendChild(dock);
		S.headsDock = dock;
		placeHeadsDock();
		window.addEventListener('resize', placeHeadsDock);
		renderCounts();
		window.addEventListener('hashchange', () => {
			if (S.embedOn && S.open && I.route().space !== 'dolitalk') {
				toggle(false);
			}
		});
		// The space follows the window and the panes of Inbox
		if (window.ResizeObserver) {
			new ResizeObserver(() => {
				if (S.open) {
					layout();
				}
			}).observe(ui.root);
		}
		// Asked at #/dolitalk (reload, link): DoliTalk starts after the first drawing of Inbox
		if (I.route().space === 'dolitalk') {
			I.go(location.hash);
		}
	}
	/** The heads in the rail of Inbox, above the icon of DoliTalk, from the bottom upwards */
	function placeHeadsDock() {
		const dock = S.headsDock;
		if (!dock) {
			return;
		}
		const icon = document.querySelector('.ibx-rail [data-space="dolitalk"]');
		const rail = icon ? icon.closest('.ibx-rail') : null;
		const rr = rail ? rail.getBoundingClientRect() : null;
		// A rail laid out as a bar (narrow window): no heads, as on a phone
		dock.hidden = !icon || !rr || !S.embedOn || rr.width > rr.height;
		if (dock.hidden) {
			return;
		}
		// In the rail, centred, just above the icon
		const r = icon.getBoundingClientRect();
		dock.style.left = Math.round(rr.left + (rr.width - 32) / 2) + 'px';
		dock.style.bottom = Math.round(window.innerHeight - r.top + 6) + 'px';
	}
	/** A screen of DoliTalk (settings, status) in its space */
	function openEmbedScreen(screen) {
		const I = Dolibarr.tools.inbox;
		if (S.open && I.route().space === 'dolitalk') {
			selectTab(screen);
			return;
		}
		S.embedScreen = screen;
		I.go('#/dolitalk');
	}
	/** Menu of its icon in the rail, drawn by Inbox (right click, Menu key, long press) */
	function embedMenu() {
		const busy = quiet() && S.me.s === 'busy';
		const soundsOn = !!S.prefs.sounds.on;
		return [
			{ header: 'DoliTalk' },
			anyUnread() ? { label: t('DoliTalkReadAll'), icon: 'mark-read', run: () => readAll() } : null,
			{ label: t(busy ? 'DoliTalkStopBusy' : 'DoliTalkBusyHour'), icon: busy ? 'bell' : 'bell-off', run: () => chooseStatus(busy ? '' : 'busy', busy ? '0' : '60', S.me.m || '', '0') },
			{ label: t('DoliTalkChangeStatus'), icon: 'user-circle', run: () => openEmbedScreen('status') },
			{ label: t(soundsOn ? 'DoliTalkSoundsMute' : 'DoliTalkSoundsUnmute'), icon: soundsOn ? 'bell-off' : 'bell', run: () => {
				S.prefs.sounds.on = soundsOn ? 0 : 1;
				saveSounds();
			} },
			{ sep: true },
			{ label: t('DoliTalkSettings'), icon: 'settings', run: () => openEmbedScreen('settings') },
			{ label: t('DoliTalkInboxRemove'), icon: 'logout', run: () => removeFromInbox() },
		];
	}
	/** Taken away from Inbox, for this user: confirmed by the window of Inbox, back with the settings of DoliTalk */
	async function removeFromInbox() {
		const I = Dolibarr.tools.inbox;
		const yes = await I.confirmDialog({ title: t('DoliTalkInboxRemoveTitle'), text: t('DoliTalkInboxRemoveText'), confirm: t('DoliTalkInboxRemoveConfirm') });
		if (!yes) {
			return;
		}
		await saveInbox({ on: 0 });
		I.unregisterSpace('dolitalk');
	}
	function saveInbox(change) {
		Object.assign(S.prefs.inbox, change);
		return call('prefs', { name: 'inbox', value: JSON.stringify(S.prefs.inbox) }, true).catch(fail);
	}
	/** Settings « Inbox », when the module Inbox is there: shown in it, the number of unread on its icon */
	function renderInboxSettings(side) {
		if (!INBOX || !can.messaging) {
			return;
		}
		const p = S.prefs.inbox;
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkInbox')));
		const showRow = el('label', 'dolitalk-setrow');
		const show = el('input');
		show.type = 'checkbox';
		show.checked = !!p.on;
		showRow.appendChild(show);
		showRow.appendChild(el('span', '', t('DoliTalkInboxShow')));
		side.appendChild(showRow);
		const countRow = el('label', 'dolitalk-setrow');
		const count = el('input');
		count.type = 'checkbox';
		count.checked = !!p.count;
		count.disabled = !p.on;
		countRow.appendChild(count);
		countRow.appendChild(el('span', '', t('DoliTalkInboxCount')));
		side.appendChild(countRow);
		side.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkInboxHelp')));
		show.addEventListener('change', () => {
			count.disabled = !show.checked;
			saveInbox({ on: show.checked ? 1 : 0 });
			// Inside Inbox: its space goes away at once (turned on again from a page of Dolibarr)
			if (EMBED && !show.checked) {
				Dolibarr.tools.inbox.unregisterSpace('dolitalk');
			}
		});
		count.addEventListener('change', () => {
			saveInbox({ count: count.checked ? 1 : 0 });
			renderCounts();
		});
	}

	// ---------- Installable application (lot T6a) ----------

	/** Install offered by the browser (Chrome, Edge, Android) on the application page */
	let installPrompt = null;
	if (APP) {
		window.addEventListener('beforeinstallprompt', (e) => {
			e.preventDefault();
			installPrompt = e;
			renderAppBanner();
			if (ui && S.tab === 'settings') {
				renderSide();
			}
		});
		window.addEventListener('appinstalled', () => {
			installPrompt = null;
			renderAppBanner();
		});
	}
	function standalone() {
		return window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
	}
	function onIos() {
		return /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
	}
	function onAndroid() {
		return /Android/i.test(navigator.userAgent);
	}
	/**
	 * How to install when the browser offers nothing here: not in HTTPS (never installable), browser of another
	 * application on Android, Safari of iOS (no offer by the page), Chrome of Android (the offer may never come: refused
	 * once, or not enough use of the page yet)
	 *
	 * @return {string} Key of the help, '' when nothing to say
	 */
	function installHelp() {
		if (!window.isSecureContext) {
			return 'DoliTalkInstallHttps';
		}
		if (onAndroid() && /; wv\)/.test(navigator.userAgent)) {
			// Browser of another application (a QR code scanner): Chrome only installs
			return 'DoliTalkInAppBrowser';
		}
		return onIos() ? 'DoliTalkInstallIos' : (onAndroid() ? 'DoliTalkInstallAndroid' : '');
	}
	/** The application in a window of its own (installed or not, the browser decides) */
	function openApp() {
		const w = window.open(APP_URL, 'dolitalk-app', 'popup,width=1000,height=720');
		if (w) {
			w.focus();
		}
	}
	async function install() {
		if (!installPrompt) {
			return;
		}
		installPrompt.prompt();
		await installPrompt.userChoice.catch(() => null);
		installPrompt = null;
		renderAppBanner();
		if (S.tab === 'settings') {
			renderSide();
		}
	}
	/** Unread count on the icon of the installed application (Badging API: Windows, Android, macOS, some Linux desktops) */
	function appBadge(n) {
		try {
			if (n > 0 && navigator.setAppBadge) {
				navigator.setAppBadge(n).catch(() => {});
			} else if (navigator.clearAppBadge) {
				navigator.clearAppBadge().catch(() => {});
			}
		} catch (e) {
			// Not offered by this browser
		}
	}
	function startApp() {
		document.documentElement.classList.add('dolitalk-apphtml');
		ui.root.classList.add('dolitalk-app');
		swRegister().catch(() => null);
		toggle(true);
		renderAppBanner();
		window.addEventListener('resize', () => layout());
		// Opened by a notification on a conversation (app.php?c=), or told so by the worker when already open
		const first = parseInt(ctx('openConv', 0), 10) || 0;
		if (first) {
			history.replaceState(null, '', window.location.pathname);
			openFromNotice(first);
		}
		if ('serviceWorker' in navigator) {
			navigator.serviceWorker.addEventListener('message', (e) => {
				const d = e.data || {};
				if (d.type === 'webpush:click' && d.url) {
					const c = parseInt(new URL(d.url, window.location.href).searchParams.get('c'), 10) || 0;
					if (c) {
						openFromNotice(c);
					}
				}
			});
		}
	}
	async function openFromNotice(c) {
		if (!S.summaryLoaded) {
			await refreshSummary(false).catch(() => {});
		}
		if (summaryEntry(c)) {
			openEntry(c);
		}
	}
	/**
	 * On a phone, in the browser (not installed yet): how to put DoliTalk on the home screen. The button of the browser
	 * on Android; the steps on an iPhone (Share, then « Add to Home Screen »). Closed for good by its cross.
	 */
	function renderAppBanner() {
		// The browser may offer the install before the panel is built: drawn at the start then
		if (!ui) {
			return;
		}
		let bar = ui.panel.querySelector('.dolitalk-appbanner');
		const dismissed = local(store + '-appbanner', '') === '1';
		// Without the offer of the browser: on a phone only, its help (a computer has the button of its address bar)
		const show = APP && !standalone() && !dismissed && (installPrompt || ((onIos() || onAndroid()) && installHelp() !== ''));
		if (!show) {
			if (bar) {
				bar.remove();
			}
			return;
		}
		if (!bar) {
			bar = el('div', 'dolitalk-appbanner');
			bar.setAttribute('role', 'region');
			ui.panel.insertBefore(bar, ui.tabs);
		}
		bar.textContent = '';
		const img = el('img', 'dolitalk-appbanner-icon');
		img.src = String(ctx('scope', '')) + 'img/app-192.png';
		img.alt = '';
		bar.appendChild(img);
		const txt = el('div', 'dolitalk-appbanner-text');
		// A phone: its home screen; a computer: a window of its own and its icon in the task bar
		const phone = window.innerWidth <= SMALL || onIos();
		txt.appendChild(el('strong', '', t(phone ? 'DoliTalkInstallTitle' : 'DoliTalkInstallHere')));
		txt.appendChild(el('span', '', t(!installPrompt ? installHelp() : (phone ? 'DoliTalkInstallHelp' : 'DoliTalkInstallHelpDesktop'))));
		bar.appendChild(txt);
		if (installPrompt) {
			const b = el('button', 'dolitalk-btn dolitalk-btn-primary dolitalk-btn-small', t('DoliTalkInstall'));
			b.type = 'button';
			b.addEventListener('click', install);
			bar.appendChild(b);
		}
		const x = iconButton('dolitalk-hbtn dolitalk-appbanner-x', 'fa-times', t('DoliTalkClose'));
		x.addEventListener('click', () => {
			local(store + '-appbanner', '', '1');
			renderAppBanner();
		});
		bar.appendChild(x);
	}
	/** Preview of the new messages beside the portraits: for which conversations, and the ones taken out */
	function renderPreviewSettings(side) {
		if (!can.messaging) {
			return;
		}
		const p = S.prefs.preview;
		const box = el('div', 'dolitalk-previewset');
		box.setAttribute('role', 'radiogroup');
		box.setAttribute('aria-label', t('DoliTalkPreview'));
		box.appendChild(el('p', 'dolitalk-setlabel', t('DoliTalkPreview')));
		[['all', 'DoliTalkPreviewAll'], ['direct', 'DoliTalkPreviewDirect'], ['never', 'DoliTalkPreviewNever']].forEach(([mode, key]) => {
			const row = el('label', 'dolitalk-setrow');
			const radio = el('input');
			radio.type = 'radio';
			radio.name = 'dolitalk-preview';
			radio.value = mode;
			radio.checked = p.mode === mode;
			radio.addEventListener('change', () => {
				p.mode = mode;
				savePreview();
				renderHeads(false);
			});
			row.appendChild(radio);
			row.appendChild(el('span', '', t(key)));
			box.appendChild(row);
		});
		box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkPreviewHelp')));
		// Taken out from their bubble: each one can come back
		const off = (p.off || []).map(id => summaryEntry(id)).filter(Boolean);
		if (off.length) {
			box.appendChild(el('p', 'dolitalk-setlabel', t('DoliTalkPreviewOffList')));
			off.forEach(c => {
				const row = el('div', 'dolitalk-setrow dolitalk-previewoff');
				row.appendChild(el('span', '', c.type === 'direct' ? person(c.with).name : c.label));
				const back = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small', t('DoliTalkPreviewBack'));
				back.type = 'button';
				back.addEventListener('click', () => {
					p.off = p.off.filter(id => id !== c.id);
					savePreview();
					row.remove();
					renderHeads(false);
				});
				row.appendChild(back);
				box.appendChild(row);
			});
		}
		side.appendChild(box);
	}
	/** Section « Application » of the settings */
	function renderAppSettings(side) {
		if (!APP_URL || !can.messaging) {
			return;
		}
		side.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkApplication')));
		const acts = el('div', 'dolitalk-setacts');
		const button = (ic, key, fn) => {
			const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
			b.type = 'button';
			b.appendChild(icon(ic));
			b.appendChild(el('span', '', t(key)));
			b.addEventListener('click', fn);
			acts.appendChild(b);
		};
		if (!APP) {
			button('fa-external-link-alt', 'DoliTalkOpenApp', openApp);
		} else if (installPrompt) {
			button('fa-download', 'DoliTalkInstallHere', install);
		}
		if (QR) {
			button('fa-mobile-alt', 'DoliTalkPhone', () => selectTab('phone'));
		}
		side.appendChild(acts);
		const help = APP ? (standalone() ? 'DoliTalkAppInstalled' : (installPrompt ? 'DoliTalkAppHelpHere' : (installHelp() || 'DoliTalkAppHelpHere'))) : 'DoliTalkAppHelp';
		side.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t(help)));
	}
	/** QR code drawn from the cells sent by the server (TCPDF2DBarcode of Dolibarr): no image, no HTML from the server */
	function drawQr(box, r) {
		box.textContent = '';
		const n = r.size;
		const ns = 'http://www.w3.org/2000/svg';
		const svg = document.createElementNS(ns, 'svg');
		svg.setAttribute('viewBox', '-2 -2 ' + (n + 4) + ' ' + (n + 4));
		svg.setAttribute('role', 'img');
		svg.setAttribute('aria-label', t('DoliTalkQrLabel'));
		svg.setAttribute('shape-rendering', 'crispEdges');
		const bg = document.createElementNS(ns, 'rect');
		bg.setAttribute('x', '-2');
		bg.setAttribute('y', '-2');
		bg.setAttribute('width', String(n + 4));
		bg.setAttribute('height', String(n + 4));
		bg.setAttribute('fill', '#fff');
		svg.appendChild(bg);
		let d = '';
		r.rows.forEach((row, y) => {
			for (let x = 0; x < row.length; x++) {
				if (row[x] === '1') {
					d += 'M' + x + ' ' + y + 'h1v1h-1z';
				}
			}
		});
		const path = document.createElementNS(ns, 'path');
		path.setAttribute('d', d);
		path.setAttribute('fill', '#000');
		svg.appendChild(path);
		box.appendChild(svg);
	}
	/**
	 * Install on his phone. With the trusted devices of the brick (lot RT6b): a QR code of one use (5 minutes); the
	 * phone that scans it asks, this computer asks the user to accept it, and the phone then opens DoliTalk only,
	 * without any session of Dolibarr. Without them: the address of the application, the phone logs in as usual.
	 */
	async function renderPhone() {
		const side = ui.side;
		const pairing = PAIRING;
		const box = el('div', 'dolitalk-statusform dolitalk-phone');
		box.appendChild(el('p', 'dolitalk-sethelp', t(pairing ? 'DoliTalkPhoneIntroPair' : 'DoliTalkPhoneIntro')));
		const qr = el('div', 'dolitalk-qr');
		qr.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkLoading')));
		box.appendChild(qr);
		const state = el('p', 'dolitalk-sethelp dolitalk-pairinfo');
		state.setAttribute('role', 'status');
		box.appendChild(state);
		const steps = [['fa-android', 'fab', 'DoliTalkPhoneAndroid'], ['fa-apple', 'fab', 'DoliTalkPhoneIphone'], pairing ? ['fa-shield-alt', 'fas', 'DoliTalkPhonePaired'] : ['fa-sign-in-alt', 'fas', 'DoliTalkPhoneLogin']];
		const list = el('ul', 'dolitalk-phonesteps');
		steps.forEach(([ic, family, key]) => {
			const li = el('li');
			const i = el('span', family + ' ' + ic);
			i.setAttribute('aria-hidden', 'true');
			li.appendChild(i);
			li.appendChild(el('span', '', t(key)));
			list.appendChild(li);
		});
		box.appendChild(list);
		box.appendChild(screenFooter(t('DoliTalkBack'), null));
		side.appendChild(box);
		if (!pairing) {
			try {
				const r = await call('qrcode');
				if (qr.isConnected) {
					drawQr(qr, r);
					qr.appendChild(el('span', 'dolitalk-qrurl opacitymedium', r.url));
				}
			} catch (e) {
				fail(e);
			}
			return;
		}
		// Pairing: a new QR code, then wait for a phone while this screen is open
		const again = () => {
			const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small', t('DoliTalkPairNew'));
			b.type = 'button';
			b.addEventListener('click', () => renderSide());
			state.appendChild(document.createTextNode(' '));
			state.appendChild(b);
		};
		let r;
		try {
			r = await call('pairstart', {}, true);
		} catch (e) {
			fail(e);
			return;
		}
		if (!qr.isConnected) {
			return;
		}
		drawQr(qr, r);
		state.textContent = t('DoliTalkPairShown');
		const id = r.id;
		const until = Date.now() + (r.seconds || 300) * 1000;
		let asked = false;
		const poll = async () => {
			if (!qr.isConnected) {
				return;
			}
			let st;
			try {
				st = await call('pairstate', { id });
			} catch (e) {
				setTimeout(poll, 4000);
				return;
			}
			if (st.state === 'requested' && !asked) {
				asked = true;
				// Accepted with the number shown on the phone, picked among 3: a QR code seen by someone else (a
				// shared screen) cannot be accepted by mistake, the phone of the user shows no number then
				const code = await pickCode(qr, state, st);
				let r2 = { ok: 0 };
				try {
					r2 = await call('pairanswer', { id, ok: code ? 1 : 0, code }, true);
				} catch (e) {
					fail(e);
				}
				qr.textContent = '';
				const yes = code && r2.ok;
				state.textContent = t(yes ? 'DoliTalkPairAccepted' : (code ? 'DoliTalkPairWrongCode' : 'DoliTalkPairRefusedHere'));
				if (!yes) {
					again();
					return;
				}
			} else if (st.state === 'used') {
				qr.textContent = '';
				state.textContent = t('DoliTalkPairUsed', st.label || '');
				renderDevices();
				return;
			} else if (st.state === 'expired' || st.state === 'refused' || Date.now() > until + 60000) {
				qr.textContent = '';
				state.textContent = t('DoliTalkPairExpiredHere');
				again();
				return;
			}
			setTimeout(poll, 2000);
		};
		setTimeout(poll, 2000);
	}
	/**
	 * A phone asked: the 3 numbers in place of the QR code, and « Not my phone »
	 *
	 * @param {HTMLElement} qr    Place of the QR code
	 * @param {HTMLElement} state Line of the state
	 * @param {Object}      st    State of the pairing (label, choices)
	 * @return {Promise<number>} Number picked, 0 when refused
	 */
	function pickCode(qr, state, st) {
		return new Promise((resolve) => {
			qr.textContent = '';
			state.textContent = '';
			// The question first, then the numbers
			qr.appendChild(el('p', 'dolitalk-sethelp dolitalk-pairinfo', t('DoliTalkPairPick', st.label || '?')));
			const row = el('div', 'dolitalk-paircodes');
			row.setAttribute('role', 'group');
			row.setAttribute('aria-label', t('DoliTalkPairPickLabel'));
			const done = (n) => {
				row.querySelectorAll('button').forEach(b => {
					b.disabled = true;
				});
				resolve(n);
			};
			(st.choices || []).forEach((n) => {
				const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-paircode', String(n));
				b.type = 'button';
				b.addEventListener('click', () => done(n));
				row.appendChild(b);
			});
			const no = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small', t('DoliTalkPairNotMine'));
			no.type = 'button';
			no.addEventListener('click', () => done(0));
			qr.appendChild(row);
			qr.appendChild(no);
			const first = row.querySelector('button');
			if (first) {
				first.focus();
			}
		});
	}
	/** His trusted devices (settings): name, last use, disconnect one or all */
	async function renderDevices() {
		const box = ui.side.querySelector('.dolitalk-devices');
		if (!box) {
			return;
		}
		let r;
		try {
			r = await call('devices');
		} catch (e) {
			box.remove();
			return;
		}
		box.textContent = '';
		const list = r.devices || [];
		if (!list.length && !r.pairing) {
			box.remove();
			return;
		}
		box.appendChild(el('h4', 'dolitalk-settitle', t('DoliTalkMyDevices')));
		if (!list.length) {
			box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkNoDevice')));
		}
		list.forEach(d => {
			const row = el('div', 'dolitalk-memberrow');
			const ic = icon('fa-mobile-alt');
			ic.classList.add('dolitalk-fileicon');
			row.appendChild(ic);
			const mid = el('span', 'dolitalk-rowmain');
			mid.appendChild(el('span', 'dolitalk-rowname', (d.label || '?') + (d.current ? ' ' + t('DoliTalkThisDevice') : '')));
			mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', t('DoliTalkDeviceUsed', when(d.used))));
			row.appendChild(mid);
			const out = toolButton('dolitalk-tool-danger', 'fas fa-sign-out-alt', t('DoliTalkDeviceRevoke'), 'devrevoke');
			out.addEventListener('click', async () => {
				if (await ask(t('DoliTalkDeviceRevokeConfirm', d.label || '?'), t('DoliTalkDeviceRevoke'))) {
					await call('devicerevoke', { id: d.id }, true).catch(fail);
					if (d.current) {
						window.location.reload();
						return;
					}
					renderDevices();
				}
			});
			row.appendChild(out);
			box.appendChild(row);
		});
		if (list.length > 1) {
			const acts = el('div', 'dolitalk-setacts');
			const all = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small', t('DoliTalkDeviceRevokeAll'));
			all.type = 'button';
			all.addEventListener('click', async () => {
				if (await ask(t('DoliTalkDeviceRevokeAllConfirm'), t('DoliTalkDeviceRevokeAll'))) {
					await call('devicerevokeall', {}, true).catch(fail);
					if (DEVICE) {
						window.location.reload();
						return;
					}
					renderDevices();
				}
			});
			acts.appendChild(all);
			box.appendChild(acts);
		}
		box.appendChild(el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkDevicesHelp')));
	}

	// ---------- Notifications of the system, DoliTalk closed (lot T6b, Web Push of the brick) ----------

	/** The service worker of DoliTalk, with the handler of the notifications of the brick when it is there */
	function swRegister() {
		if (!('serviceWorker' in navigator) || !ctx('sw', '')) {
			return Promise.resolve(null);
		}
		const W = Dolibarr.tools.webpush;
		let src = String(ctx('sw', ''));
		if (W && W.workerScript) {
			src += '?wp=' + encodeURIComponent(W.workerScript);
		}
		return navigator.serviceWorker.register(src, { scope: String(ctx('scope', './')) });
	}
	/** The registration has an active worker (pushManager needs it); never serviceWorker.ready: another scope */
	function swActive(reg) {
		return new Promise((resolve) => {
			const w = reg.installing || reg.waiting;
			if (reg.active || !w) {
				resolve(reg);
				return;
			}
			w.addEventListener('statechange', () => {
				if (w.state === 'activated') {
					resolve(reg);
				}
			});
		});
	}
	function pushReady() {
		const W = Dolibarr.tools.webpush;
		return can.messaging && !!parseInt(ctx('webpush', 0), 10) && !!W && W.supported();
	}
	async function closePushNotices(c) {
		if (!('serviceWorker' in navigator) || !ctx('scope', '')) {
			return;
		}
		try {
			const reg = await navigator.serviceWorker.getRegistration(String(ctx('scope', '')));
			if (reg) {
				(await reg.getNotifications({ tag: 'talk-c' + c })).forEach(n => n.close());
			}
		} catch (e) {
			// Nothing to close
		}
	}
	/**
	 * Settings of this device: notifications even with DoliTalk closed, and what they show (who and the start of the
	 * text by default, John 2026-11-30), with the sentence that says where they pass. A test.
	 */
	function renderPushSettings(side) {
		if (!pushReady()) {
			return;
		}
		const W = Dolibarr.tools.webpush;
		const box = el('div', 'dolitalk-pushset');
		const row = el('label', 'dolitalk-setrow');
		const on = el('input');
		on.type = 'checkbox';
		on.disabled = true;
		row.appendChild(on);
		row.appendChild(el('span', '', t('DoliTalkPushOn')));
		box.appendChild(row);
		const lev = el('label', 'dolitalk-setrow');
		lev.appendChild(el('span', 'dolitalk-setlabel', t('DoliTalkPushContent')));
		const sel = el('select', 'dolitalk-select');
		[['full', 'DoliTalkPushFull'], ['who', 'DoliTalkPushWho'], ['count', 'DoliTalkPushCount']].forEach(([v, k]) => {
			const o = el('option', '', t(k));
			o.value = v;
			sel.appendChild(o);
		});
		lev.appendChild(sel);
		box.appendChild(lev);
		const acts = el('div', 'dolitalk-setacts');
		const test = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
		test.type = 'button';
		test.appendChild(icon('fa-bell'));
		test.appendChild(el('span', '', t('DoliTalkPushTest')));
		acts.appendChild(test);
		box.appendChild(acts);
		const help = el('p', 'dolitalk-sethelp opacitymedium', t('DoliTalkPushHelp'));
		box.appendChild(help);
		side.appendChild(box);
		let reg = null;
		const show = (st) => {
			on.checked = !!st.subscribed && st.module === 'talk';
			on.disabled = false;
			sel.value = (st.params && st.params.content) || 'full';
			sel.disabled = !on.checked;
			test.disabled = !on.checked;
			if (st.permission === 'denied') {
				help.textContent = t('DoliTalkNotificationsDenied');
			}
		};
		const save = async () => {
			on.disabled = true;
			try {
				if (on.checked) {
					const ok = await W.subscribe(reg, 'talk', { content: sel.value });
					if (!ok) {
						help.textContent = t('DoliTalkNotificationsDenied');
					}
				} else {
					await W.unsubscribe(reg);
				}
				show(await W.state(reg));
			} catch (e) {
				fail({ code: 'network' });
				show(await W.state(reg).catch(() => ({})));
			}
		};
		on.addEventListener('change', save);
		sel.addEventListener('change', save);
		test.addEventListener('click', async () => {
			test.disabled = true;
			try {
				const r = await W.test(reg);
				if (!r.sent && Dolibarr.tools.setEventMessage) {
					Dolibarr.tools.setEventMessage(t('DoliTalkPushTestFailed'), 'warnings');
				}
			} catch (e) {
				fail({ code: 'network' });
			}
			test.disabled = false;
		});
		swRegister().then(r => (r ? swActive(r) : null)).then(async (r) => {
			reg = r;
			if (!reg) {
				box.remove();
				return;
			}
			show(await W.state(reg));
		}).catch(() => box.remove());
	}

	// ---------- Calls by a video service plugged in (lot T8) ----------

	/**
	 * A window for the call, opened during the click (browsers block a window opened later), then sent to the room.
	 * Its link to this page is cut (the room is another site).
	 */
	function callWindow(id) {
		const w = window.open('', 'dolitalk-call-' + id, 'popup,width=1100,height=760');
		if (w) {
			try {
				w.opener = null;
				w.document.title = 'DoliTalk';
				w.document.body.style.cssText = 'font-family:sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;background:#263c5c;color:#fff';
				w.document.body.textContent = t('DoliTalkCallOpening');
			} catch (e) {
				// Already on the room of a previous click
			}
		}
		return w;
	}
	function goCall(w, url) {
		if (w && !w.closed) {
			w.location.replace(url);
		} else {
			// Blocked by the browser: in this tab instead, never lost
			window.open(url, '_blank', 'noopener');
		}
	}
	async function startCall(video) {
		const conv = S.conv;
		if (!conv || !conv.id) {
			return;
		}
		const w = callWindow('new' + conv.id);
		try {
			const r = await call('call', { c: conv.id, video: video ? 1 : 0 }, true);
			take(conv, r);
			renderMessages('force');
			refreshSummary(false).catch(() => {});
			if (r.url) {
				goCall(w, r.url);
			} else if (w) {
				w.close();
			}
		} catch (e) {
			if (w) {
				w.close();
			}
			fail(e.code === 'no_provider' ? { code: 'no_provider' } : e);
		}
	}
	async function joinCall(conv, callId) {
		if (!conv || !callId) {
			return;
		}
		stopRing();
		const w = callWindow(callId);
		try {
			const r = await call('calljoin', { c: conv.id, call: callId });
			goCall(w, r.url);
		} catch (e) {
			if (w) {
				w.close();
			}
			if (Dolibarr.tools.setEventMessage) {
				Dolibarr.tools.setEventMessage(t(e.code === 'ended' ? 'DoliTalkCallEnded' : 'DoliTalkCallUnavailable'), 'warnings');
			}
		}
	}
	/** The message of a call: who, voice or video, « Join » while it is active */
	function callCard(conv, m, author) {
		const box = el('div', 'dolitalk-callcard' + (m.call.active ? '' : ' dolitalk-callcard-ended'));
		const ic = icon(m.call.video ? 'fa-video' : 'fa-phone');
		ic.classList.add('dolitalk-callicon');
		box.appendChild(ic);
		const txt = el('span', 'dolitalk-filetxt');
		// « You started a video call », « Video call of Bob »
		const line = m.u === me ? t(m.call.video ? 'DoliTalkCallVideoMine' : 'DoliTalkCallAudioMine') : t(m.call.video ? 'DoliTalkCallVideoBy' : 'DoliTalkCallAudioBy', author.name);
		txt.appendChild(el('strong', '', line));
		txt.appendChild(el('span', 'opacitymedium', m.call.active ? t('DoliTalkCallOpen') : t('DoliTalkCallEnded')));
		box.appendChild(txt);
		if (m.call.active) {
			const b = el('button', 'dolitalk-btn dolitalk-btn-primary dolitalk-btn-small', t('DoliTalkCallJoin'));
			b.type = 'button';
			b.setAttribute('data-act', 'calljoin');
			b.setAttribute('data-call', String(m.call.id));
			box.appendChild(b);
		}
		return box;
	}

	/** The call ringing now: {c, m, call id, timer, sound timer, box} */
	let ringing = null;
	function stopRing(tellOthers) {
		if (!ringing) {
			return;
		}
		clearTimeout(ringing.timer);
		clearInterval(ringing.sound);
		if (ringing.box) {
			ringing.box.remove();
		}
		if (tellOthers !== false) {
			tell('callstop', { m: ringing.m });
		}
		ringing = null;
	}
	/**
	 * A colleague calls: the ring sounds about 30 s at one place (the tab chosen for the sounds), with Join and
	 * Ignore; nothing while busy or on leave, nor for a muted conversation (the card stays in the conversation)
	 */
	async function incomingCall(c, m, author, video) {
		const entry = summaryEntry(c);
		const conv = convById(c);
		if (quiet() || (entry && entry.muted) || (conv && conv.muted) || chosen() !== tabId || rung.has('call' + m)) {
			return;
		}
		rung.add('call' + m);
		tell('rung', { m: 'call' + m });
		stopRing(false);
		// The id of the call: read with the message
		const target = conv || convFor(c, 0);
		let callId = 0;
		try {
			await loadNew(target);
			const msg = target.messages.get(m);
			callId = msg && msg.call ? msg.call.id : 0;
		} catch (e) {
			// The ring still says who calls
		}
		if (S.conv === target) {
			renderMessages(true);
		}
		const who = person(author);
		const where = entry && entry.type === 'group' ? entry.label : '';
		const box = el('div', 'dolitalk-callring');
		box.setAttribute('role', 'alertdialog');
		box.setAttribute('aria-live', 'assertive');
		box.appendChild(photo(who.photo));
		const txt = el('div', 'dolitalk-filetxt');
		txt.appendChild(el('strong', '', where ? t('DoliTalkCallingIn', who.name, where) : t('DoliTalkCalling', who.name)));
		txt.appendChild(el('span', 'opacitymedium', t(video ? 'DoliTalkCallVideo' : 'DoliTalkCallAudio')));
		box.appendChild(txt);
		const ignore = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small', t('DoliTalkCallIgnore'));
		ignore.type = 'button';
		ignore.addEventListener('click', () => stopRing());
		const join = el('button', 'dolitalk-btn dolitalk-btn-primary dolitalk-btn-small', t('DoliTalkCallJoin'));
		join.type = 'button';
		join.disabled = !callId;
		join.addEventListener('click', () => joinCall(target, callId));
		const acts = el('div', 'dolitalk-callacts');
		acts.appendChild(ignore);
		acts.appendChild(join);
		box.appendChild(acts);
		ui.root.appendChild(box);
		join.focus();
		const p = S.prefs.sounds;
		const vol = (parseInt(p.call, 10) || 0) / 100;
		ringing = { c, m, box, timer: 0, sound: 0 };
		if (p.on && vol > 0) {
			play('call', vol);
			ringing.sound = setInterval(() => play('call', vol), 2600);
		}
		ringing.timer = setTimeout(() => stopRing(), 30000);
	}

	// ---------- Threads of the linked objects (« fils liés », John 2026-11-30) ----------

	/** Icon of the kind of an object */
	function objectIcon(element) {
		const icons = {
			societe: 'fa-building', contact: 'fa-address-book', propal: 'fa-file-signature', commande: 'fa-file-alt',
			facture: 'fa-file-invoice-dollar', shipping: 'fa-truck', project: 'fa-sitemap', product: 'fa-cube',
			fichinter: 'fa-tools', contrat: 'fa-file-contract', ticket: 'fa-ticket-alt', order_supplier: 'fa-dolly',
			invoice_supplier: 'fa-file-import', supplier_proposal: 'fa-file-import',
		};
		return icons[element] || 'fa-file-alt';
	}
	/** The thread of the card first, then the threads around it */
	function renderRelated(side) {
		side.appendChild(el('p', 'dolitalk-sethelp opacitymedium dolitalk-relatedhelp', t('DoliTalkRelatedHelp')));
		const rows = el('div', 'dolitalk-rows');
		[S.card].concat(S.related).forEach((conv) => {
			const isCard = conv === S.card;
			const b = rowButton((S.conv === conv ? ' dolitalk-row-on' : '') + (conv.unread > 0 ? ' dolitalk-unread' : ''), { 'data-related': isCard ? 'card' : String(conv.id) });
			b.appendChild(groupPhoto(objectIcon(conv.element)));
			const mid = el('span', 'dolitalk-rowmain');
			mid.appendChild(el('span', 'dolitalk-rowname', titleOf(conv)));
			mid.appendChild(el('span', 'dolitalk-rowtext opacitymedium', isCard ? t('DoliTalkRelatedThisCard') : t('DoliTalkRelatedLinked')));
			b.appendChild(mid);
			if (conv.unread > 0) {
				b.appendChild(el('span', 'dolitalk-count', conv.unread > 99 ? '99+' : String(conv.unread)));
			}
			rows.appendChild(b);
		});
		side.appendChild(rows);
	}
	/** Narrow panel on a card: « Linked threads (n) » above the thread of the card, « Back to <card> » in a linked one */
	function renderRelatedBar() {
		const bar = ui.relatedBar;
		const conv = S.conv;
		bar.textContent = '';
		const show = S.open && S.tab === 'card' && !!S.card && S.related.length > 0 && !ui.panel.classList.contains('dolitalk-wide') && !!conv;
		bar.hidden = !show;
		if (!show) {
			return;
		}
		const b = el('button', 'dolitalk-btn dolitalk-btn-secondary dolitalk-btn-small');
		b.type = 'button';
		if (conv.related) {
			b.appendChild(icon('fa-arrow-left'));
			b.appendChild(el('span', '', t('DoliTalkRelatedBack', titleOf(S.card))));
			b.addEventListener('click', () => openConv(S.card));
		} else {
			b.appendChild(icon('fa-link'));
			b.appendChild(el('span', '', t('DoliTalkRelatedCount', S.related.length)));
			const unread = S.related.reduce((n, x) => n + (x.unread || 0), 0);
			if (unread > 0) {
				b.appendChild(el('span', 'dolitalk-count', unread > 99 ? '99+' : String(unread)));
			}
			b.addEventListener('click', () => selectTab('related'));
		}
		bar.appendChild(b);
	}

	// ---------- « Is writing » ----------

	function sendTyping() {
		const conv = S.conv;
		const RT = Dolibarr.tools.realtime;
		// Only the push service of the mode « Instant » delivers it: not sent otherwise
		if (!conv || !conv.id || !RT || RT.status() !== 'instant' || Date.now() - S.typingSent < 4000) {
			return;
		}
		S.typingSent = Date.now();
		call('typing', target(conv), true).catch(() => {});
	}
	function showTyping(c, u) {
		if (!ui || u === me || !S.conv || S.conv.id !== c) {
			return;
		}
		const who = S.conv.authors[u] || person(u);
		ui.typing.textContent = t('DoliTalkTyping', who.name);
		ui.typing.hidden = false;
		clearTimeout(S.timers.typingShown);
		S.timers.typingShown = setTimeout(() => hideTyping(), 6000);
	}
	function hideTyping(c, u) {
		if (!ui || (c && S.conv && S.conv.id !== c) || u === me) {
			return;
		}
		ui.typing.hidden = true;
	}

	// ---------- Heads (portraits of who writes while the panel is closed) ----------

	/** Preview of the last message beside its portrait: allowed by his choice for this conversation */
	function previewAllowed(c) {
		const p = S.prefs.preview;
		if (!c || p.mode === 'never' || (p.off || []).includes(c.id)) {
			return false;
		}
		// « Direct conversations and mentions »: a group or a thread only when it mentions him
		return p.mode === 'all' || c.type === 'direct' || String(c.last.text || '').includes('@{' + me + '}');
	}
	/** One new message, not a call, not his own, and he is not busy nor on holiday */
	function previewable(c) {
		return !!c && c.unread === 1 && !c.last.call && !c.last.deleted && c.last.u !== me && !quiet() && previewAllowed(c);
	}
	function savePreview() {
		call('prefs', { name: 'preview', value: JSON.stringify(S.prefs.preview) }, true).catch(fail);
	}
	/** The new message read from its preview: the portrait stays, to answer */
	async function readFromPreview(c) {
		try {
			const r = await call('read', { c: c.id, msg: c.last.id }, true);
			c.unread = r.unread || 0;
			const conv = convById(c.id);
			if (conv) {
				conv.lastRead = Math.max(conv.lastRead, r.lastRead || 0);
				conv.unread = c.unread;
			}
			closePushNotices(c.id);
		} catch (e) {
			fail(e);
		}
		renderHeads(false);
		renderCounts();
	}
	/** Preview of one conversation turned off or on again (menu of its portrait, settings) */
	function setPreviewOff(id, off) {
		const p = S.prefs.preview;
		p.off = (p.off || []).filter(x => x !== id).concat(off ? [id] : []);
		savePreview();
		renderHeads(false);
	}
	/** Mute of a conversation from its portrait (the open one has its own button) */
	async function muteEntry(c, on) {
		c.muted = on;
		const conv = convById(c.id);
		if (conv) {
			conv.muted = on;
		}
		renderHeads(false);
		renderCounts();
		try {
			await call('mute', { c: c.id, on: on ? 1 : 0 }, true);
		} catch (e) {
			c.muted = !on;
			if (conv) {
				conv.muted = !on;
			}
			renderHeads(false);
			renderCounts();
			fail(e);
		}
	}
	/** Menu of a portrait (right click, long press, context key): open, read, preview, mute, close */
	function openHeadMenu(id, x, y) {
		const c = summaryEntry(id);
		const items = [['h-open', 'DoliTalkHeadOpen', 'fa-comment']];
		if (c && c.unread > 0) {
			items.push(['h-read', 'DoliTalkHeadRead', 'fa-check']);
		}
		if (c) {
			const off = (S.prefs.preview.off || []).includes(id);
			items.push(off ? ['h-preview-on', 'DoliTalkPreviewShow', 'fa-comment-dots'] : ['h-preview-off', 'DoliTalkPreviewOff', 'fa-comment-slash']);
			if (c.type !== 'object') {
				items.push(c.muted ? ['h-unmute', 'DoliTalkUnmute', 'fa-bell'] : ['h-mute', 'DoliTalkMute', 'fa-bell-slash']);
			}
		}
		items.push(['h-close', 'DoliTalkCloseHeadMenu', 'fa-times']);
		S.menuHead = id;
		fillMenu(items, x, y);
	}
	/** Bubble of the new message beside its portrait: its text (cut by the style), × marks it read */
	function previewBubble(c, animate) {
		const bub = el('div', 'dolitalk-preview' + (animate && motion() ? ' dolitalk-pop' : ''));
		bub.setAttribute('role', 'status');
		const stop = (e) => e.stopPropagation();
		// Clicks and keys of the bubble are its own: never the opening of the head under it
		bub.addEventListener('keydown', stop);
		if (c.type !== 'direct') {
			bub.appendChild(el('span', 'dolitalk-preview-who', t('DoliTalkPreviewIn', person(c.last.u).name, c.label)));
		}
		// The summary gives the first 120 characters: a longer message ends with « … »
		const cut = String(c.last.text || '').length >= 120 ? '\u2026' : '';
		const text = c.last.text ? plainText(c.last.text) + cut : (c.last.files ? '\u{1F4CE} ' + t('DoliTalkFilesCount', c.last.files) : '');
		bub.appendChild(el('span', 'dolitalk-preview-text', text));
		const x = iconButton('dolitalk-preview-x', 'fa-times', t('DoliTalkPreviewClose'));
		x.addEventListener('click', (e) => {
			e.stopPropagation();
			readFromPreview(c);
		});
		bub.appendChild(x);
		return bub;
	}

	function renderHeads(animate) {
		if (!ui) {
			return;
		}
		const box = ui.headsBox;
		box.textContent = '';
		if (EMBED) {
			placeHeadsDock();
		}
		const cardShown = renderCardHead();
		// Most recent first; conversations muted or no longer listed have no head; the thread of the card has its own
		const list = heads().filter(h => {
			if (cardShown && h.c === S.card.id) {
				return false;
			}
			const c = summaryEntry(h.c);
			return c ? !c.muted : !S.summaryLoaded;
		}).reverse();
		const show = !S.open && !S.moving && list.length > 0 && window.innerWidth > SMALL;
		box.hidden = !show;
		// Unread shown on the heads: the badge of the button counts only the others (never twice the same message)
		const onHeads = show ? list.slice(0, HEADS_MAX).reduce((n, h) => {
			const c = summaryEntry(h.c);
			return n + (c && c.unread > 0 ? c.unread : 0);
		}, 0) : 0;
		if (onHeads !== S.headsUnread) {
			S.headsUnread = onHeads;
			renderCounts();
		}
		if (!show) {
			return;
		}
		if (list.some(h => !summaryEntry(h.c)) && S.summaryLoaded === false) {
			refreshSummary(false).catch(() => {});
		}
		box.setAttribute('aria-label', t('DoliTalkHeads'));
		const shown = list.slice(0, HEADS_MAX);
		// One preview at most: the most recent head whose conversation has one new message
		const previewed = shown.find(h => previewable(summaryEntry(h.c)));
		shown.forEach((h, i) => {
			const c = summaryEntry(h.c);
			const who = person(c ? c.with || c.last.u : 0);
			const b = el('div', 'dolitalk-headb' + (animate === h.c ? ' dolitalk-pop' : ''));
			b.tabIndex = 0;
			b.setAttribute('role', 'button');
			b.setAttribute('data-head', String(h.c));
			b.setAttribute('aria-label', who.name + (c && c.unread ? ' (' + c.unread + ')' : ''));
			b.style.setProperty('--i', String(i));
			b.style.zIndex = String(HEADS_MAX + 2 - i);
			b.appendChild(c && c.type === 'direct' ? photoWithDot(who.photo, c.with) : photo(who.photo));
			b.appendChild(el('span', 'dolitalk-headname', c && c.type !== 'direct' ? c.label : who.name));
			if (c && c.unread > 0) {
				b.appendChild(el('span', 'dolitalk-badge', c.unread > 99 ? '99+' : String(c.unread)));
			}
			const x = iconButton('dolitalk-headx', 'fa-times', t('DoliTalkCloseHead'));
			x.tabIndex = -1;
			b.appendChild(x);
			if (previewed === h) {
				b.appendChild(previewBubble(c, animate === h.c));
			}
			bindHead(b, h.c);
			box.appendChild(b);
		});
		if (list.length > HEADS_MAX) {
			const more = el('div', 'dolitalk-headb dolitalk-headmore', '+' + (list.length - HEADS_MAX));
			more.tabIndex = 0;
			more.setAttribute('role', 'button');
			more.setAttribute('aria-label', t('DoliTalkMoreHeads', list.length - HEADS_MAX));
			more.style.setProperty('--i', String(HEADS_MAX));
			more.style.zIndex = '1';
			const open = () => {
				toggle(true).then(() => selectTab('talks'));
			};
			more.addEventListener('click', open);
			more.addEventListener('keydown', (e) => {
				if (e.key === 'Enter' || e.key === ' ') {
					e.preventDefault();
					open();
				}
			});
			box.appendChild(more);
		}
		box.style.setProperty('--n', String(Math.min(list.length, HEADS_MAX + 1)));
	}
	/**
	 * Head of the thread of the card of the page (0.23.0): a square with the icon of the object, just above the bubble.
	 * Shown only when the thread has messages; red badge for the unread, the count and the last one in its name.
	 *
	 * @returns {boolean} Shown
	 */
	function renderCardHead() {
		if (!ui) {
			return false;
		}
		const b = ui.cardHead;
		const conv = S.card;
		const show = !FULL && !!conv && conv.total > 0 && !S.open && !S.moving && window.innerWidth > SMALL;
		b.hidden = !show;
		ui.root.classList.toggle('dolitalk-has-cardhead', show);
		const unread = show ? conv.unread : 0;
		if (unread !== S.cardHeadUnread) {
			S.cardHeadUnread = unread;
			renderCounts();
		}
		if (!show) {
			return false;
		}
		b.textContent = '';
		b.appendChild(icon(objectIcon(conv.element)));
		let name = t(conv.total > 1 ? 'DoliTalkCardHeadMany' : 'DoliTalkCardHeadOne', conv.total);
		if (conv.lastMsg) {
			const who = conv.lastMsg.u === me ? t('DoliTalkMe') : (conv.authors[conv.lastMsg.u] || person(conv.lastMsg.u)).name;
			name += ' \u00b7 ' + t('DoliTalkCardHeadLast', who, short(conv.lastMsg.at));
		}
		const label = el('span', 'dolitalk-headname');
		label.appendChild(el('strong', '', titleOf(conv)));
		label.appendChild(el('span', 'dolitalk-cardhead-sub', name));
		b.appendChild(label);
		if (unread > 0) {
			b.appendChild(el('span', 'dolitalk-badge', unread > 99 ? '99+' : String(unread)));
		}
		b.setAttribute('aria-label', titleOf(conv) + ', ' + name + (unread > 0 ? ', ' + t('DoliTalkCardHeadUnread', unread) : ''));
		return true;
	}
	function bindHead(b, c) {
		let timer = 0;
		const closable = () => b.classList.add('dolitalk-closable');
		const open = () => {
			removeHead(c);
			S.tab = 'talks';
			S.listTab = 'talks';
			openEntry(c);
		};
		// Like the memos of QuickMemo: the cross after 800 ms on the head, at once with Shift
		b.addEventListener('mouseenter', (e) => {
			if (e.shiftKey) {
				closable();
			} else {
				timer = setTimeout(closable, 800);
			}
		});
		b.addEventListener('mousemove', (e) => {
			if (e.shiftKey) {
				closable();
			}
		});
		b.addEventListener('mouseleave', () => {
			clearTimeout(timer);
			b.classList.remove('dolitalk-closable');
		});
		b.addEventListener('click', (e) => {
			if (e.target.closest('.dolitalk-headx')) {
				// Closing a head removes nothing: the conversation stays unread
				removeHead(c);
				return;
			}
			open();
		});
		// Its menu: right click (on the portrait or its preview), context key, long press on a touch screen
		b.addEventListener('contextmenu', (e) => {
			e.preventDefault();
			clearTimeout(timer);
			openHeadMenu(c, e.clientX, e.clientY);
		});
		let press = 0;
		b.addEventListener('touchstart', (e) => {
			const touch = e.touches[0];
			press = setTimeout(() => {
				press = -1;
				openHeadMenu(c, touch.clientX, touch.clientY);
			}, 600);
		}, { passive: true });
		['touchend', 'touchmove', 'touchcancel'].forEach(ev => b.addEventListener(ev, (e) => {
			if (press === -1 && ev === 'touchend') {
				e.preventDefault();
			}
			clearTimeout(press);
			press = 0;
		}));
		b.addEventListener('keydown', (e) => {
			if (e.key === 'ContextMenu' || (e.key === 'F10' && e.shiftKey)) {
				e.preventDefault();
				const r = b.getBoundingClientRect();
				openHeadMenu(c, r.right + 4, r.top);
			} else if (e.key === 'Enter' || e.key === ' ') {
				e.preventDefault();
				open();
			} else if (e.key === 'Delete' || e.key === 'Backspace') {
				e.preventDefault();
				removeHead(c);
				const next = ui.headsBox.querySelector('[data-head]');
				(next || ui.button).focus();
			} else if (e.key === 'Shift') {
				closable();
			}
		});
	}
	document.addEventListener('keydown', (e) => {
		if (e.key === 'Shift' && ui) {
			const over = ui.headsBox.querySelector('.dolitalk-headb:hover');
			if (over) {
				over.classList.add('dolitalk-closable');
			}
		}
	});

	// ---------- Start ----------

	async function start() {
		if (!url || !me || (!can.messaging && !can.threads)) {
			return;
		}
		const thread = { element: String(ctx('thread.element', '')), id: parseInt(ctx('thread.id', 0), 10) || 0, key: String(ctx('thread.key', '')) };
		if (can.threads && thread.element && thread.id && thread.key) {
			S.card = newConv({ kind: 'object', element: thread.element, objectId: thread.id, key: thread.key, label: String(ctx('thread.label', '')) });
		}
		// Only the right of the threads, outside a card: nothing to show
		if (!can.messaging && !S.card) {
			return;
		}
		await loadLangs();
		ui = build();
		ui.cardHead.addEventListener('click', () => {
			toggle(true).then(() => selectTab('card'));
		});
		mentions = mentionPicker(ui.input);
		// Drafts: kept when the page is left, the list told when another tab changes one
		window.addEventListener('pagehide', draftFlush);
		window.addEventListener('storage', (e) => {
			if (e.key !== draftStore) {
				return;
			}
			renderTalks();
			// Never over what is being typed here
			if (S.conv && !ui.input.value.trim() && document.activeElement !== ui.input) {
				draftRestore(S.conv);
				renderReplyBar();
			}
		});
		// Drafts too old forgotten (written only when one goes: no event for the other tabs at each page)
		try {
			const kept = draftsRead();
			if (Object.keys(kept).length !== Object.keys(JSON.parse(local(draftStore, '{}')) || {}).length) {
				draftsWrite(kept);
			}
		} catch (e) {
			draftsWrite({});
		}
		emojis = emojiField(ui.input, ui.emojiBtn);
		bindMove();
		bindTabSlide();
		bindMenu();
		bindPanelMove();
		bindResize();
		if (!EMBED) {
			bindPeek();
		}
		applyPlace();
		renderMe();
		// Bubbles of other modules may come later or move: placed again then
		window.addEventListener('load', applyPlace);
		setTimeout(applyPlace, 1500);
		startTabs();
		startAlive();
		listenRealtime();
		document.dispatchEvent(new CustomEvent('dolitalk:tabs', { detail: { add: addTab } }));
		const first = [];
		if (S.card) {
			first.push(checkCard(false).catch(() => {}));
		}
		if (can.messaging) {
			first.push(refreshSummary(false).catch(() => {}));
		}
		await Promise.all(first);
		// Heads first: the badge of the button leaves out their unread (no flash of a count taken back)
		renderHeads(false);
		renderCounts();
		scheduleSummary();
		scheduleCard();
		if (APP) {
			startApp();
		}
		if (EMBED) {
			startEmbed();
		}
		// Opened from the list « Conversations » (thread of a card): the panel opens on it
		if (S.card && window.location.hash === '#dolitalk') {
			history.replaceState(null, '', window.location.pathname + window.location.search);
			toggle(true).then(() => selectTab('card'));
		}
	}

	/**
	 * Tab of another module in the bubble
	 *
	 * @param {{id:string,label:string,icon?:string,count?:function():number,render:function(HTMLElement):void}} tab Tab
	 * @returns {boolean} False when refused (bad or taken id)
	 */
	function addTab(tab) {
		if (!tab || !/^[a-z0-9_-]{1,32}$/.test(String(tab.id)) || typeof tab.render !== 'function' || ['card', 'talks', 'people'].concat(SCREENS).includes(tab.id) || S.extraTabs.some(x => x.id === tab.id)) {
			return false;
		}
		S.extraTabs.push({ id: tab.id, label: String(tab.label || tab.id), icon: tab.icon || 'fa-circle', count: typeof tab.count === 'function' ? tab.count : () => 0, render: tab.render });
		if (ui && S.open) {
			renderTabs();
		}
		return true;
	}

	Dolibarr.defineTool('talk', Object.freeze({
		/** Open the panel (or close it with false) */
		open(open = true) {
			if (ui) {
				toggle(open);
			}
		},
		/** Open the thread of the card */
		openThread() {
			if (ui && S.card) {
				S.tab = 'card';
				toggle(true);
			}
		},
		/** Open the direct conversation with a colleague */
		openWith(userId) {
			const id = parseInt(userId, 10) || 0;
			if (ui && can.messaging && id > 0 && id !== me) {
				const known = S.summary.find(c => c.type === 'direct' && c.with === id);
				S.tab = 'people';
				S.listTab = 'people';
				openConv(convFor(known ? known.id : 0, known ? 0 : id));
			}
		},
		/** Unread messages of the direct conversation with a colleague (0 when none, or no right to the messaging) */
		unreadFrom(userId) {
			const id = parseInt(userId, 10) || 0;
			const c = can.messaging && id > 0 ? S.summary.find(x => x.type === 'direct' && x.with === id) : null;
			return c && !c.muted ? c.unread : 0;
		},
		addTab,
		/** Refresh the counts (after a change made outside the bubble) */
		refresh() {
			refreshSummary(false).catch(() => {});
		},
	}));

	// Loaded deferred: the tools of Dolibarr (langs, real time) are defined when the DOM is loaded, after this file.
	// Started once they are there (load: when this file came after that moment).
	let booted = false;
	const boot = () => {
		if (!booted) {
			booted = true;
			start();
		}
	};
	if (document.readyState === 'complete') {
		boot();
	} else {
		document.addEventListener('DOMContentLoaded', () => setTimeout(boot, 0));
		window.addEventListener('load', boot);
	}
})();
