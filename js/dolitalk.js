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
 * Tool Dolibarr.tools.talk, lot T1: the thread of the card (button at the bottom left, panel). The bubble with its
 * tabs (this card, conversations, colleagues) comes with T2 and takes this panel as its tab « This card ».
 *
 * - Every call carries the key of the card (element, id, key): the server checks the user, the key and his right to
 *   read the object; the conversation is found from the object.
 * - Text only: built with textContent, links http(s) made clickable, new lines kept by CSS. Never innerHTML for a text.
 * - Real time (module Real time): events « talk » msg, edit, del, read with numbers only, then the message is read
 *   again by this API. Without it: the open thread is asked every 20 s, the unread count every 60 s (visible tab).
 */
(function () {
	'use strict';

	if (typeof window === 'undefined' || !window.Dolibarr || Dolibarr.checkToolExist('talk')) {
		return;
	}

	const ctx = (key, fallback) => Dolibarr.getContextVar('talk.' + key, fallback);
	const me = parseInt(ctx('userId', 0), 10) || 0;
	const thread = { element: String(ctx('thread.element', '')), id: parseInt(ctx('thread.id', 0), 10) || 0, key: String(ctx('thread.key', '')) };
	const url = String(ctx('ajaxThread', ''));
	const POLL_OPEN_MS = 20000;
	const POLL_CLOSED_MS = 60000;
	const S = {
		token: String(ctx('token', '')),
		conversation: 0, messages: new Map(), authors: {}, lastId: 0, firstId: 0, more: false, lastRead: 0, unread: 0,
		open: false, loaded: false, busy: false, timer: 0, readTimer: 0, stopped: false, realtime: false,
		// Member of the thread (he read or wrote it): only the members receive its events
		member: false,
	};
	let ui = null;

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
			const stamp = String(ctx('langStamp', '')) + '|' + Dolibarr.getContextVar('DOL_LANG_INTERFACE_URL', '');
			let known = '';
			try {
				known = localStorage.getItem('dolitalk-lang-stamp') || '';
			} catch (e) {
				known = '';
			}
			if (stamp !== known && L.clearCache) {
				await L.clearCache(true);
				try {
					localStorage.setItem('dolitalk-lang-stamp', stamp);
				} catch (e) {
					// private window: cleared again next time
				}
			}
			await L.load('dolitalk@dolitalk');
		} catch (e) {
			// Keys shown as they are: the thread still works
		}
	}

	// ---------- Calls ----------

	async function call(action, params = {}, post = false, retried = false) {
		const data = new URLSearchParams(Object.assign({ action, element: thread.element, id: thread.id, key: thread.key }, params));
		let resp;
		if (post) {
			data.append('token', S.token);
			resp = await fetch(url, { method: 'POST', credentials: 'same-origin', body: data, headers: realtimeHeaders() });
		} else {
			resp = await fetch(url + '?' + data.toString(), { credentials: 'same-origin', cache: 'no-store' });
		}
		let r = {};
		try {
			r = await resp.json();
		} catch (e) {
			r = { error: 'network' };
		}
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
			throw err;
		}
		return r;
	}
	function realtimeHeaders() {
		const RT = Dolibarr.tools.realtime;
		return RT && RT.headers ? RT.headers() : {};
	}
	function fail(err) {
		const code = err && err.code ? err.code : '';
		const msg = code === 'expired' ? t('DoliTalkErrorExpired') : code === 'rate' ? t('DoliTalkErrorRate') : code === 'too_long' ? t('DoliTalkErrorTooLong')
			: code === 'session_expired' ? t('DoliTalkErrorSession') : code === 'object' || code === 'forbidden' ? t('DoliTalkErrorForbidden') : t('DoliTalkErrorNetwork');
		if (code === 'expired' || code === 'object' || code === 'forbidden' || code === 'session_expired') {
			// Nothing more can work on this page
			S.stopped = true;
			clearTimeout(S.timer);
		}
		if (Dolibarr.tools.setEventMessage) {
			Dolibarr.tools.setEventMessage(msg, 'errors');
		}
	}

	// ---------- Data ----------

	function take(r) {
		if (r.conversation) {
			S.conversation = parseInt(r.conversation, 10) || S.conversation;
		}
		Object.assign(S.authors, r.authors || {});
		(r.messages || []).forEach(m => {
			S.messages.set(m.id, m);
			S.lastId = Math.max(S.lastId, m.id);
			S.firstId = S.firstId ? Math.min(S.firstId, m.id) : m.id;
		});
		if (typeof r.lastRead === 'number') {
			S.lastRead = Math.max(S.lastRead, r.lastRead);
		}
		if (typeof r.unread === 'number') {
			S.unread = r.unread;
		}
		if (typeof r.member === 'boolean') {
			S.member = r.member;
		}
	}
	async function loadFirst() {
		const r = await call('open');
		S.messages.clear();
		S.lastId = 0;
		S.firstId = 0;
		take(r);
		S.more = !!r.more;
		S.loaded = true;
	}
	async function loadNew() {
		if (!S.lastId) {
			return loadFirst();
		}
		const r = await call('list', { after: S.lastId });
		take(r);
		// More than a page arrived meanwhile: the whole thread again
		if (r.more) {
			await loadFirst();
		}
	}
	async function loadOlder() {
		const r = await call('list', { before: S.firstId });
		take(r);
		S.more = !!r.more;
	}
	async function reloadOne(mid) {
		const r = await call('list', { msg: mid });
		take(r);
	}
	function unreadNow() {
		let n = 0;
		S.messages.forEach(m => {
			if (m.id > S.lastRead && m.u !== me && !m.deleted) {
				n++;
			}
		});
		return n;
	}

	// ---------- Reading ----------

	function scheduleRead() {
		clearTimeout(S.readTimer);
		if (!S.open || document.hidden || !S.conversation || S.lastId <= S.lastRead) {
			return;
		}
		S.readTimer = setTimeout(async () => {
			try {
				const r = await call('read', { msg: S.lastId }, true);
				S.member = true;
				S.lastRead = Math.max(S.lastRead, r.lastRead || 0);
				S.unread = r.unread || 0;
				renderBadge();
			} catch (e) {
				// tried again with the next message
			}
		}, 600);
	}

	// ---------- Polling (without the real time service) ----------

	function schedule() {
		clearTimeout(S.timer);
		// With the real time service, a member is told; a user who never read this thread is not: polled
		if (S.stopped || (S.realtime && S.member)) {
			return;
		}
		S.timer = setTimeout(async () => {
			if (!document.hidden) {
				try {
					if (S.open) {
						await loadNew();
						renderList(true);
						scheduleRead();
					} else {
						const r = await call('open');
						S.unread = r.unread || 0;
						S.member = !!r.member;
						S.conversation = parseInt(r.conversation, 10) || S.conversation;
						if (r.conversation && S.lastId && r.messages && r.messages.length && r.messages[r.messages.length - 1].id !== S.lastId) {
							// New messages: read again when the panel opens
							S.loaded = false;
						}
					}
					renderBadge();
				} catch (e) {
					// next time
				}
			}
			schedule();
		}, S.open ? POLL_OPEN_MS : POLL_CLOSED_MS);
	}
	function listenRealtime() {
		const RT = Dolibarr.tools.realtime;
		if (!ctx('realtime', 0) || !RT || RT.status() === 'standard') {
			S.realtime = false;
			return;
		}
		S.realtime = true;
		const mine = (e) => e && e.data && S.conversation && parseInt(e.data.c, 10) === S.conversation;
		RT.on('talk', 'msg', async (e) => {
			if (!mine(e)) {
				return;
			}
			if (S.open) {
				await loadNew().catch(() => {});
				renderList(true);
				scheduleRead();
			} else if (parseInt(e.data.u, 10) !== me) {
				S.unread++;
				S.loaded = false;
			}
			renderBadge();
		});
		RT.on('talk', 'edit', async (e) => {
			if (mine(e) && S.messages.has(parseInt(e.data.m, 10))) {
				await reloadOne(parseInt(e.data.m, 10)).catch(() => {});
				renderList(false);
			}
		});
		RT.on('talk', 'del', async (e) => {
			if (mine(e) && S.messages.has(parseInt(e.data.m, 10))) {
				await reloadOne(parseInt(e.data.m, 10)).catch(() => {});
				renderList(false);
				renderBadge();
			}
		});
		RT.on('talk', 'read', (e) => {
			// Read in another tab of this user: the badge follows
			if (mine(e) && parseInt(e.data.u, 10) === me) {
				S.lastRead = Math.max(S.lastRead, parseInt(e.data.m, 10) || 0);
				S.unread = S.loaded ? unreadNow() : 0;
				renderBadge();
			}
		});
		RT.on('talk', 'reset', async () => {
			if (S.open) {
				await loadFirst().catch(() => {});
				renderList(true);
			}
		});
		// The service turned off meanwhile: back to polling
		Dolibarr.on('realtime:status', (d) => {
			const was = S.realtime;
			S.realtime = !!d && d.status !== 'standard';
			if (was && !S.realtime) {
				schedule();
			}
		});
	}

	// ---------- Interface ----------

	function el(tag, cls, text) {
		const e = document.createElement(tag);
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
	/** Text with its http(s) links clickable, built node by node (never HTML) */
	function richText(text) {
		const frag = document.createDocumentFragment();
		const re = /\bhttps?:\/\/[^\s<>"']+/g;
		let last = 0;
		let m;
		while ((m = re.exec(text)) !== null) {
			let link = m[0];
			// Punctuation at the end of a sentence is not part of the link
			const trail = link.match(/[.,;:!?)\]]+$/);
			if (trail) {
				link = link.slice(0, -trail[0].length);
			}
			frag.appendChild(document.createTextNode(text.slice(last, m.index)));
			const a = el('a', '', link);
			a.href = link;
			a.target = '_blank';
			a.rel = 'noopener noreferrer nofollow';
			frag.appendChild(a);
			last = m.index + link.length;
			re.lastIndex = last;
		}
		frag.appendChild(document.createTextNode(text.slice(last)));
		return frag;
	}
	function when(ts) {
		const d = new Date(ts * 1000);
		const today = new Date();
		const sameDay = d.toDateString() === today.toDateString();
		return sameDay ? d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }) : d.toLocaleDateString([], { day: '2-digit', month: '2-digit' }) + ' ' + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
	}

	function build() {
		const root = el('div', 'dolitalk-root');
		root.setAttribute('data-dol-floating', 'dolitalk');

		const button = el('button', 'dolitalk-button');
		button.type = 'button';
		button.title = t('DoliTalkThread');
		button.setAttribute('aria-label', t('DoliTalkThread'));
		button.appendChild(icon('fa-comments'));
		const badge = el('span', 'dolitalk-badge');
		badge.hidden = true;
		button.appendChild(badge);

		const panel = el('section', 'dolitalk-panel');
		panel.hidden = true;
		panel.setAttribute('aria-label', t('DoliTalkThread'));
		const head = el('header', 'dolitalk-head');
		head.appendChild(el('span', 'dolitalk-title', t('DoliTalkThread')));
		const close = el('button', 'dolitalk-close');
		close.type = 'button';
		close.title = t('DoliTalkClose');
		close.setAttribute('aria-label', t('DoliTalkClose'));
		close.appendChild(icon('fa-times'));
		head.appendChild(close);

		const list = el('div', 'dolitalk-list');
		list.setAttribute('role', 'log');
		list.setAttribute('aria-live', 'polite');

		const form = el('form', 'dolitalk-compose');
		const input = el('textarea', 'dolitalk-input');
		input.rows = 1;
		input.maxLength = parseInt(ctx('maxLength', 4000), 10) || 4000;
		input.placeholder = t('DoliTalkWrite');
		input.setAttribute('aria-label', t('DoliTalkWrite'));
		const send = el('button', 'dolitalk-send');
		send.type = 'submit';
		send.title = t('DoliTalkSend');
		send.setAttribute('aria-label', t('DoliTalkSend'));
		send.appendChild(icon('fa-paper-plane'));
		form.appendChild(input);
		form.appendChild(send);

		panel.appendChild(head);
		panel.appendChild(list);
		panel.appendChild(form);
		root.appendChild(panel);
		root.appendChild(button);
		document.body.appendChild(root);

		const dialog = el('dialog', 'dolitalk-dialog');
		dialog.appendChild(el('p', '', t('DoliTalkConfirmErase')));
		const actions = el('div', 'dolitalk-dialog-actions');
		const cancel = el('button', 'button button-cancel', t('DoliTalkCancel'));
		cancel.type = 'button';
		const confirm = el('button', 'button', t('DoliTalkErase'));
		confirm.type = 'button';
		actions.appendChild(cancel);
		actions.appendChild(confirm);
		dialog.appendChild(actions);
		document.body.appendChild(dialog);

		button.addEventListener('click', () => toggle());
		close.addEventListener('click', () => toggle(false));
		form.addEventListener('submit', (e) => {
			e.preventDefault();
			submit();
		});
		input.addEventListener('keydown', (e) => {
			// Enter sends, Shift + Enter goes to the next line
			if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
				e.preventDefault();
				submit();
			} else if (e.key === 'Escape') {
				toggle(false);
			}
		});
		input.addEventListener('input', () => grow(input));
		cancel.addEventListener('click', () => dialog.close());
		list.addEventListener('click', onListClick);
		document.addEventListener('visibilitychange', () => {
			if (!document.hidden) {
				scheduleRead();
			}
		});

		place(root);
		// The other bubbles may come later (their script runs after this one) or move: placed again then
		window.addEventListener('load', () => place(root));
		window.addEventListener('resize', () => place(root));
		document.addEventListener('dolibarr:floating:changed', (e) => {
			if (!e.detail || e.detail.name !== 'dolitalk') {
				place(root);
			}
		});
		setTimeout(() => place(root), 1500);

		return { root, button, badge, panel, list, input, send, dialog, confirm };
	}

	/**
	 * Put the button right of the other floating bubbles of the bottom left corner, so that none hides it. The bubbles
	 * are the elements marked data-dol-floating and, for the modules that do not mark theirs yet, the fixed elements
	 * directly in the body (local layer of the floating convention, the shared tool comes with lot T2).
	 */
	function place(root) {
		const gap = 12;
		const start = 20;
		const height = window.innerHeight;
		const seen = new Set(document.querySelectorAll('[data-dol-floating]'));
		Array.from(document.body.children).forEach((n) => seen.add(n));
		let left = start;
		seen.forEach((n) => {
			if (n === root || root.contains(n) || n.contains(root) || n.tagName === 'DIALOG' || n.tagName === 'SCRIPT') {
				return;
			}
			const style = window.getComputedStyle(n);
			if (style.position !== 'fixed' || style.display === 'none' || style.visibility === 'hidden') {
				return;
			}
			const r = n.getBoundingClientRect();
			// A bubble of the bottom left corner: small, low, on the left
			if (r.width === 0 || r.width > 120 || r.height > 120 || r.bottom < height - 120 || r.left > 400) {
				return;
			}
			left = Math.max(left, Math.round(r.right) + gap);
		});
		if (root.style.left !== left + 'px') {
			root.style.left = left + 'px';
			document.dispatchEvent(new CustomEvent('dolibarr:floating:changed', { detail: { name: 'dolitalk' } }));
		}
	}
	function grow(input) {
		input.style.height = 'auto';
		input.style.height = Math.min(140, input.scrollHeight) + 'px';
	}
	function renderBadge() {
		if (!ui) {
			return;
		}
		const n = S.open ? 0 : S.unread;
		ui.badge.hidden = n <= 0;
		ui.badge.textContent = n > 99 ? '99+' : String(n);
		ui.button.setAttribute('aria-label', t('DoliTalkThread') + (n > 0 ? ' (' + n + ')' : ''));
	}
	function renderList(toBottom) {
		if (!ui) {
			return;
		}
		const list = ui.list;
		const atBottom = list.scrollHeight - list.scrollTop - list.clientHeight < 40;
		const keepFrom = list.scrollHeight - list.scrollTop;
		list.textContent = '';
		if (S.more) {
			const older = el('button', 'dolitalk-older', t('DoliTalkOlder'));
			older.type = 'button';
			older.setAttribute('data-act', 'older');
			list.appendChild(older);
		}
		const ids = Array.from(S.messages.keys()).sort((a, b) => a - b);
		if (!ids.length) {
			list.appendChild(el('p', 'dolitalk-empty opacitymedium', t('DoliTalkEmpty')));
		}
		let prevUser = 0;
		ids.forEach(id => {
			const m = S.messages.get(id);
			const mine = m.u === me;
			const row = el('div', 'dolitalk-msg' + (mine ? ' dolitalk-mine' : '') + (m.deleted ? ' dolitalk-deleted' : ''));
			row.setAttribute('data-id', String(m.id));
			const author = S.authors[m.u] || { name: '?', photo: '' };
			if (m.u !== prevUser) {
				const meta = el('div', 'dolitalk-meta');
				if (!mine && author.photo) {
					// Photo made by Dolibarr on the server (Form::showphoto), never a text of a user
					const ph = el('span', 'dolitalk-photo');
					ph.innerHTML = author.photo;
					meta.appendChild(ph);
				}
				meta.appendChild(el('span', 'dolitalk-author', mine ? t('DoliTalkMe') : author.name));
				meta.appendChild(el('span', 'dolitalk-time opacitymedium', when(m.at)));
				row.appendChild(meta);
			}
			const bubble = el('div', 'dolitalk-text');
			if (m.deleted) {
				bubble.textContent = t('DoliTalkRemoved');
			} else {
				bubble.appendChild(richText(m.text || ''));
				if (m.edited) {
					bubble.appendChild(el('span', 'dolitalk-edited opacitymedium', ' ' + t('DoliTalkEdited')));
				}
			}
			row.appendChild(bubble);
			if (mine && !m.deleted) {
				const tools = el('span', 'dolitalk-tools');
				const edit = el('button', 'dolitalk-tool');
				edit.type = 'button';
				edit.title = t('DoliTalkChange');
				edit.setAttribute('aria-label', t('DoliTalkChange'));
				edit.setAttribute('data-act', 'change');
				edit.appendChild(icon('fa-pen'));
				const del = el('button', 'dolitalk-tool');
				del.type = 'button';
				del.title = t('DoliTalkErase');
				del.setAttribute('aria-label', t('DoliTalkErase'));
				del.setAttribute('data-act', 'erase');
				del.appendChild(icon('fa-trash'));
				tools.appendChild(edit);
				tools.appendChild(del);
				row.appendChild(tools);
			}
			list.appendChild(row);
			prevUser = m.u;
		});
		if (toBottom && (atBottom || toBottom === 'force')) {
			list.scrollTop = list.scrollHeight;
		} else {
			list.scrollTop = list.scrollHeight - keepFrom;
		}
	}

	async function toggle(open) {
		S.open = open === undefined ? !S.open : !!open;
		ui.panel.hidden = !S.open;
		ui.button.setAttribute('aria-expanded', S.open ? 'true' : 'false');
		renderBadge();
		if (!S.open) {
			ui.button.focus();
			schedule();
			return;
		}
		ui.input.focus();
		if (!S.loaded) {
			try {
				await loadFirst();
			} catch (e) {
				fail(e);
			}
		} else {
			await loadNew().catch(() => {});
		}
		renderList('force');
		scheduleRead();
		schedule();
	}
	async function submit() {
		const text = ui.input.value.trim();
		if (!text || S.busy) {
			return;
		}
		S.busy = true;
		ui.send.disabled = true;
		try {
			const r = await call('post', { text }, true);
			ui.input.value = '';
			grow(ui.input);
			take(r);
			S.lastRead = Math.max(S.lastRead, r.lastRead || 0);
			renderList('force');
		} catch (e) {
			fail(e);
		} finally {
			S.busy = false;
			ui.send.disabled = false;
			ui.input.focus();
		}
	}
	function onListClick(e) {
		const btn = e.target.closest('[data-act]');
		if (!btn) {
			return;
		}
		const act = btn.getAttribute('data-act');
		if (act === 'older') {
			loadOlder().then(() => renderList(false)).catch(fail);
			return;
		}
		const row = btn.closest('.dolitalk-msg');
		const id = row ? parseInt(row.getAttribute('data-id'), 10) : 0;
		if (!id) {
			return;
		}
		if (act === 'change') {
			startChange(row, id);
		} else if (act === 'erase') {
			ui.confirm.onclick = async () => {
				ui.dialog.close();
				try {
					const r = await call('erase', { msg: id }, true);
					take(r);
					renderList(false);
				} catch (err) {
					fail(err);
				}
			};
			ui.dialog.showModal();
			ui.confirm.focus();
		}
	}
	function startChange(row, id) {
		const m = S.messages.get(id);
		const bubble = row.querySelector('.dolitalk-text');
		if (!m || !bubble || row.querySelector('.dolitalk-change')) {
			return;
		}
		const area = el('textarea', 'dolitalk-change');
		area.value = m.text || '';
		area.maxLength = parseInt(ctx('maxLength', 4000), 10) || 4000;
		area.setAttribute('aria-label', t('DoliTalkChange'));
		bubble.replaceWith(area);
		grow(area);
		area.focus();
		area.addEventListener('keydown', async (e) => {
			if (e.key === 'Escape') {
				e.preventDefault();
				renderList(false);
			} else if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) {
				e.preventDefault();
				const text = area.value.trim();
				if (!text || text === m.text) {
					renderList(false);
					return;
				}
				try {
					const r = await call('change', { msg: id, text }, true);
					take(r);
				} catch (err) {
					fail(err);
				}
				renderList(false);
			}
		});
		area.addEventListener('input', () => grow(area));
	}

	// ---------- Start ----------

	async function start() {
		if (!thread.element || !thread.id || !thread.key || !url) {
			return;
		}
		await loadLangs();
		ui = build();
		listenRealtime();
		try {
			const r = await call('open');
			S.unread = r.unread || 0;
			S.member = !!r.member;
			S.conversation = parseInt(r.conversation, 10) || 0;
		} catch (e) {
			// the badge stays empty, the panel tells the error when opened
		}
		renderBadge();
		schedule();
	}

	Dolibarr.defineTool('talk', Object.freeze({
		/** Open the thread of the card (or close it with false) */
		openThread(open = true) {
			if (ui) {
				toggle(open);
			}
		},
	}));

	// The tool of the real time service is defined at the end of the page
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
