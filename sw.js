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
 * Service worker of the application DoliTalk (lot T6a), scope: the directory of the module only.
 * Nothing is kept in a cache (messages are never stored on the device): the application page asks the network, and
 * shows a short page when it cannot be reached. The notifications of Web Push (lot T6b) are shown by the handler of
 * the brick dolirealtime, imported above.
 */
'use strict';

// Notifications of the system (lot T6b): the handler of the brick of real time, given in the address of this worker
// (?wp=<path>). Only a path of this site ending by /webpush-sw.js is accepted.
(() => {
	const wp = new URL(self.location.href).searchParams.get('wp');
	if (wp && /^\/(?!\/)[\w./-]*\/webpush-sw\.js$/.test(wp) && !wp.includes('..')) {
		importScripts(wp);
	}
})();

const OFFLINE = '<!doctype html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
	+ '<title>DoliTalk</title><style>body{font-family:sans-serif;display:flex;align-items:center;justify-content:center;height:100vh;margin:0;'
	+ 'background:#263c5c;color:#fff;text-align:center}button{margin-top:16px;padding:8px 18px;border:0;border-radius:8px;font:inherit}</style></head>'
	+ '<body><div><p>DoliTalk</p><p>Dolibarr cannot be reached. / Dolibarr est injoignable.</p>'
	+ '<button onclick="location.reload()">&#8635;</button></div></body></html>';

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('fetch', (e) => {
	// Only the opening of the application page: everything else goes to the network untouched
	if (e.request.mode !== 'navigate') {
		return;
	}
	e.respondWith(fetch(e.request).catch(() => new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })));
});
