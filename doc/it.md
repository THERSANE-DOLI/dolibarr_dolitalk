# DoliTalk

Messaggistica tra gli utenti di Dolibarr, semplice come quella di un telefono.

## Cosa fa questa versione

- **Conversazione della scheda**: su ogni scheda (terza parte, preventivo, ordine, fattura, prodotto, progetto...), un pulsante in basso a sinistra apre la conversazione di questa scheda. I colleghi vi scrivono per parlare dell'oggetto.
- Invio spedisce, Maiusc + Invio va a capo. I link diventano cliccabili.
- Ognuno può modificare o eliminare i propri messaggi (passando sul messaggio). Un messaggio eliminato lascia « Messaggio eliminato ».
- Il numero di messaggi non letti della conversazione appare sul pulsante.
- L'amministratore può disattivare le conversazioni delle schede (configurazione del modulo, « Conversazioni delle schede ») per riservare DoliTalk alle discussioni tra colleghi.

I messaggi diretti, i gruppi e la bolla su ogni pagina arrivano con le prossime versioni.

## Permessi

Nessun permesso è dato per impostazione predefinita. Concedeteli per utente o per gruppo di utenti:

- **Usare le conversazioni delle schede**: leggere e scrivere la conversazione delle schede che l'utente può aprire.
- **Usare la messaggistica**, **Creare gruppi**, **Gestire tutti i gruppi**: per i messaggi diretti e i gruppi (prossime versioni).

Un utente collegato a una terza parte (account cliente o fornitore) non ha mai accesso, anche con un permesso spuntato. Il diritto di leggere la scheda è verificato a ogni chiamata.

## Riservatezza

- Solo testo: nulla è interpretato come HTML.
- I messaggi restano nel database di Dolibarr. Il servizio tempo reale trasporta solo numeri, mai il testo.
- Un amministratore non ha alcuna schermata per leggere i messaggi degli altri.

## Tempo reale

Con il modulo **Tempo reale** (modalità Rapida o Istantanea), i nuovi messaggi appaiono subito. Senza di esso, una conversazione aperta è aggiornata ogni 20 secondi e il numero di non letti ogni minuto.

## Requisiti

Dolibarr 24 o successivo, oppure Dolibarr da 18 a 23 con il modulo BackportDolContext.
