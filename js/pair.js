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
 * Page of pairing of a phone (app.php?pair=..., lot RT6b): asks with the token of the QR code, then waits for the
 * answer given on the computer of the user; accepted, the server sets the cookie of the device and the page opens
 * DoliTalk. Messages translated by the page (attributes data-msg-*).
 */
(function () {
	'use strict';

	const box = document.querySelector('.dolitalk-shortbox');
	if (!box) {
		return;
	}
	const out = box.querySelector('.dolitalk-pairstate');
	const say = (k) => {
		out.textContent = box.getAttribute('data-msg-' + k) || k;
	};
	const post = (params) => {
		const body = new URLSearchParams(Object.assign({ e: box.getAttribute('data-e'), pair: box.getAttribute('data-pair') }, params));
		return fetch(box.getAttribute('data-url'), { method: 'POST', credentials: 'same-origin', body }).then(r => r.json()).catch(() => ({ state: 'invalid' }));
	};
	const start = Date.now();
	(async () => {
		say('ask');
		const r = await post({ action: 'request' });
		if (!r.claim) {
			say('invalid');
			return;
		}
		say('wait');
		// The number to pick on the computer: the proof that this phone is the one of the user
		if (r.code) {
			const code = document.createElement('p');
			code.className = 'dolitalk-paircode';
			code.textContent = String(r.code);
			out.after(code);
		}
		const poll = async () => {
			const c = await post({ action: 'claim', claim: r.claim });
			if (c.state !== 'waiting') {
				box.querySelector('.dolitalk-paircode')?.remove();
			}
			if (c.state === 'paired' && c.url) {
				say('ok');
				window.location.replace(c.url);
				return;
			}
			if (c.state === 'refused' || c.state === 'invalid' || c.state === 'expired' || Date.now() - start > 6 * 60000) {
				say(c.state === 'refused' ? 'refused' : (c.state === 'expired' || Date.now() - start > 6 * 60000 ? 'expired' : 'invalid'));
				return;
			}
			setTimeout(poll, 2000);
		};
		setTimeout(poll, 2000);
	})();
})();
