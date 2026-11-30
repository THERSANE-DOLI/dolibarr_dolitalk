# DoliTalk

Messaging between the users of Dolibarr, as simple as a phone messaging app.

## What this version does

- **Thread of the card**: on each card (third party, proposal, order, invoice, product, project...), a button at the bottom left opens the discussion thread of this card. Colleagues write there to talk about the object.
- Enter sends, Shift + Enter goes to the next line. Links become clickable.
- Everyone can change or remove his own messages (hover the message). A removed message leaves « Message removed ».
- The number of unread messages of the thread shows on the button.
- The administrator may turn the threads of the cards off (setup of the module, « Threads of the cards ») to keep DoliTalk to the discussions between colleagues.

Direct messages, groups and the bubble on every page come with the next versions.

## Rights

No right is given by default. Grant them by user or by group of users:

- **Use the threads of the cards**: read and write the thread of the cards the user can open.
- **Use the messaging**, **Create groups**, **Manage all the groups**: for direct messages and groups (next versions).

A user linked to a third party (customer or supplier account) never has access, even with a right checked. The right to read the card is checked at every call.

## Privacy

- Text only: nothing is read as HTML.
- Messages stay in the database of Dolibarr. The real time service carries numbers only, never the text.
- An administrator has no screen to read the messages of the others.

## Real time

With the module **Real time** (mode Fast or Instant), new messages show at once. Without it, an open thread is refreshed every 20 seconds and the unread count every minute.

## Requirements

Dolibarr 24 or more, or Dolibarr 18 to 23 with the module BackportDolContext.
