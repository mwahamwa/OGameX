<?php

return [
    'welcome_message' => [
        'from' => 'OGameX',
        'subject' => 'Benvenuto su OGameX!',
        'body' => 'Saluti Imperatore :player!

Congratulazioni per aver iniziato la tua illustre carriera. Sarò qui per guidarti nei tuoi primi passi.

A sinistra puoi vedere il menu che ti consente di supervisionare e governare il tuo impero galattico.

Hai già visto la Panoramica. Risorse e Strutture ti consentono di costruire edifici per aiutarti ad espandere il tuo impero. Inizia costruendo una Centrale Solare per raccogliere energia per le tue miniere.

Quindi espandi la tua Miniera di Metallo e la Miniera di Cristallo per produrre risorse vitali. Altrimenti, dai semplicemente un\'occhiata in giro. Ti sentirai presto a casa, ne sono sicuro.

Puoi trovare ulteriore aiuto, consigli e tattiche qui:

Discord Chat: Server Discord
Forum: Forum OGameX
Supporto: Supporto Gioco

Troverai gli annunci attuali e le modifiche al gioco solo nei forum.

Ora sei pronto per il futuro. Buona fortuna!

Questo messaggio verrà eliminato tra 7 giorni.',
    ],
    'return_of_fleet_with_resources' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rientro di una flotta',
        'body' => 'La tua flotta sta tornando da :from a :to e ha consegnato il suo carico:

Metallo: :metal
Cristallo: :crystal
Deuterio: :deuterium',
    ],
    'return_of_fleet' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rientro di una flotta',
        'body' => 'La tua flotta sta tornando da :from a :to.

La flotta non trasporta merci.',
    ],
    'fleet_deployment_with_resources' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Stazionamento flotta',
        'body' => 'Una delle tue flotte da :from ha raggiunto :to e ha consegnato il suo carico:

Metallo: :metal
Cristallo: :crystal
Deuterio: :deuterium',
    ],
    'fleet_deployment' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Stazionamento flotta',
        'body' => 'Una delle tue flotte da :from ha raggiunto :to. La flotta non trasporta merci.',
    ],
    'transport_arrived' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Arrivo su un pianeta',
        'body' => 'La tua flotta da :from raggiunge :to e consegna il suo carico:
Metallo: :metal Cristallo: :crystal Deuterio: :deuterium',
    ],
    'transport_received' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Flotta in arrivo',
        'body' => 'Una flotta in arrivo da :from ha raggiunto il tuo pianeta :to e ha consegnato il suo carico:
Metallo: :metal Cristallo: :crystal Deuterio: :deuterium',
    ],
    'acs_defend_arrival_host' => [
        'from' => 'Controllo dello Spazio',
        'subject' => 'La flotta fa scalo',
        'body' => 'Una flotta è arrivata su :to.',
    ],
    'acs_defend_arrival_sender' => [
        'from' => 'Comando della Flotta',
        'subject' => 'La flotta fa scalo',
        'body' => 'Una flotta è arrivata su :to.',
    ],
    'colony_established' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto di colonizzazione',
        'body' => 'La flotta ha raggiunto le coordinate designate :coordinates, vi ha trovato un nuovo pianeta e ne ha iniziato immediatamente lo sviluppo.',
    ],
    'colony_establish_fail_astrophysics' => [
        'from' => 'Coloni',
        'subject' => 'Rapporto di colonizzazione',
        'body' => 'La flotta ha raggiunto le coordinate designate :coordinates e ha confermato che il pianeta è idoneo alla colonizzazione. Tuttavia, poco dopo l\'inizio dello sviluppo, i coloni hanno compreso che le loro conoscenze di Astrofisica non erano sufficienti per completare la colonizzazione.',
    ],
    'espionage_report' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto di spionaggio da :planet',
    ],
    'espionage_detected' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto di spionaggio dal pianeta :planet',
        'body' => 'Una flotta straniera dal pianeta :planet (:attacker_name) è stata avvistata nei pressi del tuo pianeta :target_planet (:target_player_name). Possibilità di controspionaggio: :chance %',
    ],
    'battle_report' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto di combattimento :coordinates',
    ],
    'fleet_lost_contact' => [
        'from' => 'Comando della Flotta',
        'subject' => 'I contatti con la flotta attaccante sono stati interrotti. :coordinates',
        'body' => '(Ciò significa che è stata distrutta nel primo round.)',
    ],
    'debris_field_harvest' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto di raccolta dal campo di detriti su :coordinates',
        'body' => 'Le tue navi da riciclaggio (:amount) hanno raggiunto il campo di detriti alle coordinate :coordinates e hanno raccolto le seguenti risorse:

Metallo: :metal
Cristallo: :crystal
Deuterio: :deuterium',
    ],
    'expedition_resources_captured' => ':resource_type :resource_amount sono stati catturati.',
    'expedition_dark_matter_captured' => '(:dark_matter_amount Materia Oscura)',
    'expedition_units_captured' => 'Le seguenti navi fanno ora parte della flotta:',
    'expedition_unexplored_statement' => 'Voce dal diario di bordo dell\'ufficiale delle comunicazioni: Sembra che questa parte dell\'universo non sia stata ancora esplorata.',
    'expedition_depletion' => [
        'logbook_level_0_1' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Sembra che questa parte dell\'universo non sia ancora stata esplorata.',
        'logbook_level_0_2' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: È fantastico essere i primi a viaggiare attraverso un settore inesplorato.',
        'logbook_level_1_1' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Abbiamo trovato relitti di antiche navi spaziali. Non siamo i primi qui.',
        'logbook_level_1_2' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Sembra che nessun essere umano sia mai stato prima in questa parte della galassia.',
        'logbook_level_2_1' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Abbiamo stabilito un contatto radio amichevole con altre spedizioni in questo settore.',
        'logbook_level_2_2' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Abbiamo rischiato una collisione con un\'altra flotta di spedizione. Non credevo ce ne fossero altre qui intorno.',
        'logbook_level_3_1' => 'Voce dal diario di bordo dell\'ufficiale alle comunicazioni: Abbiamo trovato prove della presenza di numerose flotte di spedizione nella zona. Stiamo tornando a casa.',
    ],
    'expedition_failed' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Oltre a qualche piccolo asteroide non c\'era niente di interessante in questo settore.',
            2 => 'La tua spedizione non ha trovato nulla di speciale in questo settore inesplorato.',
            3 => 'I sensori della flotta non hanno rilevato alcuna attività degna di nota.',
            4 => 'La spedizione ha scattato splendide foto di una supernova, ma non ha raccolto risorse.',
            5 => 'Un silenzio tombale regna in questo quadrante dello spazio.',
            6 => 'La spedizione non ha incontrato nient\'altro che polvere cosmica e vuoto assoluto.',
            7 => 'Non c\'era nulla da scoprire nelle coordinate esplorate.',
            8 => 'I risultati dei rilevamenti indicano che questo settore è completamente deserto.',
            9 => 'La flotta di spedizione ritorna a mani vuote dopo un viaggio tranquillo.',
            10 => 'Nulla di rilevante è stato trovato durante l\'esplorazione di questa zona.',
            11 => 'Le navi hanno effettuato scansioni approfondite senza trovare oggetti o risorse utili.',
            12 => 'La spedizione ha attraversato un settore privo di risorse o forme di vita.',
            13 => 'Nessun segnale anomalo o risorsa è stata rilevata durante l\'intera missione.',
            14 => 'L\'equipaggio ha condotto test scientifici ma non ha recuperato materiali.',
            15 => 'La spedizione torna alla base senza aver trovato nulla di significativo.',
        ],
    ],
    'expedition_gain_resources' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Abbiamo trovato un enorme campo di asteroidi ricco di minerali. Le nostre navi da carico sono state riempite fino all\'orlo!',
            2 => 'La spedizione ha scoperto un convoglio mercantile abbandonato carico di materie prime.',
            3 => 'I sensori hanno individuato una cintura mineraria ad alta densità di risorse preziose.',
            4 => 'La spedizione ha recuperato risorse da una base mineraria dismessa.',
            5 => 'Un pianeta ricco di giacimenti superficiali è stato sfruttato con successo dai nostri droni.',
            6 => 'Grandi quantità di materie prime sono state estratte da asteroidi alla deriva.',
            7 => 'La tua spedizione si è imbattuta nei relitti di una vecchia battaglia. Alcuni componenti sono stati riciclati in risorse.',
            8 => 'Abbiamo incontrato un piccolo convoglio civile bisognoso di aiuti che ci ha ricompensato con preziose risorse.',
            9 => 'La spedizione ha trovato un pianetoidi radioattivo ricco di depositi minerari sfruttabili.',
        ],
    ],
    'expedition_gain_dark_matter' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'La spedizione ha seguito strani segnali fino a un asteroide contenente una sacca di Materia Oscura.',
            2 => 'La tua spedizione è riuscita a catturare e immagazzinare una quantità di Materia Oscura.',
            3 => 'Abbiamo incontrato una strana entità aliena che ci ha donato un contenitore di Materia Oscura.',
            4 => 'Tra i rottami di una nave aliena abbiamo trovato un contenitore sigillato con Materia Oscura!',
            5 => 'Un\'entità di pura energia ha fatto visita alla flotta materializzando un contenitore di Materia Oscura.',
            6 => 'La spedizione ha recuperato una nave fantasma che trasportava una scorta di Materia Oscura.',
            7 => 'L\'equipaggio ha completato un esperimento estraendo Materia Oscura dal nucleo di una stella morente.',
            8 => 'Una vecchia stazione spaziale abbandonata conteneva ancora riserve di Materia Oscura nei suoi reattori.',
            9 => 'La spedizione riporta uno spettacolare fenomeno di accumulo di Materia Oscura negli scudi della nave.',
            10 => 'Una deformazione spontanea dell\'iperspazio ha permesso alla spedizione di raccogliere abbondante Materia Oscura!',
        ],
    ],
    'expedition_gain_ships' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'La nostra spedizione ha trovato un pianeta deserto con navi alla deriva in orbita. I tecnici sono riusciti a riattivarne alcune.',
            2 => 'Abbiamo scoperto una base pirata abbandonata con navi ancora funzionanti negli hangar.',
            3 => 'La spedizione si è imbattuta in un cantiere navale antico e ha rimesso in sesto diverse astronavi.',
            4 => 'Abbiamo trovato i resti di una precedente spedizione e i tecnici hanno ripristinato alcune navi.',
            5 => 'Un antico cantiere spaziale automatizzato conteneva navi intatte pronte al decollo.',
            6 => 'La spedizione ha scoperto una flotta alla deriva e ne ha integrato le navi sopravvissute.',
            7 => 'Su una stazione orbitale intatta sono stati trovati vascelli pronti a unirsi alla nostra flotta.',
            8 => 'Abbiamo scoperto un enorme cimitero di navi stellari e i tecnici ne hanno riattivate diverse.',
        ],
    ],
    'expedition_gain_item' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Una flotta in fuga ha abbandonato un oggetto prezioso che è stato recuperato e messo al sicuro nel tuo inventario.',
        ],
    ],
    'expedition_failed_and_speedup' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'La spedizione non ha trovato nulla, ma i venti solari hanno accelerato il viaggio di ritorno. La flotta rientra in anticipo.',
            2 => 'Il comandante ha sfruttato un buco nero stabile per accorciare il rientro. La flotta arriva prima del previsto.',
            3 => 'Una reazione imprevista nei motori a curvatura ha accelerato la flotta, facendola rientrare prima del tempo.',
        ],
    ],
    'expedition_failed_and_delay' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'La flotta è stata colpita da una tempesta di particelle che ha sovraccaricato i sistemi. Il rientro subirà un pesante ritardo.',
            2 => 'Un errore di rotta del navigatore ha prolungato il viaggio. Il ritorno richiederà più tempo del previsto.',
            3 => 'I venti di una gigante rossa hanno disturbato il salto iperspaziale. La flotta rientrerà più tardi.',
        ],
    ],
    'expedition_battle' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Nativi ostili a bordo di navi rudimentali hanno aperto il fuoco contro la nostra spedizione.',
            2 => 'La spedizione è stata costretta ad affrontare una banda di corsari spaziali.',
            3 => 'Abbiamo intercettato comunicazioni ostili e siamo stati attaccati poco dopo.',
            4 => 'La nostra flotta di spedizione è stata attaccata da navi non identificate!',
            5 => 'Pirati spaziali disperati hanno tentato di abbordare le nostre navi.',
            6 => 'Navi da guerra sconosciute hanno attaccato la spedizione senza preavviso!',
            7 => 'La spedizione ha avuto un primo contatto ostile con una specie aliena belligerante.',
        ],
    ],
    'expedition_battle_pirates' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Pirati spaziali a bordo di navi corsare hanno attaccato la spedizione!',
            2 => 'Abbiamo dovuto respingere un attacco da parte di una banda di predoni dello spazio.',
            3 => 'La flotta di spedizione è caduta in un\'imboscata tesa da pirati stellari!',
            4 => 'I pirati hanno tentato di catturare le nostre navi da carico!',
            5 => 'Uno scontro a fuoco è scoppiato con predoni spaziali armati fino ai denti.',
            6 => 'Pirati senza scrupoli hanno teso una trappola alla nostra spedizione!',
            7 => 'Una flotta improvvisata di pirati ha intimato la resa ed è iniziato il combattimento.',
        ],
    ],
    'expedition_battle_aliens' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Una pattuglia aliena ha intercettato la nostra flotta e ha aperto il fuoco senza esitazione!',
            2 => 'Vascelli extraterrestri ostili hanno attaccato la nostra spedizione.',
            3 => 'La spedizione ha effettuato un primo contatto drammatico con una razza aliena bellicosa.',
            4 => 'Navi aliene di origine ignota ci hanno attaccato con armi a energia sconosciute!',
            5 => 'Una flotta aliena è emersa dall\'iperspazio ingaggiando immediatamente battaglia!',
            6 => 'Una specie aliena tecnologicamente avanzata ha rifiutato ogni contatto pacifico attaccandoci.',
            7 => 'I sensori hanno rilevato strane firme energetiche poco prima che le navi aliene attaccassero!',
        ],
    ],
    'expedition_loss_of_fleet' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'Un buco nero ha risucchiato l\'intera flotta di spedizione. Nessun superstite.',
        ],
    ],
    'expedition_merchant_found' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Risultato della spedizione',
        'body' => [
            1 => 'La spedizione ha incontrato un mercante intergalattico disposto a fare affari con il tuo impero!',
            2 => 'Un mercante solitario ha accettato di commerciare con noi ed è ora a tua disposizione.',
            3 => 'Abbiamo stabilito un contatto commerciale con un mercante spaziale ambulante.',
        ],
    ],
    'buddy_request_received' => [
        'from' => 'Sistema',
        'subject' => 'Richiesta di amicizia ricevuta',
        'body' => 'Il giocatore :sender ti ha inviato una richiesta di amicizia.',
    ],
    'buddy_request_accepted' => [
        'from' => 'Sistema',
        'subject' => 'Richiesta di amicizia accettata',
        'body' => 'Il giocatore :sender ha accettato la tua richiesta di amicizia!',
    ],
    'buddy_removed' => [
        'from' => 'Sistema',
        'subject' => 'Amicizia terminata',
        'body' => 'Il giocatore :sender non è più nella tua lista amici.',
    ],
    'missile_attack_report' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Attacco missilistico su :target',
        'body' => 'I tuoi missili interplanetari hanno colpito il pianeta bersaglio :target!',
    ],
    'missile_defense_report' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Attacco missilistico subito su :target',
        'body' => 'Il tuo pianeta :target è stato attaccato da missili interplanetari!',
    ],
    'alliance_broadcast' => [
        'from' => ':sender_name',
        'subject' => 'Circolare dell\'alleanza [:alliance_tag]',
        'body' => ':message',
    ],
    'alliance_application_received' => [
        'from' => 'Sistema Alleanza',
        'subject' => 'Nuova candidatura all\'alleanza',
        'body' => 'Il giocatore :applicant ha inviato una candidatura per entrare nella tua alleanza.',
    ],
    'planet_relocation_success' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rilocalizzazione del pianeta completata',
        'body' => 'Il tuo pianeta [:coordinates] è stato trasferito con successo alle nuove coordinate [:new_coordinates].',
    ],
    'fleet_union_invite' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Invito a unione di flotta (ACS)',
        'body' => 'Sei stato invitato dal giocatore :sender a partecipare a un\'unione d\'attacco (ACS) verso le coordinate :coordinates.',
    ],
    'Shipyard is being upgraded.' => 'Il Cantiere Spaziale è in fase di ampliamento.',
    'Nanite Factory is being upgraded.' => 'La Fabbrica di Naniti è in fase di ampliamento.',
    'moon_destruction_success' => [
        'from' => 'Comando della Flotta',
        'subject' => 'La luna :moon_name [:moon_coords] è stata distrutta!',
        'body' => 'Con una probabilità di distruzione del :destruction_chance e una probabilità di perdita della Morte Nera del :loss_chance, la tua flotta ha distrutto con successo la luna :moon_name su :moon_coords.',
    ],
    'moon_destruction_failure' => [
        'from' => 'Comando della Flotta',
        'subject' => 'La distruzione della luna su :moon_coords è fallita',
        'body' => 'Con una probabilità di distruzione del :destruction_chance e una probabilità di perdita della Morte Nera del :loss_chance, la tua flotta non è riuscita a distruggere la luna :moon_name su :moon_coords. La flotta sta tornando.',
    ],
    'moon_destruction_catastrophic' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Perdita catastrofica durante la distruzione della luna su :moon_coords',
        'body' => 'Con una probabilità di distruzione del :destruction_chance e una probabilità di perdita della Morte Nera del :loss_chance, la tua flotta non è riuscita a distruggere la luna :moon_name su :moon_coords. Inoltre, tutte le Morti Nere sono andate perdute nel tentativo. Non ci sono relitti.',
    ],
    'moon_destruction_both_destroyed' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Doppia distruzione: la luna :moon_name [:moon_coords] e la tua flotta sono state distrutte!',
        'body' => 'La flotta ha raggiunto la luna del pianeta :moon_name [:moon_coords]. Le Morti Nere aprono il fuoco. La luna viene distrutta, ma il contraccolpo distrugge anche la tua flotta!',
    ],
    'moon_destruction_mission_failed' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Missione di distruzione lunare fallita su :coordinates',
        'body' => 'La tua flotta è arrivata su :coordinates ma nessuna luna è stata trovata nella posizione bersaglio. La flotta sta tornando.',
    ],
    'moon_destruction_repelled' => [
        'from' => 'Controllo dello Spazio',
        'subject' => 'Tentativo di distruzione sulla luna :moon_name [:moon_coords] respinto',
        'body' => ':attacker_name ha attaccato la tua luna :moon_name su :moon_coords con una probabilità di distruzione del :destruction_chance e una probabilità di perdita della Morte Nera del :loss_chance. La tua luna è sopravvissuta all\'attacco!',
    ],
    'moon_destroyed' => [
        'from' => 'Controllo dello Spazio',
        'subject' => 'La luna :moon_name [:moon_coords] è stata distrutta!',
        'body' => 'La tua luna :moon_name su :moon_coords è stata distrutta da una flotta di Morti Nere appartenente a :attacker_name!',
    ],
    'wreck_field_repair_completed' => [
        'from' => 'Bacino di Carenaggio',
        'subject' => 'Riparazione del campo di rottami completata',
        'body' => 'Tutte le riparazioni delle navi nel Bacino di Carenaggio su :planet sono state completate con successo.',
    ],
    'lifeform_discovery_artifacts' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto scoperta forma di vita [:coordinates]',
        'body' => [
            1 => 'I tuoi esploratori hanno perlustrato il pianeta bersaglio e scoperto antiche rovine di una civiltà passata. Gli artefatti recuperati sono stati messi al sicuro e resi disponibili per il tuo impero.',
        ],
    ],
    'lifeform_discovery_artifacts_found' => 'Hai trovato :amount artefatti.',
    'lifeform_discovery_species_unlocked' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Primo contatto con forme di vita [:coordinates]',
        'body' => [
            1 => 'I tuoi esploratori hanno stabilito un contatto con i rappresentanti di una specie sconosciuta. Le informazioni raccolte consentono ora al tuo impero di stabilire relazioni diplomatiche e insediare questa forma di vita sui tuoi pianeti.',
        ],
    ],
    'lifeform_discovery_species_unlocked_gain' => 'Specie scoperta: :species.',
    'lifeform_discovery_xp_gain' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Colonia di forma di vita incontrata [:coordinates]',
        'body' => [
            1 => 'I tuoi inviati hanno incontrato una colonia di esseri senzienti. Profondi scambi culturali e tecnologici permettono ai tuoi specialisti di comprendere meglio il loro stile di vita.',
        ],
    ],
    'lifeform_discovery_xp_gain_amount' => '+:xp punti esperienza ottenuti per :species.',
    'lifeform_discovery_nothing' => [
        'from' => 'Comando della Flotta',
        'subject' => 'Rapporto scoperta forma di vita [:coordinates]',
        'body' => [
            1 => 'La sonda ha scansionato metodicamente la superficie e l\'orbita delle coordinate specificate, ma non è stata individuata alcuna traccia di vita intelligente o reliquie tecnologiche in questo settore. La missione si è conclusa senza risultati.',
        ],
    ],
    'alliance_diplomacy' => [
        'no_alliance' => 'Non fai parte di alcuna alleanza.',
        'official_war_reason' => 'Dichiarazione di guerra ufficiale.',
        'war_declared_success' => 'Guerra dichiarata con successo!',
        'war_declared_error' => 'Impossibile dichiarare guerra.',
        'ceasefire_requested' => 'Richiesta di cessate il fuoco inviata.',
        'invalid_operation' => 'Operazione non valida.',
        'pact_proposed_success' => 'Proposta di patto inviata!',
        'pact_proposed_error' => 'Impossibile proporre questo patto.',
        'pact_accepted_success' => 'Patto accettato!',
        'beacon_deployed_success' => 'Faro di salto dell\'alleanza schierato!',
    ],
    'alliance_application_accepted' => [
        'from' => 'Alleanza',
        'subject' => 'Candidatura accettata',
        'body' => 'La tua candidatura all\'alleanza [:alliance_tag] :alliance_name è stata accettata. Benvenuto nell\'alleanza!',
    ],
    'alliance_application_rejected' => [
        'from' => 'Alleanza',
        'subject' => 'Candidatura rifiutata',
        'body' => 'La tua candidatura all\'alleanza [:alliance_tag] :alliance_name è stata rifiutata.',
    ],
    'alliance_disbanded' => [
        'from' => 'Alleanza',
        'subject' => 'Alleanza sciolta',
        'body' => 'L\'alleanza [:alliance_tag] :alliance_name è stata sciolta dal suo fondatore.',
    ],
    'alliance_member_joined' => [
        'from' => 'Alleanza',
        'subject' => 'Nuovo membro dell\'alleanza',
        'body' => ':member_name si è unito all\'alleanza.',
    ],
    'alliance_member_kicked' => [
        'from' => 'Alleanza',
        'subject' => 'Espulsione dall\'alleanza',
        'body' => 'Sei stato espulso dall\'alleanza [:alliance_tag] :alliance_name.',
    ],
    'alliance_member_left' => [
        'from' => 'Alleanza',
        'subject' => 'Membro uscito dall\'alleanza',
        'body' => ':member_name ha lasciato l\'alleanza.',
    ],
    'alliance_rank_assigned' => [
        'from' => 'Alleanza',
        'subject' => 'Nuovo grado assegnato',
        'body' => 'Ti è stato assegnato il grado: :rank_name.',
    ],
    'universe_broadcast' => [
        'from' => 'Amministrazione (:sender_name)',
        'subject' => ':subject',
        'body' => ':message',
    ],
];
