# CHANGELOG DOLITALK FOR [DOLIBARR ERP CRM](https://www.dolibarr.org)

## 1.2

- FIX : on a phone, the window of DoliTalk no longer opens under the top bar, which hid its close button - 1.2.1
- FIX : the phone is notified again right after it was used, only the activity on a computer holds it back - 1.2.0
  - activate the module again: one column added to the table of the presence
- FIX : the phone is no longer notified while the user reads Dolibarr on his computer without clicking - 1.2.0
  - moving the mouse and scrolling count as activity, not only clicks and keys
  - back after a pause, he is seen active at once, no longer up to a minute later

## 1.1

- FIX : the bar of actions of a received message no longer covers its text, which can be selected - 1.1.1
  - it goes beside the bubble, or above it when there is no room
  - no bar shows while a text is being selected with the mouse
- FIX : the scheduled jobs of DoliTalk show their name instead of their key - 1.1.0
  - activate the module again: the jobs keep their settings, none is added twice

## 1.0

- FIX : a script of another module submitting all the forms of the page no longer cancels its post - 1.0.2
  - e.g. « Select » in the search dialog of the sirene module filled nothing anymore
- FIX : on a touch screen, the « ⋯ » of the messages of colleagues was cut off on the left - 1.0.1
  - it goes on the right of their bubble, its inner side
- NEW : first published version, zip of each version on GitHub, version block in the setup - 1.0.0
  - messages between colleagues, groups, threads of the cards, files, reactions, calls, application for the phone
  - the setup tells whether a newer version is published, with the page of the module and the releases

## 0.24

- NEW : a message begun and not sent is kept as a draft of its conversation - 0.24.0
  - back when the conversation is opened again, after closing the panel or on another page; the message answered too
  - « Draft : » and its start in the list of the conversations; gone once sent or emptied, or after 30 days

## 0.23

- NEW : the thread of the card has its own head above the bubble when it has messages - 0.23.0
  - a square with the icon of the object, a red badge for the unread, the count and the last message in its name
  - a click opens « This card »; the header of the thread shows the same square

## 0.22

- NEW : « Mark all as read », in the menu of the bubble and of its icon in Inbox - 0.22.0
  - every conversation of the list up to its last message, muted ones too; the others told as when one is read
  - shown only while something is unread; the heads and the notifications of the system go away

## 0.21

- NEW : the details show the 5 last files of the conversation, « All the files (N) » lists them all - 0.21.0
  - the whole conversation from the server, by page of 30, with who sent each file and when
  - a button on each file goes to its message in the conversation

## 0.20

- NEW : search in the open conversation, the loupe of its header - 0.20.0
  - « 3 / 12 », older and newer (Enter, Shift+Enter), the words stressed, Escape closes it
  - the occurrences listed in the details when they are shown; files found by their name, in the search of all too

## 0.19

- NEW : details of the conversation in a third column, when the panel fills its place (Inbox, application) - 0.19.0
  - who: portrait, job, status; in Inbox « Write a mail », and his card for who may read the users
  - the cards named (#reference) and the files shared in the last messages; button to show or hide it

## 0.18

- NEW : DoliTalk in the application of the module Inbox, a space of its own next to the switch of the theme - 0.18.0
  - the panel fills the space, in the colours of Inbox; who writes (portrait, preview) in the rail above its icon
  - right click on its icon: status, sounds, settings, remove it from Inbox (for the user, TALK_INBOX)
  - settings « Inbox » when the module is there; module to activate again (hook context inbox)

## 0.17

- FIX : buttons of the header round, with a disc on hover and the ripple of Dolibarr on click - 0.17.4

- FIX : frame still drawn in the field to write by a module forcing the textarea border with !important - 0.17.3
  - border and background of the field forced too

- FIX : frame and scrollbar inside the field to write - 0.17.2
  - textarea rules of the theme no longer draw a frame in the pill; scrollbar only past the largest height
  - stylesheet loaded again with the date of the file: no old one kept by the browser after an update

- FIX : picker of emojis on a dark theme and on a phone - 0.17.1
  - Escape closing the picker no longer closes the panel; focus of the field seen on the dark theme
  - whole width on a phone, no Shift + click help on a touch screen

- NEW : emojis in the field to write, which becomes one pill (clip, emojis, text, send) - 0.17.0
  - picker: search in 5 languages, recent ones kept per user, groups; « :word » offers the emojis as you type
  - typed smileys turned into emojis (Backspace undoes it, setting per user); 1 to 3 emojis alone drawn large

## 0.16

- FIX : emojis refused by the database on a connection in utf8 (message not sent) - 0.16.1
  - messages, names of groups and status: emojis stored encoded, shown as typed, found by the search
  - emojis taken out of the names of the files joined

- FIX : thread of an object of another module kept only while its card may be read (audit DTALK-002) - 0.16.0 (reactivate: column)
  - the module of the object answers the hook dolitalkCanReadObject; else the card opened in the last 7 days
  - past it: out of the list, the search, the mentions and the notifications until the card is opened again

## 0.15

- NEW : preview of a new message in a bubble beside its portrait, chosen by each user - 0.15.0
  - the only message not read, × marks it read; right click on the portrait: read, preview off or on, mute, close
  - settings: all, direct and mentions (default of the administrator), never; the bubble held down follows the pointer
  - Dolibarr.tools.talk.unreadFrom() and the event dolitalk:unread for the other modules (CollabTrack)

## 0.14

- NEW : Jitsi Meet server of the company with Docker, for the calls (dev/jitsi) - 0.14.0
  - jitsi.sh: settings and random keys out of the web root, token authentication, settings to type in DoliTalk
  - proxy example (nginx), checks and limits in dev/jitsi/README.md

## 0.13

- FIX : unread counted twice, on the portrait and on the button: the button counts only the others - 0.13.3
- FIX : phone installing « Dolibarr » instead of DoliTalk: a page of DoliTalk when not connected - 0.13.2
  - not connected (no session, no device): page of DoliTalk with its manifest, log in or pair, never the login page of Dolibarr
  - opened in the browser of another application (QR code scanner): told to open it in Chrome, before the pairing too
  - Android: help of the menu of Chrome when it offers nothing; HTTPS needed said
- FIX : photos of the colleagues missing on a paired phone (no session for viewimage.php): served by DoliTalk - 0.13.1
- NEW : images and files opened over the page in a viewer, DocStudio when installed - 0.13.0
  - a click on an image or a PDF shows it (arrows between the images of the message, download, new tab)
  - other modules may offer their viewers (hook dolitalkFileViewers, read-only access DoliTalkFileAccess)
  - the theme no longer dims the pictos of DoliTalk (link, at, share)

## 0.12

- FIX : the phone icons (voice call, phone settings) were nearly invisible, dimmed by the theme - 0.12.10
- FIX : « Manage all the groups » never adds oneself to a group: an administrator of the group does it (audit DTALK-005) - 0.12.9
- FIX : Refused mention: names given back only for the colleagues of the directory (audit DTALK-004) - 0.12.8
- FIX : Group left: its last message before the departure in the list, never the ones after (audit DTALK-003) - 0.12.7
- FIX : Notifications of the thread of a card only to who may still read the object (audit DTALK-001) - 0.12.6
- FIX : Pages of a phone (application, pairing) with a head of their own: no code of the other modules runs in them (audit RLTM-008) - 0.12.5
- FIX : Phones refused when the module Real time is turned off, no path of its own to it (audit RLTM-003) - 0.12.4
- FIX : Phone accepted on the computer by the number it shows, picked among 3, or « Not my phone » (audit RLTM-002) - 0.12.3
- FIX : Own reaction shown with a blue background instead of an outline - 0.12.2
- FIX : Tools of an own message cut by the edge of a narrow panel: above the bubble when there is no room beside - 0.12.1

- NEW : Linked threads (lot T5): the threads of the cards around a card, opened without leaving the panel - 0.12.0
  - Objects linked in Dolibarr, third party and project; on a third party or a project, its cards with a thread
  - Button « Linked threads (n) » under the header, list on the left in a wide panel, « Back to » the card thread
  - Only threads with messages whose card the user may open, each one checked with the rights of the card

## 0.11

- NEW : Calls by a video service plugged in, Jitsi Meet first (lot T8) - 0.11.0 (reactivate the module: new table)
  - Voice and video in direct conversations and groups, in a window of its own; a message with Join for 3 hours
  - Ring of 30 s at one place with Join and Ignore, sound « Call », notification of the system DoliTalk closed
  - Setup: service (none by default), Jitsi address, optional token (secret kept encrypted); hook for other services

## 0.10

- FIX : Application page shown at once, without the animation of the panel growing from the bubble - 0.10.1

- NEW : Phone connected to DoliTalk only, paired by QR code (trusted devices of Real time 1.3) - 0.10.0
  - The QR code asks the computer to accept the phone; the phone then opens DoliTalk only, never Dolibarr
  - Settings « My phones »: see and disconnect them, one or all; notifications of the system from the phone too

## 0.9

- NEW : Notifications of the system, DoliTalk closed (lot T6b, Web Push of the module Real time 1.2) - 0.9.0
  - Per device: who wrote and the start of the text (default), who wrote only, or « New message » only; a test
  - One notification per conversation, closed when read, a click opens it; none while busy, on leave or active
  - Sent after the answer to the author, in the language of each user; number of unread on the icon
- FIX : Install banner offered before the panel was built (error in the console)

## 0.8

- NEW : Installable application (lot T6a) - 0.8.0 (reactivate the module: new setting)
  - app.php: DoliTalk in the whole window, its own manifest, icon and service worker, unread count on the icon
  - Install on this computer (Chrome, Edge) or on a phone by QR code (Android, iPhone), cards opened in the browser
  - Setting: offer the installation on a phone by QR code (yes by default)

## 0.7

- NEW : Search, notifications, retention (lot T5) - 0.7.0 (reactivate the module: planned job)
  - Search in one's own direct messages, groups and followed threads, results highlighted, a click opens the message
  - Notifications of the browser when Dolibarr is not in front, asked by each user (silent, none while busy)
  - Messages kept 1 year in conversations and groups, without limit in card threads by default (two settings)

## 0.6

- FIX : Quotes without the coloured border, a faint quote mark behind instead - 0.6.1

- NEW : Reactions and files (lot T4b) - 0.6.0 (reactivate the module: new tables)
  - Six reactions per message (one per person), shown under the bubble with who gave them
  - Files by the clip, drag and drop or paste of a screenshot: images as thumbnails, other files downloaded
  - Limits and checks of the setup of Dolibarr (size, antivirus, executable files), files removed with their message

## 0.5

- NEW : Replies, mentions, references of objects (lot T4a) - 0.5.0
  - Reply to a message (quoted above, a click goes back to it), mention a colleague with @ (own sound, only colleagues who may read)
  - #reference of a proposal, order, invoice, product... linked to its card for those allowed to open it
  - Threads of cards written in or mentioned in: listed in Conversations, followed or not by the bell

## 0.4

- NEW : Groups (lot T3) - 0.4.0 (reactivate the module: new column)
  - New group by picking colleagues or following a group of users of Dolibarr (joins and leaves with it)
  - Members screen: rename, add, remove, administrators, archive (read only), leave and join again
  - Right Manage all the groups: every group of the company, without reading their messages

## 0.3

- FIX : Folded bubble, Escape held, buttons of the panel - 0.3.2
  - Folded: a tab on the edge that opens the panel and slides along the edge
  - Escape held hides the bubble and the panel until released, nothing closed
  - Cancel and Save always visible at the bottom, message tools shown after a short rest of the pointer

- FIX : Look of the panel - 0.3.1
  - Tighter corners at the top, one header height, thin scrollbars in the colour of the theme
  - Bubbles as wide as their text, initials for the users without photo
  - The thread of a card always on one column

- NEW : Status, presence and movable panel (lot T2b) - 0.3.0
  - Coloured dot on the portraits and the bubble: online, away, busy, on leave (module Leave), offline
  - Status chosen by each user with duration and message, busy silences sounds, writers are told
  - Open panel moved by its header and resized by its edges, two columns when wide enough, kept per user
  - Modern look (rounded panel and bubbles, pill badges, panel growing from the bubble), red button to confirm a removal

## 0.2

- NEW : Bubble on every page and direct messages (lot T2) - 0.2.0
  - Tabs This card, Conversations, Colleagues, wide view, mute, « is writing »
  - Portraits of who writes beside the bubble, sounds played once across tabs
  - Bubble moved or folded by each user, place set by the administrator, other floating bubbles avoided

## 0.1

- NEW : Thread of the cards (lot T1) - 0.1.0
  - Rights, access checked at every call (internal active users only, key of the card, right to read the object)
  - Write, change, remove his messages, read state and unread count, plain text only
  - Real time with the module Real time, polling without it
  - Threads of the cards on by default, can be turned off in the setup (messaging between colleagues only)
