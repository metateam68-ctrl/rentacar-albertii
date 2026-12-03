# Arkitektura e RENT A CAR ALBERTI

## Qellimi dhe kufijte
Synimi eshte 30–50 automjete dhe 2–3 dege, ne nje instalim PHP/MySQL ne cPanel. GPS nuk perfshihet tani. Ky dokument pershkruan arkitekturen e synuar; nuk deklaron se te gjitha modulet jane implementuar ose testuar.

## Parimet
1. Modular monolith: nje aplikacion PHP dhe nje databaze MySQL/MariaDB, me module te ndara logjikisht; jo microservices.
2. cPanel-first: PHP 8.1+, PDO MySQL, HTTPS, Cron Jobs dhe email. Pa Docker, Redis, Node server ose procese qe duhet te rrine ndezur.
3. Branch-aware: veturat, rezervimet, shpenzimet, aktivitetet e flotes dhe puna e stafit lidhen me degen.
4. Fail-safe: migrime te perseritshme, backup para tyre dhe asnje fshirje e te dhenave ekzistuese.
5. Siguri si parazgjedhje: role/leje ne server, CSRF, prepared statements, password hashing, audit log dhe sekrete vetem ne konfigurimin privat te serverit.
6. Zhvillim gradual: cdo faze testohet para fazes tjeter.

## Pamja logjike
- Faqja publike: katalogu i veturave dhe kerkesa per rezervim.
- Aplikacioni administrativ: rezervime, klientë, vetura, dege, staf, kontrata, pagesa dhe raporte.
- Module biznesi: Fleet, Reservations, Customers, Rental Operations, Finance, Documents, Notifications, Staff & Access, Reporting.
- Sherbime aplikative: validim, cmimllogaritje, kontroll disponueshmerie, kalim statusi, auditim dhe njoftime.
- Infrastrukture: PDO, MySQL, ruajtje private skedaresh, cron jobs, email dhe API te jashtme.

## Modeli i degeve dhe te dhenave
Tabela e re branches duhet te kete: id, code unik, name, address, phone, email, active, created_at.

Tabelat operative qe duhet te marrin branch_id:
- vehicles
- bookings
- expenses
- vehicle_events
- employees (dega baze; me vone mund te kete lidhje staf-dege per punonjes qe punojne ne disa dege)
- payments, nepermjet rezervimit ose me branch_id te qarte per raportim.

Te dhena qendrore: llogarite/rolet, customers (klienti mund te rezervoje ne cilendo dege), extras_catalog dhe konfigurimi i kompanise. Audit log mund te kete branch_id opsional per veprimet qendrore.

Migrimi: krijo degen fillestare "Xerxe – Rahovec". Te gjitha veturat, rezervimet, shpenzimet dhe ngjarjet ekzistuese lidhen me kete dege. branch_id mund te jete nullable vetem gjate migrimit; pas verifikimit behet NOT NULL. ID-te dhe te dhenat reale verifikohen ne databazen e cPanel para migrimit.

## Izolimi i degeve
- Dega e lejuar merret nga sesioni/roli, jo nga nje branch_id i derguar pa verifikim nga browser-i.
- Menaxheri sheh vetem degen e vet.
- Administratori qendror mund te zgjedhe degen ose "Te gjitha".
- Cdo query per vetura, rezervime, pagesa, shpenzime dhe evente filtron sipas deges.
- Transferimi i vetures regjistrohet me dege burim/destinacion dhe date; nuk ndryshohet vetem fusha pa histori.

## Rolet dhe lejet
Rolet e synuara:
- Super Administrator: konfigurim global, dege, staf, raporte te gjitha deget.
- Menaxher dege: operacionet dhe raportet e deges se vet.
- Agjent rezervimesh: klientë, kerkesa, rezervime dhe dokumente.
- Punetor flote: dorezim/kthim, kilometra, karburant, fotografi, deme dhe servis.
- Kontabilist: pagesa, depozita, shpenzime, fatura dhe raporte.
- Vetem-lexim/Audit: pa ndryshim te te dhenave.

Lejet duhet te jene eksplicite (p.sh. bookings.view, bookings.edit, payments.record, reports.branch, branches.manage) dhe te kontrollohen ne cdo endpoint POST. Fshehja e butonit ne UI nuk eshte siguri.

## Procesi i rezervimit dhe qirase
Statuset e synuara: pending, confirmed, ready, active, return_inspection, completed, cancelled. Kalimet validohen ne server dhe ruhen ne histori. Pagesat, depozita dhe shpenzimet nuk ngaterrohen me statusin e rezervimit.

## Disponueshmeria dhe konkurrenca
Kontrolli aktual i mbivendosjes ne forme nuk mjafton per disa punetore. Para perdorimit ne disa dege:
- transaksion DB per krijimin/konfirmimin;
- kontroll i dyte brenda transaksionit;
- strategji lock per automjetin/periudhen ose tabele bllokimesh me kufizime te pershtatshme;
- indekse per vehicle_id, branch_id, status, start_date, end_date;
- test me dy kerkesa paralele per te njejten veture.
MySQL nuk ka constraint te thjeshte per intervalet e mbivendosura; zgjidhja testohet me motorin/versionin real.

## Siguria dhe privatësia
- HTTPS; cookies Secure, HttpOnly, SameSite dhe session ID rotation.
- password_hash/password_verify; kufizim tentativash hyrjeje.
- CSRF per cdo veprim qe ndryshon te dhena; validim server-side dhe prepared statements.
- Sekretet DB, WhatsApp, SMTP dhe API vetem ne config.local.php ne server, kurre ne GitHub.
- Dokumentet personale/fotografite ne folder privat jashte public_html kur hosti e lejon; ndryshe akses permes PHP te autorizuar.
- Audit log per ndryshime kritike; mos regjistro fjalekalime/tokena.
- Politike ruajtjeje/fshirjeje per ID, patenta, fotografi dhe backup.
- Backup i enkriptuar jashte te njejtit hosting dhe prove rikthimi periodik.
- MFA per cPanel; MFA per aplikacionin si pune e vecante.

## Dokumentet dhe skedaret
Kontrata PDF/print A4 lidhet me rezervimin dhe versionin e kushteve. Procesverbali i dorezimit/kthimit ruan kilometrat, karburantin, pajisjet, demet, fotografite, kohen dhe punetorin. Skedaret nuk jane publikisht te listueshem; emra unik, kontroll MIME/madhesie dhe mos ekzekutim i skedareve te ngarkuar.

## Automatizimet ne cPanel
Cron Jobs per ditelindje me pelqim, kujtese kthimi/rezervimi, skadim dokumentesh, servis dhe raporte ditore. Cron duhet te kete lock, log dhe retry me kufi. WhatsApp perdor template te aprovuar dhe opt-in; deshtimi i API-se nuk duhet te bllokoje ruajtjen e rezervimit.

## Raportimi
Ndahen te ardhurat e faturuara, pagesat e pranuara, depozitat, depozitat e kthyera/mbajtura, shpenzimet direkte dhe te pergjithshme. Raportohen fitimi operativ sipas vetures/deges/periudhes dhe shfrytezimi i flotes. Mos e quaj "fitim neto" pa amortizim, tatime dhe rregulla kontabiliteti te konfirmuara nga kontabilisti.

## Operimi ne cPanel
PHP 8.1+, PDO MySQL, HTTPS, MySQL/MariaDB dhe Cron Jobs. Migrimet ekzekutohen nga administratori pas backup-it dhe regjistrohen ne schema_migrations. Instaluesi/migrimet hiqen ose bllokohen pas perdorimit. Testet CI kontrollojne sintaksen PHP; testimi i integrimit behet ne staging, jo ne prodhim. Shared hosting mund te mjaftoje per 30–50 vetura dhe 2–3 dege ne fillim, por duhen verifikuar CPU/RAM, I/O, cron, storage, backup dhe lidhjet DB. VPS merret ne konsiderate vetem kur matjet tregojne kufizime.

## GPS
GPS nuk perfshihet tani. Mund te shtohet me adapter/provider API ne te ardhmen; pa pajisje dhe integrim nuk pretendohet gjurmim.

## Gjendja aktuale kundrejt objektivit
Repo ka faqe publike, login administratori, automjete, kerkesa rezervimi, pagesa bazike, klientë, evidenca automjetesh, shpenzime, sherbime shtese, kontrate te printueshme, helper WhatsApp dhe cron ditelindjeje. README liston si pune te pambyllura autentikimin e roleve, kalendarin vizual, procesin e plote te kthimit, fotografite, njoftimet dhe testimin ne cPanel. Deget, rolet e avancuara, 2FA, GPS, nënshkrimi elektronik dhe modulet Enterprise nuk deklarohen si te implementuara.
