# DoliTalk

Messaggistica tra gli utenti di Dolibarr, semplice come quella di un telefono.

## La bolla

Una bolla rotonda in basso a sinistra di tutte le pagine di Dolibarr apre la messaggistica. Il suo badge rosso conta i messaggi non letti; un clic destro sulla bolla propone **Segna tutto come letto**. Il pannello ha tre schede:

- **Questa scheda** (solo su una scheda): il filo della scheda (soggetto terzo, preventivo, ordine, fattura, prodotto, progetto...), per parlare dell'oggetto con i colleghi.
- **Conversazioni**: le tue conversazioni con i colleghi, prima quelle non lette, con l'ultimo messaggio.
- **Colleghi**: digita un nome per trovare un collega, un clic apre la conversazione. La conversazione esiste dal primo messaggio.

Il pannello si ridimensiona dai bordi: abbastanza largo, mostra l'elenco a sinistra e la conversazione a destra. Il pulsante **Ingrandisci** passa a una dimensione grande.

## Scrivere

- Invio invia, Maiusc + Invio va a capo. I link diventano cliccabili.
- Ognuno può modificare o eliminare i propri messaggi (passando sul messaggio). Un messaggio eliminato lascia la dicitura « Messaggio eliminato ».
- Con il modulo **Tempo reale** in modalità Istantanea, « X sta scrivendo… » appare mentre il collega digita.
- La campanella dell'intestazione **silenzia** una conversazione: né suono né ritratto, i suoi messaggi restano contati in grigio.
- **Rispondere** a un messaggio (passando sul messaggio, freccia): viene citato sopra la risposta; un clic sulla citazione riporta al messaggio.
- **Menzionare** un collega: digiti **@** e l'inizio del suo nome e lo scelga (frecce e Invio, o clic). Sente il suono « Menzione » anche se la conversazione è silenziata. Nel filo di una scheda sono proposti solo i colleghi che possono aprire questa scheda; un collega menzionato segue poi il filo.
- Un **riferimento** preceduto da **#** (#PR2611-0042, #CO2611-0001, un riferimento di prodotto…) diventa un link alla sua scheda per chi può aprirla; per gli altri resta testo.
- **Reagire** a un messaggio (passandoci sopra, faccina): 👍 ❤️ 😂 😮 😢 🙏, una reazione per persona; la stessa di nuovo la toglie. Passando su una reazione si vede chi l'ha data.
- **Allegare file**: graffetta, trascinamento sulla conversazione, o incollare una schermata (Ctrl + V). Le immagini appaiono in miniatura. Un clic apre l'immagine o il PDF sopra la pagina (frecce per scorrere le immagini del messaggio, download, apertura in una scheda); con il modulo DocStudio si apre il suo visualizzatore, anche per i file Office, CSV e di testo. Gli altri file si scaricano. Su un telefono associato, i PDF si scaricano. Dimensione massima e controlli (antivirus, file eseguibili): quelli della configurazione di Dolibarr; al massimo 10 file per messaggio. Eliminare il messaggio elimina i suoi file.
- I **fili delle schede** in cui ha scritto o è stato menzionato compaiono in Conversazioni; un clic apre la scheda con il suo filo. La campanella dell'intestazione del filo interrompe o riprende il seguito.
- **Fili collegati**: su una scheda, il pulsante **Fili collegati (n)** sotto l'intestazione elenca i fili delle schede intorno ad essa: gli oggetti collegati in Dolibarr (il preventivo di un ordine, le sue fatture, le sue spedizioni...), il suo soggetto terzo e il suo progetto; su un soggetto terzo o un progetto, le sue schede che hanno un filo. Sono mostrati solo i fili con messaggi e la cui scheda può aprire. Un clic apre il filo nel pannello, **Torna a** riporta al filo della scheda. Pannello largo: l'elenco appare a sinistra.
- **Bozza**: un messaggio iniziato e non inviato resta nel campo della sua conversazione, con il messaggio a cui rispondeva: chiuda il pannello, passi a un'altra conversazione o a un'altra pagina, alla riapertura è di nuovo lì. L'elenco Conversazioni la mostra (« Bozza: » e il suo inizio). È conservata solo in questo browser (non su un altro computer né sul telefono), senza i file allegati, e sparisce all'invio, quando il campo viene svuotato o dopo 30 giorni.

## Quando arriva un messaggio

- **Pannello chiuso**: il ritratto del collega appare sopra la bolla, con il numero dei suoi messaggi. Al passaggio i ritratti si aprono a ventaglio e mostrano i nomi; un clic apre la conversazione. Per chiudere un ritratto senza leggere, resta un secondo sopra (o premi Maiusc) e clicca sulla croce: la conversazione resta non letta. I ritratti restano da una pagina all'altra.
- **Anteprima**: se è l'unico messaggio non letto della conversazione, appare in una nuvoletta accanto al ritratto (al massimo 3 righe). La croce lo segna come letto, il ritratto resta per rispondere; un clic sul testo apre la conversazione; Il clic destro su un ritratto o sulla sua nuvoletta (pressione lunga su uno schermo tattile) apre le sue opzioni: aprire la conversazione, segnare come letto, non mostrare più l'anteprima (o rimostrarla), silenziare, chiudere il ritratto. Nelle sue impostazioni: tutte le conversazioni, conversazioni dirette e menzioni, oppure mai; le conversazioni spente si possono rimostrare lì. Nessuna nuvoletta con lo stato Occupato o In ferie.
- **Suono**: un suono avvisa di un messaggio che non vedi arrivare. Suona una sola volta, nella scheda che stai guardando (altrimenti l'ultima usata), anche con più schede di Dolibarr aperte. Il browser riproduce un suono solo dopo un primo clic nella pagina.

**Cercare**: il campo in alto in Conversazioni cerca nei messaggi diretti, nei gruppi e nei fili delle schede che segue (almeno due lettere, un nome trova anche le sue menzioni). Un clic apre la conversazione sul messaggio trovato.

## Cercare in una conversazione

La lente dell'intestazione di una conversazione cerca solo in questa: « 3 / 12 », Invio per la più vecchia, Maiusc+Invio per la più recente, Esc per chiudere. Le parole trovate sono evidenziate; su schermo largo, la colonna Dettagli elenca i risultati. I file si trovano dal loro nome, qui come nella ricerca in tutte le conversazioni.

## Gruppi

Con il permesso **Creare gruppi**, il pulsante **Nuovo gruppo** della scheda Conversazioni crea una conversazione a più persone: le dia un nome, poi

- **scelga dei colleghi**: i membri sono fissi, gli amministratori del gruppo ne aggiungono o tolgono in seguito;
- oppure **segua un gruppo di utenti** di Dolibarr: chi entra in quel gruppo di utenti si unisce alla conversazione, chi ne esce la lascia. Un lavoro pianificato recupera il resto ogni ora (permesso dato o tolto, utente riattivato).

Il pulsante **Membri** nell'intestazione di un gruppo apre la sua scheda: membri, rinominare, aggiungere membri, nominare altri amministratori, togliere qualcuno, archiviare. Un gruppo archiviato resta leggibile ma nessuno ci scrive più; può essere ripristinato.

Ognuno può **lasciare** un gruppo. Questa scelta viene mantenuta: un gruppo che segue un gruppo di utenti non rimette dentro la persona. I gruppi lasciati e archiviati sono raccolti in fondo all'elenco delle conversazioni, con un pulsante **Rientrare** per tornare. Chi è stato tolto da un amministratore non può tornare da solo.

## Chiamate

Se l'amministratore ha scelto un **servizio video** (Jitsi Meet), i pulsanti **Chiamata vocale** e **Videochiamata** appaiono nell'intestazione di una conversazione diretta o di un gruppo (mai nel filo di una scheda).

- La chiamata si apre in una **finestra a parte** presso il servizio: si continua a lavorare in Dolibarr. DoliTalk non trasporta né voce né video e non registra nulla.
- Lascia un messaggio nella conversazione con **Unirsi**, valido 3 ore.
- I membri collegati sentono uno **squillo** di circa 30 s, una sola volta, con Unirsi e Ignorare; con DoliTalk chiuso, una notifica di sistema (se attivata). Nulla con lo stato Occupato o In ferie, o per una conversazione silenziata.
- Il suono « Chiamata » si regola come gli altri suoni.

**Un proprio server Jitsi**: la cartella `dev/jitsi/` del modulo installa Jitsi Meet con Docker su un server dell'azienda, in modo che solo gli utenti di Dolibarr aprano stanze (token firmato). `dev/jitsi/jitsi.sh init https://meet.example.com`, `start`, poi `dolibarr` mostra cosa inserire nella configurazione. Dettagli: `dev/jitsi/README.md`.

## Impostazioni di ciascuno

La rotella del pannello apre le tue impostazioni:

- **Suoni**: disattivarli, regolare il volume di ciascuno dei tre suoni: messaggio diretto, gruppo e filo della scheda, menzione di lei (pulsante Ascolta).
- **Notifiche**: una notifica del browser quando Dolibarr non è in primo piano (il browser chiede il consenso una volta). Nessuna con lo stato Occupato o In ferie.
- **Bolla**: spostarla, ridurla sul bordo, rimetterla al suo posto. Ridotta, diventa una linguetta sul bordo dello schermo: un clic apre la messaggistica, trascinala lungo il bordo per posizionarla, e « Apri la bolla » (clic destro) la rende di nuovo rotonda.

Tieni premuto il tasto **Esc**: la bolla e la messaggistica scompaiono per vedere la pagina, e tornano al rilascio (nulla viene chiuso).

Le stesse azioni sono nel menu del **clic destro** sulla bolla (pressione lunga su uno schermo tattile). Per spostarla: tieni premuta la bolla un istante poi trascinala, oppure scegli « Sposta la bolla », poi trascinala (o usa le frecce, Invio per confermare, Esc per annullare). Si aggancia all'angolo più vicino e mantiene il suo posto quando la finestra cambia dimensione. Le tue impostazioni ti seguono su tutti i tuoi computer.

## Applicazione

DoliTalk si apre anche come **applicazione**: una finestra propria, senza i menu di Dolibarr, con la sua icona nella barra delle applicazioni e il numero di messaggi non letti.

- Menu della bolla (clic destro) o impostazioni: **Aprire l'applicazione**, poi **Installare DoliTalk su questo computer** (Chrome o Edge, su Windows e Linux).
- **Installare sul mio telefono**: un codice QR da scansionare con la fotocamera, valido una volta, 5 minuti. Il telefono chiede di collegarsi e mostra un **numero di 2 cifre**; il computer propone 3 numeri: tocchi quello del telefono (o « Non è il mio telefono »). Senza questa scelta non si collega nulla, e un numero sbagliato rifiuta il telefono: se il codice QR è stato visto da qualcun altro (schermo condiviso), il suo telefono non mostra alcun numero. Il telefono apre poi **solo DoliTalk**, senza sessione di Dolibarr: una scheda (fattura, preventivo...) si apre nel browser e chiede l'accesso abituale. Resta collegato finché viene usato (30 giorni senza uso per impostazione predefinita, al massimo 180 giorni) e si scollega da solo al cambio di password, alla disattivazione dell'account o alla revoca dell'accesso. Impostazioni, **I miei telefoni**: vedere e disconnettere i telefoni. Poi Android propone « Installa »; su iPhone (iOS 16.4 o successivo), Safari, Condividi, poi « Aggiungi alla schermata Home ». Senza il modulo Tempo reale 1.3 (o se l'amministratore ha disattivato i dispositivi fidati), il codice QR contiene solo l'indirizzo e il telefono accede con le sue credenziali.
- Una scheda (#riferimento, filo della scheda) si apre nel browser, non nell'applicazione.
- **Notifiche anche con DoliTalk chiuso** (con il modulo Tempo reale 1.2 o successivo): impostazioni, sezione Notifiche, « Avvisarmi su questo dispositivo, anche con DoliTalk chiuso », un dispositivo alla volta (computer, telefono). A scelta: chi scrive e l'inizio del testo (predefinito), solo chi scrive, o solo « Nuovo messaggio ». Una notifica per conversazione, sostituita dalla successiva, chiusa alla lettura; un clic apre la conversazione. Nulla con lo stato Occupato o In ferie, né mentre usa Dolibarr. La notifica passa, cifrata, dal servizio del suo browser (Google, Apple o Mozilla). Pulsante « Inviare una prova ».
- Limiti: nessuna icona vicino all'orologio; il browser deve essere in esecuzione (anche senza finestra); su iPhone, solo dall'applicazione aggiunta alla schermata Home.

## In Inbox

Con il modulo **Inbox**, DoliTalk ha il suo posto nella barra a sinistra di Inbox, proprio sopra il cambio di tema: un clic lo apre su tutta la pagina (conversazioni a sinistra, la conversazione a destra), con i colori di Inbox, senza la bolla.

- Il numero di messaggi non letti appare sull'icona (impostazione: un punto al suo posto).
- Chi ti scrive appare nella barra, sopra l'icona (al massimo 3 ritratti), con l'inizio del messaggio accanto; un clic apre la conversazione.
- Schermo largo: una terza colonna **Dettagli** (pulsante ⓘ dell'intestazione per nasconderla) mostra la persona (ruolo, stato, **Scrivi una mail**, la sua scheda se puoi leggere gli utenti), i documenti citati (#riferimento) e gli ultimi 5 file condivisi; « Tutti i file (N) » li elenca tutti, e il pulsante accanto a un file porta al suo messaggio.
- Clic destro (o pressione lunga) sull'icona: **Segna tutto come letto** (finché resta qualcosa da leggere), Non disturbare, Cambia il mio stato, Disattiva i suoni, Impostazioni, **Rimuovi DoliTalk da Inbox**.
- Rimosso, DoliTalk lascia Inbox solo per te; le tue conversazioni restano nella bolla delle altre pagine. Per rimetterlo: impostazioni di DoliTalk, sezione **Inbox**, « Mostra DoliTalk in Inbox ».
- Finché sei nella posta, DoliTalk si comporta come la bolla chiusa: i messaggi restano non letti e i suoni suonano.

## Stato e presenza

Un punto colorato sui ritratti mostra se un collega c'è: **online** (verde), **assente** (arancione, dopo 10 minuti senza attività), **occupato** (rosso), **in ferie** (viola, da ferie approvate del modulo Ferie), **offline** (anello grigio). Il tuo stato è sulla bolla.

- Clicca sul tuo punto nell'intestazione del pannello (o clic destro sulla bolla) per scegliere il tuo stato: automatico, assente, occupato o invisibile, con una durata e un messaggio personale (« In riunione fino alle 15 »).
- **Occupato** e **In ferie** disattivano suoni, notifiche e animazione dei ritratti; i messaggi arrivano comunque. Chi ti scrive vede che leggerai più tardi.
- **Invisibile**: appari offline ma puoi leggere e scrivere.
- L'amministratore può nascondere la presenza per tutti. Si conserva solo l'ultima attività, senza cronologia.

## Spostare il pannello

Una volta aperto, il pannello si sposta trascinando la sua intestazione (o Alt + frecce). Resta intero sullo schermo, sotto il menu in alto, e ritrova il suo posto su tutti i tuoi computer. Tira un bordo o un angolo per cambiarne la dimensione (Alt + Maiusc + frecce da tastiera); da 560 px di larghezza, elenco e conversazione si affiancano. Il pulsante Ingrandisci passa a una dimensione grande e ritorna; doppio clic su un angolo per la dimensione predefinita. Doppio clic sull'intestazione (o « Aggancia il pannello alla bolla » nel menu della bolla) per rimetterlo accanto alla bolla.

## Bolle di altri moduli

Se un altro modulo mette una bolla nello stesso angolo, le due si allineano una accanto all'altra, sempre nello stesso ordine. Una bolla che hai spostato tu non si muove più.

## Configurazione (amministratore)

- **Fili delle schede**: da disattivare per riservare DoliTalk alle conversazioni tra colleghi.
- **Messaggi che un utente può inviare al minuto**: protezione contro un invio a ciclo (20 per impostazione predefinita).
- **Distanza della bolla** dal bordo sinistro e dal fondo dello schermo (20 px per impostazione predefinita).
- **Mostra la presenza dei colleghi**: No perché nessuno veda lo stato degli altri.
- **Conservare i messaggi delle conversazioni e dei gruppi** (1 anno per impostazione predefinita) e **dei fili delle schede** (senza limite per impostazione predefinita): ogni notte un lavoro pianificato elimina i messaggi più vecchi e i loro file; una conversazione svuotata mantiene i suoi membri.
- **Gli utenti possono spostare la bolla**: No per imporre il suo posto (ognuno può comunque ridurla).
- **Anteprima dei messaggi accanto ai ritratti**: la scelta iniziale di ciascuno (conversazioni dirette e menzioni per impostazione predefinita); ciascuno può cambiarla nelle impostazioni.

## Permessi

Nessun permesso è dato per impostazione predefinita. Concedili per utente o per gruppo di utenti:

- **Usare la messaggistica**: schede Conversazioni e Colleghi. Solo gli utenti con questo permesso compaiono in Colleghi e possono ricevere un messaggio.
- **Usare i fili delle schede**: leggere e scrivere il filo delle schede che l'utente può aprire.
- **Creare gruppi**: pulsante Nuovo gruppo; chi lo crea ne è l'amministratore.
- **Gestire tutti i gruppi**: pulsante Tutti i gruppi; rinominare, cambiare i membri e archiviare qualsiasi gruppo, senza leggerne i messaggi se non se ne è membri; non ci si aggiunge da soli (lo fa un amministratore del gruppo).

Un utente collegato a un soggetto terzo (account cliente o fornitore) non ha mai accesso, nemmeno con un permesso spuntato. Se un collega perde l'accesso, la conversazione con lui resta leggibile ma non si può più rispondere.

## Riservatezza

- Solo testo: nulla viene interpretato come HTML.
- I messaggi restano nel database di Dolibarr. Il servizio in tempo reale trasporta solo numeri, mai il testo.
- Un amministratore non ha una schermata per leggere i messaggi degli altri.
- Filo di una scheda: resta visibile (elenco, ricerca, notifiche) solo a chi può ancora leggere la scheda. Per gli oggetti di altri moduli che non lo indicano da sé, la scheda deve essere stata aperta negli ultimi 7 giorni.

## Tempo reale

Con il modulo **Tempo reale** (modalità Rapida o Istantanea), i nuovi messaggi appaiono subito. Senza, una conversazione aperta viene aggiornata ogni 20 secondi e i non letti ogni minuto.

## Requisiti

Dolibarr 24 o successivo, oppure Dolibarr da 18 a 23 con il modulo BackportDolContext.
