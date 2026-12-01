# DOLITALK FOR [DOLIBARR ERP & CRM](https://www.dolibarr.org)

Messaging between the users of Dolibarr, as simple as a phone messaging app: a bubble on every page, a thread on each
card, direct messages, then groups (next lot). Full documentation: setup page, tab Documentation (`doc/`).

## Contract shared with a future core module

Written to the rules of the core so that it can become the core module `talk` by a mechanical rename. Until then
both can be installed together: distinct identity (folder `dolitalk`, classes `DoliTalk*`, constant
`MAIN_MODULE_DOLITALK`, rights `dolitalk`), shared contract (tables `llx_talk_*`, settings `TALK_*`, JS tool
`Dolibarr.tools.talk` and context vars `talk.*`, events `talk` of the real time service). When the core module is
enabled, the activation of this one is refused.

## Floating bubbles of other modules

The bubble follows a convention any module with a floating button can adopt, without code shared nor dependency:

- the root element of the bubble carries `data-dol-floating="<module>"` and `data-dol-floating-anchor="bottom-left"`
  (`top` or `bottom`, then `left` or `right`), `data-dol-floating-pinned="1"` when its user placed it, and
  optionally `data-dol-floating-order` (100 by default);
- before placing itself, a bubble reads the other ones of its corner: it moves along the edge, beside the ones that
  come before it (order, then name of the module) and the ones placed by their user, which never move;
- at each appearance, move or change of size, it fires `dolibarr:floating:changed` on `document` (detail
  `{name: '<module>'}`), and places itself again when another bubble fires it.

- Escape held for 300 ms: each bubble hides (with what it opened) until the key is released, nothing closed; a brief
  press keeps its own role, done on the release. Each module detects the key itself (no dependency on another one)
  and may fire `dolibarr:floating:peek` (detail `{on: true|false, name: '<module>'}`) for the bubbles without a
  detection of their own.

Small fixed elements of modules that do not follow it are avoided too. The script of DoliTalk carries a local
implementation (`applyPlace()`), meant to become a tool of the JS context (`Dolibarr.tools.floating`).

## Extension of the bubble

Another module may add a tab to the bubble: `Dolibarr.tools.talk.addTab({id, label, icon, count, render})`, or on the
event `dolitalk:tabs` (`event.detail.add(tab)`). `render(container)` fills the panel; `count()` gives its badge.

Other calls of `Dolibarr.tools.talk` for the modules of the page (absent when DoliTalk is not there: test it first):

- `openWith(userId)`: opens the direct conversation with a colleague (nothing without the right to the messaging);
- `unreadFrom(userId)`: unread messages of the direct conversation with him (0 when none, or muted);
- `open(open = true)`, `openThread()`, `refresh()`.

The event `dolitalk:unread` (on `document`, `event.detail.total`) tells that the unread counts changed: a module showing
the people of the page (CollabTrack) reads `unreadFrom()` again then.

## Right to read the objects of other modules

The thread of a card checks that its followers may still read the object, for the list preview, the search, the
mentions and the notifications. The common objects (`DoliTalkAccess::OBJECT_CHECKS`) are checked as their card does.
For the other ones (objects of a module, user, leave...), in this order:

- the module of the object answers the hook `dolitalkCanReadObject` (context `dolitalk`; parameters `element`, `id`,
  `user`): it sets `$this->results['readable'] = true` or `false` and returns 0. Several answers: `false` wins. Never
  asked for a trusted device (phone paired by QR code): no code of another module runs with its user;
- else a proof: the follower opened the card with a valid key less than 7 days ago (`talk_member.date_proof`, hidden
  setting `TALK_THREAD_PROOF_DAYS`). Past it, the thread leaves his list, his search and his notifications until he
  opens the card again.

`element` is the one of the thread: `module_element` for the objects of a module (`DoliTalkAccess::threadElement()`).

## Viewers of other modules for the files

A click on an image or a file of a message asks the server for the viewers of other modules (hook
`dolitalkFileViewers`, context `dolitalkfile`, `ajax/talk.php?action=viewers`). A module answers in its results
`array('dolitalkFileViewers' => array(array('code' => ..., 'label' => ..., 'url' => '/relative?...')))`: DoliTalk
opens the first one in a frame over the page (with the name, the download and the opening in a tab: `embed=2` is
removed for the tab), the others in « Open with ». Only relative addresses of this site are kept.

The parameters of the hook give the file (`name`, `extension`, `size`) and the parameters that find it again
(`c`, or `element`, `id`, `key` for the thread of a card, and `file`). The module reads the file with
`DoliTalkFileAccess` (read only), which checks the rights again on every load, as the download does. No viewer is asked
on a trusted device (no session of Dolibarr for the pages of the other modules). Without any viewer, DoliTalk shows
the images and the PDF itself (PDF with the viewer of the browser, `action=file&inline=1`), and downloads the rest.

## Tests

```shell
cd test/phpunit
DOLI_TEST_DB=dolibarr_v24 phpunit -c phpunit.xml    # test databases only
```

## Licenses

GPLv3 or (at your option) any later version. See file COPYING for more information.

## Video services of the calls

A call opens a room at a video service, never carried by DoliTalk. Jitsi Meet is built in. Another module adds its
service by the hook `dolitalkCallProviders` (context `dolitalk`): it puts in `$this->results['providers']` objects of
a class extending `DoliTalkCallProvider` (`code()`, `label()`, `ready()`, `newRoom()`, `joinUrl($room, $user, $video,
$until)`); the administrator then chooses it in the setup of DoliTalk.

A Jitsi Meet server of the company, with Docker and token authentication (only the users of Dolibarr open rooms):
`dev/jitsi/README.md` (`dev/jitsi/jitsi.sh init`, `start`, `dolibarr` for the settings to type in the setup).

The hook also runs for a trusted device (a phone paired by QR code): the user is set, but there is no session of
Dolibarr (no `$_SESSION`, no CSRF token). A provider reads only what it needs for the room, from the given `$user`,
and never prints anything: it is the only code of another module that runs in the calls of a device.
