# TwentyChoices

Venti scelte binarie, una sola strada segreta, un solo vincitore per round.

TwentyChoices è un prototipo gratuito e un simulatore tecnico, scritto in PHP 8.4 e Symfony 7.4 con database SQLite. Tutti i giocatori di un round cercano lo stesso percorso segreto, uno su 1.048.576. Il primo percorso corretto validato dal server chiude il round e ne apre subito un altro.

> **Tutti gli importi sono virtuali.** Il progetto non integra pagamenti, depositi, prelievi o premi con valore reale.

![Home con montepremio virtuale e commitment pubblico del round](docs/images/home.png)

## Indice

- [Come funziona](#come-funziona)
- [Screenshot](#screenshot)
- [Avvio rapido](#avvio-rapido)
- [Verifica del commitment](#verifica-del-commitment)
- [Area amministrativa](#area-amministrativa)
- [Simulazioni statistiche](#simulazioni-statistiche)
- [Pagine ed endpoint](#pagine-ed-endpoint)
- [Test e verifiche](#test-e-verifiche)
- [Sicurezza](#sicurezza)
- [Risoluzione dei problemi](#risoluzione-dei-problemi)
- [Stato del progetto](#stato-del-progetto)
- [Documentazione](#documentazione)

## Come funziona

1. **Il round si apre** con un montepremio virtuale di 10.000,00 €, venti domande e un percorso segreto cifrato. Il suo commitment SHA-256 è pubblico fin dall'inizio.
2. **Il giocatore risponde a venti scelte.** Fra la comparsa di una scelta e la risposta devono passare almeno 2 secondi, controllati dal server. Ogni partecipazione standard vale 1,00 € virtuale: 0,80 € al montepremio e 0,20 € all'organizzazione.
3. **Alla ventesima scelta il server verifica il percorso.** Se è sbagliato, la giocata è persa e non viene indicato dove differiva.
4. **Se è corretto, il round si chiude.** In un'unica transazione il server assegna il montepremio, interrompe le altre giocate, apre il round successivo e pubblica percorso e nonce. Se un passaggio fallisce, viene annullato tutto.
5. **Chi è stato interrotto riceve un credito** per ripartire gratis nel nuovo round, senza una seconda quota virtuale.

Ogni giocata conclusa ha una ricevuta immutabile `V-...`, consultabile pubblicamente.

## Screenshot

### La giocata

| Una scelta | La porta finale |
| --- | --- |
| ![Scelta 7 di 20 fra Cioccolato e Vaniglia](docs/images/scelta.png) | ![Scelta 20 di 20 fra porta rossa e porta blu](docs/images/porta-finale.png) |

| Vittoria | Round vinto da un altro giocatore |
| --- | --- |
| ![Esito vincente con montepremio virtuale e codice di verifica](docs/images/vittoria.png) | ![Giocata interrotta con credito di ripartenza gratuito](docs/images/credito.png) |

<details>
<summary>Versione mobile</summary>

<img src="docs/images/mobile.png" alt="Una scelta su schermo mobile" width="320">

</details>

### La ricevuta verificabile

![Ricevuta pubblica con percorso, nonce e verifica del commitment](docs/images/ricevuta.png)

### L'amministrazione

| Gestione dei round | Simulazione statistica |
| --- | --- |
| ![Round attivo e storico recente](docs/images/admin-round.png) | ![Risultati di una simulazione da 100.000 giocate](docs/images/simulazione.png) |

## Avvio rapido

### Requisiti

- PHP 8.4 o superiore
- Composer
- Estensioni PHP `ctype`, `iconv`, `pdo` e `pdo_sqlite`
- Sodium, oppure OpenSSL con `AES-256-GCM`

### 1. Installa

Windows:

```powershell
powershell.exe -ExecutionPolicy Bypass -File .\scripts\bootstrap.ps1
```

Linux/macOS:

```bash
./scripts/bootstrap.sh
```

Lo script installa le dipendenze, genera un `APP_SECRET` casuale in `.env.local`, applica le migrazioni ed esegue i test. Si può rilanciare anche per aggiornare un'installazione esistente.

### 2. Crea il primo amministratore

```bash
php bin/console app:admin:create admin --role=SUPER_ADMIN
```

La password viene chiesta in modo nascosto. Non esistono credenziali predefinite.

### 3. Avvia e apri un round

```bash
php -S 127.0.0.1:8000 -t public
```

1. Accedi da <http://127.0.0.1:8000/admin/login>.
2. Vai in **Round** e scegli **Apri nuovo round**.
3. Gioca da <http://127.0.0.1:8000>.

Il primo round si apre a mano; i successivi partono da soli dopo ogni vittoria. Il server integrato di PHP è adatto solo allo sviluppo locale: per una demo esposta segui la [checklist di release](docs/14-release-checklist.md).

## Verifica del commitment

Il commitment permette a chiunque di controllare che il percorso vincente non sia cambiato durante il round. È lo SHA-256 di questo testo:

```text
twenty-choices-v1:<round-code>:<question-set-hash>:<20-bits>:<nonce-hex>
```

| Quando | Dati pubblici |
| --- | --- |
| Round attivo | Codice, hash delle domande, commitment, data di apertura, montepremio |
| Round chiuso | Anche percorso vincente e nonce, non più modificabili |

A round chiuso basta ricalcolare l'hash e confrontarlo con quello pubblicato all'apertura. Le pagine del round e della ricevuta eseguono lo stesso controllo.

## Area amministrativa

Per entrare servono sia un indirizzo IP autorizzato sia un account attivo.

| Funzione | `SUPER_ADMIN` | `OPERATOR` | `AUDITOR` |
| --- | :---: | :---: | :---: |
| Dashboard e consultazione simulazioni | ✓ | ✓ | ✓ |
| Catalogo delle scelte e apertura round | ✓ | ✓ | – |
| Esecuzione di simulazioni | ✓ | ✓ | – |
| Diagnostica e integrità dell'audit | ✓ | – | ✓ |
| Gestione degli account | ✓ | – | – |

Per default sono ammessi solo gli indirizzi locali. Per cambiarli, imposta in `.env.local`:

```dotenv
ADMIN_ALLOWED_IPS=127.0.0.1,::1
```

## Simulazioni statistiche

Le simulazioni generano percorsi sintetici e sono isolate dal gioco: non leggono la strada segreta e non modificano round, montepremio o contabilità. Lo stesso seed con gli stessi parametri produce lo stesso campione.

Da `/admin/simulazioni` si possono eseguire fino a 250.000 giocate per volta, con esportazione CSV. I profili sono `UNIFORM`, `FIXED_A_BIAS` e `ALTERNATING_BIAS`; quelli con bias sono modelli sintetici, non dati sul comportamento umano.

Da terminale si arriva a 1.000.000 di giocate; il profilo si sceglie con `--model`:

```bash
php bin/console app:simulation:run --plays=1000000 --model=UNIFORM --seed=20260718
```

Dettagli in [Simulazioni e statistiche](docs/10-simulation-statistics.md).

## Pagine ed endpoint

### Pubblici

| Percorso | Descrizione |
| --- | --- |
| `/` | Home |
| `POST /gioca/inizia` | Avvia o riprende la giocata |
| `/gioca/{codice}` | Scelta corrente o esito, legati alla sessione anonima |
| `POST /gioca/{codice}/scelta` | Invia una scelta |
| `/round/{codice}` | Commitment e dati di verifica del round |
| `/storico` | Storico dei round verificabili |
| `/verifica/{codice}` | Ricevuta di una giocata |
| `/health` | Stato dell'applicazione, in JSON |
| `/ready` | Accesso al database, in JSON |

### Amministrativi

| Percorso | Descrizione |
| --- | --- |
| `/admin/login` | Accesso |
| `/admin` | Dashboard |
| `/admin/round` | Apertura e storico dei round |
| `/admin/scelte` | Catalogo delle coppie |
| `/admin/scelte/nuova` | Nuova coppia |
| `/admin/simulazioni` | Esecuzione e storico delle simulazioni |
| `/admin/simulazioni/{codice}` | Dettaglio di una simulazione |
| `/admin/simulazioni/{codice}/csv` | Esportazione CSV |
| `/admin/diagnostica` | Controlli su SQLite, spazio e audit |
| `/admin/utenti` | Gestione degli account |

## Test e verifiche

| Comando | Cosa controlla |
| --- | --- |
| `php tools/domain-tests.php` | Regole di dominio, senza Composer |
| `php bin/phpunit` | Suite completa; ricrea da sola `var/test.db` |
| `php bin/console app:system:check` | Stato operativo dell'installazione |

La verifica completa di M1.9.8 riesegue tutti i gate precedenti e aggiunge gare fra processi PHP concorrenti, per dimostrare che il vincitore resta uno solo:

```powershell
powershell.exe -ExecutionPolicy Bypass -File .\scripts\verify-m1.9.8.ps1
```

```bash
./scripts/verify-m1.9.8.sh
```

La verifica controlla anche gli hash di `release-manifest.json`: se modifichi un file sorgente, il manifest va aggiornato.

## Sicurezza

- Timer lato server e token monouso per ogni scelta.
- Percorso e nonce cifrati con autenticazione e legati al singolo round.
- Password amministrative con hash e sessioni revocate dopo un cambio di password, ruolo o stato.
- Rate limiting, request ID e log di sicurezza.
- Content Security Policy senza script o stili inline.
- Audit con catena di hash, verificabile dalla diagnostica.

Dettagli in [Sicurezza e robustezza](docs/11-security-robustness.md) e nel [runbook operativo](docs/12-operations-runbook.md).

## Risoluzione dei problemi

### `could not find driver`

Manca il driver SQLite di PHP. Su Windows controlla quale PHP e quale `php.ini` sono in uso:

```powershell
where.exe php
php --ini
php -r "print_r(PDO::getAvailableDrivers());"
```

Nel file indicato come `Loaded Configuration File` devono essere attive queste righe:

```ini
extension_dir = "ext"
extension=pdo_sqlite
extension=sqlite3
```

I database sono `var/data.db` per lo sviluppo e `var/test.db` per i test. La connessione non dipende da `DATABASE_URL`.

## Stato del progetto

| | |
| --- | --- |
| Ultima baseline validata | **M1.9.8**, concorrenza e vincitore unico, su PHP 8.4+ |
| Prossima milestone | **M1.9.9**, reset e crediti di ripartenza |
| Fase in corso | **M1.9**, verifica e hardening |
| Fase successiva | **M2.1**, esperienza di gioco e contenuti, solo dopo il completamento di M1.9 |

Vedi la [roadmap](docs/03-roadmap.md) e il [piano di verifica](docs/15-verification-hardening-plan.md).

## Documentazione

**Progetto:** [specifica di dominio](docs/01-domain-specification.md) · [architettura](docs/02-architecture.md) · [roadmap](docs/03-roadmap.md) · [validazione](docs/04-validation.md)

**Gioco:** [catalogo delle scelte](docs/05-choice-catalog.md) · [apertura del round](docs/06-round-opening.md) · [flusso della giocata](docs/07-play-flow.md) · [chiusura del round](docs/08-round-settlement.md) · [verifica pubblica](docs/09-public-verification.md) · [simulazioni](docs/10-simulation-statistics.md)

**Operatività:** [sicurezza](docs/11-security-robustness.md) · [runbook](docs/12-operations-runbook.md) · [autenticazione admin ed E2E](docs/13-admin-auth-e2e.md) · [checklist di release](docs/14-release-checklist.md)

<details>
<summary>Documenti delle milestone M1.9</summary>

- [Piano di verifica e hardening](docs/15-verification-hardening-plan.md)
- [M1.9.1 — Ambiente e database](docs/16-m1.9.1-environment-database-verification.md)
- [M1.9.2 — Catalogo e round](docs/17-m1.9.2-catalog-round-verification.md)
- [M1.9.2.1 — Runtime e timing](docs/18-m1.9.2.1-runtime-timing-hardening.md)
- [M1.9.2.1.1 — Hotfix del workflow di verifica](docs/19-m1.9.2.1.1-verification-workflow-hotfix.md)
- [M1.9.2.1.2 — Hotfix del runtime PHPUnit Bridge](docs/20-m1.9.2.1.2-phpunit-bridge-runtime-hotfix.md)
- [M1.9.2.1.3 — Hotfix dei riferimenti negli snapshot](docs/21-m1.9.2.1.3-snapshot-reference-detachment-hotfix.md)
- [M1.9.3 — Commitment crittografico](docs/22-m1.9.3-cryptographic-commitment-verification.md)
- [M1.9.4 — Avvio giocata e contabilità](docs/23-m1.9.4-play-start-accounting-verification.md)
- [M1.9.4.1 — Hotfix dello schema contabile](docs/24-m1.9.4.1-accounting-schema-enforcement-hotfix.md)
- [M1.9.5 — Timer e anti-replay](docs/25-m1.9.5-step-timer-anti-replay-verification.md)
- [M1.9.6 — Percorso perdente completo](docs/26-m1.9.6-full-losing-journey-verification.md)
- [M1.9.7 — Vittoria e settlement](docs/27-m1.9.7-winning-settlement-verification.md)
- [M1.9.7.1 — Hotfix della baseline di audit](docs/28-m1.9.7.1-late-fault-audit-baseline-hotfix.md)
- [M1.9.8 — Concorrenza e vincitore unico](docs/29-m1.9.8-concurrency-single-winner-verification.md)

</details>

## Licenza

Software proprietario: vedi il campo `license` in `composer.json`.
