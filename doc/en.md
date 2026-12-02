# DoliTalk

Messaging between the users of Dolibarr, as simple as on a phone.

## The bubble

A round bubble at the bottom left of every Dolibarr page opens the messaging. Its red badge counts the unread messages; a right click on the bubble offers **Mark all as read**. The panel has three tabs:

- **This card** (on a card only): the thread of the card (third party, proposal, order, invoice, product, project...), to talk about the object with colleagues.
- **Conversations**: your conversations with colleagues, unread ones first, with the last message.
- **Colleagues**: type a name to find a colleague, a click opens the conversation with them. The conversation exists from the first message.

The panel can be resized by its edges: wide enough, it shows the list on the left and the conversation on the right. The **Enlarge** button switches to a large size.

## Writing

- Enter sends, Shift + Enter goes to the next line. Links become clickable.
- Everyone can change or remove their own messages (hover the message). A removed message leaves the mention « Message removed ».
- With the module **Real time** in mode Instant, « X is writing… » is shown while your colleague types.
- The bell of the header **mutes** a conversation: no sound and no portrait for it, its messages stay counted in grey.
- **Reply** to a message (hover the message, arrow): it is quoted above your answer; a click on the quote goes back to the message.
- **Mention** a colleague: type **@** then the start of their name and choose them (arrows and Enter, or click). They hear the sound « Mention » even when the conversation is muted. On the thread of a card, only the colleagues who may open this card are offered; a colleague mentioned then follows the thread.
- A **reference** after **#** (#PR2611-0042, #CO2611-0001, a reference of a product…) becomes a link to its card for those allowed to open it; for the others it stays text.
- **React** to a message (hover, face): 👍 ❤️ 😂 😮 😢 🙏, one reaction per person; the same one again removes it. Hovering a reaction shows who gave it.
- **Join files**: paper clip, drag and drop on the conversation, or paste a screenshot (Ctrl + V). Images show as thumbnails. A click opens the image or the PDF over the page (arrows to go through the images of the message, download, opening in a tab); with the module DocStudio, its viewer opens, also for Office, CSV and text files. Other files are downloaded. On a paired phone, PDF files are downloaded. Size at most and checks (antivirus, executable files): those of the setup of Dolibarr; 10 files at most per message. Removing the message removes its files.
- The **threads of cards** where you wrote or were mentioned show in Conversations; a click opens the card with its thread. The bell of the header of the thread stops or resumes following it.
- **Linked threads**: on a card, the button **Linked threads (n)** under the header lists the threads of the cards around it: the objects linked to it in Dolibarr (the proposal of an order, its invoices, its shipments...), its third party and its project; on a third party or a project, its cards that have a thread. Only the threads that have messages and whose card you may open are shown. A click opens the thread in the panel, **Back to** returns to the thread of the card. Wide panel: the list shows on the left.
- **Draft**: a message begun and not sent stays in the field of its conversation, with the message you were answering: close the panel, go to another conversation or another page, it is back when you open it again. The list Conversations shows it (« Draft: » and its start). It is kept in this browser only (not on another computer nor on the phone), without the joined files, and goes away once sent, when the field is emptied or after 30 days.

## When a message arrives

- **Panel closed**: the portrait of your colleague appears above the bubble, with their number of messages. On hover the portraits spread out and show the names; a click opens the conversation. To close a portrait without reading, stay a second on it (or press Shift) and click the cross: the conversation stays unread. The portraits stay from one page to the next.
- **Preview**: when it is the only message not read in the conversation, it shows in a bubble beside the portrait (3 lines at most). The cross marks it read, the portrait stays to answer; a click on the text opens the conversation; A right click on a portrait or its bubble (long press on a touch screen) opens its options: open the conversation, mark as read, stop showing the preview (or show it again), mute, close the portrait. In your settings: all conversations, direct conversations and mentions, or never; the conversations turned off can be shown again there. No bubble with the status Busy or On holiday.
- **Sound**: a sound tells of a message you do not see arrive. It plays only once, in the tab you look at (else the last one used), even with several Dolibarr tabs open. The browser plays a sound only after a first click in the page.

**Search**: the field at the top of Conversations searches your direct messages, your groups and the threads of cards you follow (two letters at least, a name also finds its mentions). A click opens the conversation on the message found.

## Search in a conversation

The loupe of the header of a conversation searches in it only: « 3 / 12 », Enter for the older one, Shift+Enter for the more recent one, Escape to close. The words found are stressed; on a wide screen, the column Details lists the results. Files are found by their name, here as in the search of all the conversations.

## Groups

With the right **Create groups**, the button **New group** of the tab Conversations makes a conversation with several people: give it a name, then

- **pick colleagues**: the members are fixed, the administrators of the group add or remove people later;
- or **follow a group of users** of Dolibarr: who is put in that group of users joins the conversation, who is taken out leaves it. A planned job catches up the rest every hour (right given or taken, user enabled again).

The button **Members** in the header of a group opens its card: members, rename, add members, name other administrators, take someone out, archive. An archived group can still be read but nobody writes in it any more; it can be brought back.

Everyone can **leave** a group. This choice is kept: a group following a group of users does not put them back. Groups left and archived are folded at the bottom of the list of conversations, with a button **Join** to come back. Someone taken out by an administrator cannot come back by themselves.

## Calls

When the administrator chose a **video service** (Jitsi Meet), the buttons **Voice call** and **Video call** appear in the header of a direct conversation or a group (never in the thread of a card).

- The call opens in a **window of its own** at the service: you go on working in Dolibarr. DoliTalk carries neither voice nor video and records nothing.
- It leaves a message in the conversation with **Join**, valid 3 hours.
- The members connected hear a **ring** of about 30 s, once, with Join and Ignore; DoliTalk closed, a notification of the system (when turned on). Nothing while busy, on leave, or for a muted conversation.
- The sound « Call » is set like the other sounds.

**Your own Jitsi server**: the folder `dev/jitsi/` of the module installs Jitsi Meet with Docker on a server of the company, so that only the users of Dolibarr open rooms (signed token). `dev/jitsi/jitsi.sh init https://meet.example.com`, `start`, then `dolibarr` prints what to type in the setup. Details: `dev/jitsi/README.md`.

## Settings of each user

The cog of the panel opens your settings:

- **Sounds**: turn them off, set the volume of each of the three sounds: direct message, group and card thread, mention of you (Listen button).
- **Notifications**: a notification of the browser when Dolibarr is not in front (the browser asks for your permission once). None with the status Busy or On leave.
- **Bubble**: move it, fold it on the edge, put it back at its place. Folded, it becomes a tab at the edge of the screen: a click opens the messaging, drag it along the edge to place it, and « Unfold the bubble » (right click) makes it round again.

Hold the **Escape** key: the bubble and the messaging fade away to see the page, and come back when released (nothing is closed).

The same actions are in the menu of a **right click** on the bubble (long press on a touch screen). To move it: hold the bubble down a moment then drag it, or choose « Move the bubble » then drag it (or use the arrow keys, Enter to confirm, Escape to cancel). It sticks to the nearest corner and keeps its place when the window changes size. Your settings follow you on all your computers.

## Application

DoliTalk also opens as an **application**: a window of its own, without the menus of Dolibarr, with its icon in the task bar and the number of unread messages on it.

- Menu of the bubble (right click) or settings: **Open the application**, then **Install DoliTalk on this computer** (Chrome or Edge, on Windows and Linux).
- **Install on my phone**: a QR code to scan with the camera, valid once, 5 minutes. The phone asks to connect and shows a **number of 2 digits**; your computer offers 3 numbers: touch the one of the phone (or « Not my phone »). Nothing is connected without this choice, and a wrong number refuses the phone: if the QR code was seen by someone else (shared screen), your phone shows no number. The phone then opens **DoliTalk only**, without any session of Dolibarr: a card (invoice, proposal...) opens in the browser and asks for the usual login. It stays connected while it is used (30 days without use by default, 180 days at most) and falls by itself when the password changes, the account is disabled or the access is removed. Settings, **My phones**: see and disconnect your phones. Then Android offers « Install »; on an iPhone (iOS 16.4 or later), Safari, Share button, then « Add to Home Screen ». Without the module Real time 1.3 (or when the administrator turned the trusted devices off), the QR code carries the address only and the phone logs in with your login and password.
- A card (#reference, thread of a card) opens in the browser, not in the application.
- **Notifications even with DoliTalk closed** (with the module Real time 1.2 or later): settings, section Notifications, « Notify me on this device, even with DoliTalk closed », one device at a time (computer, phone). Your choice: who wrote and the start of the text (default), who wrote only, or « New message » only. One notification per conversation, replaced by the next one, closed when you read the conversation; a click opens the conversation. Nothing while busy or on leave, nor while you use Dolibarr. The notification passes, encrypted, through the service of your browser (Google, Apple or Mozilla). Button « Send a test ».
- Limits: no icon near the clock; the browser must run (even without a window); on an iPhone, only from the application added to the home screen.

## In Inbox

With the module **Inbox**, DoliTalk has its place in the rail on the left of Inbox, just above the switch of the theme: a click opens it on the whole page (conversations on the left, the conversation on the right), in the colours of Inbox, without the bubble.

- The number of unread messages shows on the icon (setting: a dot instead).
- Who writes to you shows in the rail, above the icon (3 portraits at most), with the start of the message beside it; a click opens the conversation.
- Wide screen: a third column **Details** (button ⓘ of the header to hide it) shows the person (job, status, **Write a mail**, his card if you may read the users), the cards named (#reference) and the 5 last files shared; « All the files (N) » lists them all, and the button beside a file goes to its message.
- Right click (or long press) on the icon: **Mark all as read** (while something is unread), Do not disturb, Change my status, Mute the sounds, Settings, **Remove DoliTalk from Inbox**.
- Removed, DoliTalk leaves Inbox for you only; your conversations stay in the bubble of the other pages. To bring it back: settings of DoliTalk, section **Inbox**, « Show DoliTalk in Inbox ».
- While you are in the mail, DoliTalk behaves as the closed bubble: the messages stay unread and the sounds play.

## Status and presence

A coloured dot on the portraits shows whether a colleague is there: **online** (green), **away** (orange, after 10 minutes without activity), **busy** (red), **on leave** (purple, from an approved leave of the module Leave), **offline** (grey ring). Your own status is on the bubble.

- Click your dot in the header of the panel (or right click the bubble) to choose your status: automatic, away, busy or invisible, with a duration and a personal message (« In a meeting until 3 pm »).
- **Busy** and **On leave** turn off the sounds, the notifications and the animation of the portraits; your messages still arrive. Whoever writes to you sees you will read later.
- **Invisible**: you look offline but you can read and write.
- The administrator may hide the presence for everyone. Only the last activity is kept, no history.

## Moving the panel

Once open, the panel is moved by dragging its header (or Alt + arrows). It stays whole on screen, under the top menu, and is found at the same place on all your computers. Pull an edge or a corner to change its size (Alt + Shift + arrows on the keyboard); from 560 px wide, the list and the conversation show side by side. The button Enlarge switches to a large size and back; double click a corner for the default size. Double click the header (or « Attach the panel to the bubble » in the menu of the bubble) to put it back beside the bubble.

## Bubbles of other modules

If another module puts a bubble in the same corner, both line up side by side, always in the same order. A bubble you moved yourself no longer moves.

## Setup (administrator)

- **Threads of the cards**: turn them off to keep DoliTalk for conversations between colleagues.
- **Messages a user may send per minute**: protection against sending in a loop (20 by default).
- **Distance of the bubble** to the left edge and to the bottom of the screen (20 px by default).
- **Show the presence of the colleagues**: No so that nobody sees the status of the others.
- **Keep the messages of the conversations and groups** (1 year by default) and **of the threads of the cards** (without limit by default): every night a planned job removes older messages and their files; an emptied conversation keeps its members.
- **Users may move the bubble**: No to impose its place (everyone can still fold it).
- **Preview of the messages beside the portraits**: the starting choice of each user (direct conversations and mentions by default); each one can change it in the settings.

## Rights

No right is given by default. Grant them per user or per group of users:

- **Use the messaging**: tabs Conversations and Colleagues. Only the users with this right appear in Colleagues and can receive a message.
- **Use the threads of the cards**: read and write the thread of the cards the user can open.
- **Create groups**: button New group; its creator is its administrator.
- **Manage all groups**: button All the groups; rename, change the members and archive any group, without reading its messages when not a member; one never adds oneself (an administrator of the group does it).

A user linked to a third party (customer or supplier account) never has access, even with a right checked. If a colleague loses their access, the conversation with them can still be read but no longer answered.

## Privacy

- Text only: nothing is read as HTML.
- The messages stay in the database of Dolibarr. The real time service carries numbers only, never the text.
- An administrator has no screen to read the messages of others.
- Thread of a card: it stays visible (list, search, notifications) only to who may still read the card. For the objects of other modules that do not tell it themselves, the card must have been opened in the last 7 days.

## Real time

With the module **Real time** (mode Fast or Instant), new messages appear at once. Without it, an open conversation is refreshed every 20 seconds and the unread counts every minute.

## Requirements

Dolibarr 24 or later, or Dolibarr 18 to 23 with the module BackportDolContext.
