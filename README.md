# RENT A CAR ALBERTI SH.P.K.

Platformë fillestare PHP/MySQL për cPanel. Gjuha: shqip. Monedha: EUR.

## Kërkesat
- PHP 8.1+ (PDO MySQL, cURL për WhatsApp, session).
- MySQL/MariaDB, HTTPS aktiv, PHP memory/upload sipas nevojës.
- cPanel me mundësi Cron Jobs për automatizimin e ditëlindjeve.

## Instalimi në cPanel
1. Krijo databazën MySQL dhe përdoruesin te cPanel → MySQL Databases.
2. Jep përdoruesit ALL PRIVILEGES mbi databazën. Mbaj shënim emrat e plotë me prefiksin cPanel.
3. Ngarko skedarët e repos në public_html ose dosjen e domenit.
4. Hape https://rentacar-alberti.com/setup.php. Host zakonisht localhost. Plotëso databazën dhe krijo fjalëkalim unik administratori (minimum 12 karaktere).
5. Hyr në panel me /index.php?admin=1.
6. Hape /upgrade.php një herë për të krijuar tabelat shtesë (klientë, punëtorë, blacklist, servis, shpenzime, ditëlindje dhe katalogu i shërbimeve shtesë).
7. FSHI setup.php dhe upgrade.php nga serveri menjëherë pas instalimit.
8. Shto veturat në panel dhe plotëso klientët/modulet te manage.php. Te Rezervimet → Kontrata / Autorizimi → Plotëso / Ndrysho të dhënat, ruaji të dhënat shtesë dhe pastaj shtyp Printo / Ruaj PDF.
9. Aktivizo HTTPS dhe bëj testim me të dhëna prove përpara përdorimit real.

## Funksionet e implementuara
- Faqe publike responsive dhe katalog i veturave.
- Kërkesë rezervimi online me validim datash, kontroll të mbivendosjes për veturën dhe kontroll bazë të blacklist sipas numrit të telefonit. Rezervimi është pending deri në miratim.
- Katalog i shërbimeve shtesë: karton i gjelbër, karrige fëmijësh, shofer i dytë, dërgim/marrje, Wi-Fi, zinxhirë bore, bagazh kulmi, kilometra shtesë dhe pastrim special. Çmimet/lloji i tarifimit menaxhohen nga administratori; klienti mund t'i zgjedhë në formularin e rezervimit. Çmimet e zgjedhura ruhen si snapshot dhe shfaqen në kontratë.
- Panel administratori: vetura, rezervime, status, pagesa.
- Klientë: regjistrim me datëlindje dhe pëlqim WhatsApp.
- Regjistër paralajmërimesh/blacklist.
- Regjistër punëtorësh (llogaritë ruhen me hash; hyrja me role nuk është aktivizuar ende).
- Evidencë servisi, dëmesh, inspektimi, karburanti dhe shpenzimesh.
- Përmbledhje e të hyrave/pagesave dhe shpenzimeve.
- Kontratë/autorizim A4 e printueshme për rezervimin; para printimit hapet formulari për të dhënat e plota të klientit, shoferit shtesë, automjetit, marrjes/kthimit, pagesës, depozitës dhe kontrollit të dëmeve. Të dhënat ruhen të lidhura me rezervimin dhe ripërdoren kur hapet dokumenti përsëri.
- Backup SQL për administratorin te export.php.
- Helper për WhatsApp Cloud API dhe cron për urime ditëlindjeje me opt-in.

## WhatsApp dhe ditëlindjet
1. Duhet llogari Meta WhatsApp Business Platform, Phone Number ID, access token i vlefshëm dhe template i aprovuar nga Meta.
2. Shto në config.local.php në SERVER (jo në GitHub) konstantet WA_ACCESS_TOKEN, WA_PHONE_NUMBER_ID, WA_TEMPLATE_LANGUAGE dhe WA_BIRTHDAY_TEMPLATE. Shih config.example.php për emrat e fushave; mos e ngarko kurrë tokenin real në repo.
3. Template i ditëlindjes duhet të ketë një parametër tekstual në body për emrin e klientit. Kodi pret template name sipas WA_BIRTHDAY_TEMPLATE dhe gjuhën e konfiguruar.
4. Aktivizo pëlqimin e klientit në profilin e tij. Mesazhet dërgohen vetëm te klientët me opt-in.
5. Në cPanel → Cron Jobs cakto ekzekutim ditor të birthday_cron.php me PHP CLI, p.sh. php /home/CPANELUSER/public_html/birthday_cron.php. Zëvendëso CPANELUSER me emrin real të llogarisë.
6. Testo me numrin tënd para aktivizimit. Dështimet ruhen në birthday_log; kontrollo përgjigjet e Meta-s.

## Kufizime të rëndësishme / punë para përdorimit real
- Nuk është testuar në hostimin real të klientit; nuk mund të garantohet instalimi pa parë versionin/konfigurimin e PHP dhe MySQL.
- Moduli i punëtorëve aktualisht regjistron llogaritë, por autentikimi dhe autorizimi sipas roleve nuk është lidhur me hyrjen. Mos ua jep punëtorëve qasje në panel deri në implementimin e roleve.
- Blacklist është sinjal për kontroll manual; nuk bllokon rezervimin e administratorit dhe nuk duhet të përdoret si vendim automatik pa verifikim të drejtë e dokumentim.
- Formulari i kontratës ruan të dhënat shtesë për çdo rezervim dhe plotëson automatikisht fushat që gjenden në rezervim/profil klienti. Të dhënat që mungojnë (p.sh. numri personal, patenta, VIN/targat, kilometrat, derivatet dhe inspektimi real) duhet të futen e të verifikohen nga punëtori para nënshkrimit; sistemi nuk i hamendëson.
- Ende duhen zhvilluar dhe testuar: kalendari vizual i flotës, procesi i plotë i kthimit/mbylljes së qirasë, fotografitë e gjendjes së veturës, nënshkrimi elektronik, njoftimet WhatsApp për konfirmim/kujtesë, hyrja reale e punëtorëve me role dhe raportet kontabël të certifikuara.
- Kontrolli i disponueshmërisë është kontroll fillestar në aplikacion; për përdorim me shumë staf/konkurrencë kërkohet transaksion/locking në DB dhe testim.
- Kontrata është model bazë. Duhet shqyrtuar nga juristi dhe plotësuar me kushtet e biznesit, sigurimin, depozitën, kilometrat, dëmet, shoferët shtesë dhe udhëtimet jashtë vendit.
- Backup-i SQL përmban të dhëna personale; ruaje lokalisht në mënyrë të sigurt dhe mos e lër publikisht të shpërndarë. Faqja e backup-it kërkon sesion administratori.
- Për siguri shtesë aktivizo MFA në cPanel, fjalëkalime unike, HTTPS, backup të hostit dhe kufizim hyrjesh. Mos dërgo fjalëkalime ose tokenë në chat/GitHub.

## Të dhënat e biznesit
- RENT A CAR ALBERTI SH.P.K. · Xerxe – Rahovec, Kosovë
- Nr. biznesit: 810132225
- 044 548 111 / 049 424 111 / 043 543 145
- WhatsApp Business: +383 49 424 111

## Shërbimet shtesë (versioni i ri)
- Pas përditësimit në GitHub, ngarko skedarët e ndryshuar në cPanel dhe hyr si administrator.
- Hape /upgrade.php vetëm pasi të kesh bërë backup. Kjo krijon extras_catalog dhe booking_extras dhe fut shërbimet fillestare vetëm nëse nuk ekzistojnë.
- Te Menaxhimi → Shërbime shtesë mund të ndryshosh çmimet, përshkrimin, llogaritjen për ditë/për rezervim dhe aktivizimin.
- Çmimet fillestare jashtë kartonit të gjelbër janë 0.00 që administratori t'i vendosë sipas politikës së biznesit para se shërbimi të shfaqet si me pagesë. Çmimi 5 € për kartonin e gjelbër është vetëm vlerë fillestare dhe duhet verifikuar sipas mbulimit/afatit të sigurimit.
- Rezervimet e vjetra nuk ndryshojnë kur ndryshon katalogu; emri dhe çmimi i shërbimit ruhen te rezervimi.

## Arkitektura dhe plani i zgjerimit
- [Arkitektura teknike për 30–50 vetura dhe 2–3 degë](docs/ARCHITECTURE.md)
- [Plani i zhvillimit me faza](docs/ROADMAP.md)

Këto dokumente përshkruajnë objektivin dhe punët e ardhshme; nuk janë pretendim se modulet e ardhshme janë tashmë aktive.


## Themelet Enterprise për 30–50 vetura dhe 2–3 degë
- Dokumenti i fushës dhe statusit: [docs/ENTERPRISE_SCOPE.md](docs/ENTERPRISE_SCOPE.md).
- Migrimi i skemës: `enterprise_upgrade.php` krijon degën fillestare XERXE, lidh të dhënat ekzistuese me të dhe përgatit tabelat për leje sipas degës, transferime, histori statusesh, depozita, bllokime, inspektime, dokumente dhe radhë njoftimesh.
- Para ekzekutimit: bëj backup të plotë të databazës dhe skedarëve. Ngarko skedarin, hyr si administrator, hape `/enterprise_upgrade.php` një herë, kontrollo mesazhin e suksesit dhe fshije skedarin nga serveri.
- Ky migrim është vetëm themel databaze. Nuk aktivizon vetvetiu hyrjen e punëtorëve, lejet, filtrimin e degëve në ekranet ekzistuese, kalendarin, procesverbalet me foto, pagesat e depozitave apo njoftimet e plota. Mos e hap degën e dytë në operim derisa këto module të jenë implementuar dhe testuar.
- GPS mbetet jashtë fazës aktuale. Arkitektura është modular-monolith PHP/MySQL dhe e përshtatshme për cPanel.
