# Fusha Enterprise – RENT A CAR ALBERTI

Objektivi i miratuar: 30–50 automjete, 2–3 degë, pa GPS në fazën aktuale, PHP/MySQL në cPanel.

Ky dokument ndan qartë funksionet ekzistuese nga themelet e databazës dhe nga modulet që ende kërkojnë zhvillim. Prania e një tabele në databazë nuk do të thotë se funksioni është i përdorshëm në panel.

## Të pranishme në kodin aktual
- Faqe publike dhe kërkesë rezervimi.
- Regjistër automjetesh, rezervimesh dhe pagesash bazike.
- Klientë, katalog shërbimesh shtesë, evidencë servisi/dëmesh/shpenzimesh.
- Kontratë A4 e printueshme dhe eksport SQL për administratorin.
- Helper WhatsApp dhe cron për ditëlindje me pëlqim, por kërkojnë konfigurim Meta dhe testim real.
- Hyrje vetëm për administratorin ekzistues; llogaritë e punëtorëve regjistrohen por nuk kanë hyrje/role aktive.

## Themelet e databazës në migrimin Enterprise
Skedari `enterprise_upgrade.php` krijon:
- Degën fillestare XERXE dhe kolonën `branch_id` për vetura, rezervime, shpenzime, ngjarje të automjeteve dhe punëtorë; të dhënat ekzistuese lidhen me degën fillestare.
- Struktura për qasje të punëtorëve në degë dhe leje individuale.
- Histori transferimi të automjeteve.
- Histori të ndryshimit të statusit të rezervimit.
- Transaksione të ndara për depozitat.
- Bllokime të automjeteve për servis, dëmtim, inspektim ose përdorim të brendshëm.
- Inspektime të marrjes/kthimit, regjistër skedarësh dhe radhë njoftimesh.
- Statuset e zgjeruara të rezervimit.

**Kufizim:** migrimi krijon strukturën e të dhënave, por nuk aktivizon ende filtrimin e degëve në çdo ekran/query, autentikimin e punëtorëve, kontrollin e lejeve, transferimin nga UI, procesin e depozitës, ngarkimin e sigurt të fotove apo worker-in e njoftimeve. Këto duhet të implementohen në kodin e aplikacionit përpara përdorimit në disa degë.

## Modulet që duhen përfunduar përpara operimit të plotë

### Operacionet e qirasë
- Kalendar ditor/javor/mujor me vetura dhe bllokime.
- Rrjedha pending → confirmed → ready → active → return_inspection → completed.
- Dorëzim dhe kthim me kilometra, nivel karburanti, pajisje, checklist, fotografi dhe punëtor përgjegjës.
- Mbyllje qiraje me llogaritje të vonesës, karburantit, dëmeve dhe tarifave të miratuara.
- Ndalim rezervimi kur vetura është e bllokuar ose jashtë shërbimit.
- Kontroll atomik i disponueshmërisë për rezervime paralele.

### Financat
- Pagesa të pjesshme, faturë/kupon me numër unik dhe bilanc.
- Depozita si transaksione: pranim, kthim, mbajtje dhe rregullim me arsye.
- Rakordim cash/POS/bankë.
- Shpenzime sipas veturës dhe degës.
- Raporte të ardhurash, arkëtime, depozita dhe shpenzime të ndara.
- Raport fitueshmërie operative; jo "fitim neto kontabël" pa amortizim/tatime dhe rregulla të kontabilistit.

### Organizimi dhe siguria
- Hyrje punëtorësh, role dhe leje të kontrolluara në çdo endpoint.
- Kufizim sipas degës në backend, jo vetëm fshehje e butonave.
- 2FA, kufizim tentativash, mbyllje sesionesh, audit log i plotë.
- Dokumente/fotografi në ruajtje private jashtë public_html kur hosti e lejon.
- Backup i enkriptuar jashtë hostingut dhe provë rikthimi.

### Integrimet
- WhatsApp Cloud API për konfirmim, kujtesë kthimi, anulim dhe pagesë; template të aprovuara dhe pëlqim.
- Email transaksional.
- Portal klienti.
- Nënshkrim elektronik përmes ofruesit të përshtatshëm dhe verifikim ligjor.
- API/webhooks për partnerë.
- GPS vetëm në fazë të ardhshme me pajisje dhe ofrues të zgjedhur.
- OCR/AI vetëm si ndihmë, me verifikim njerëzor.

## Rregulla të publikimit
1. Backup i plotë i skedarëve dhe databazës.
2. Test në kopje/staging të databazës.
3. Kontroll PHP lint dhe testim i rrjedhave kritike.
4. Kontroll i autorizimeve, CSRF, privatësisë dhe logimit.
5. Test i rikthimit të backup-it dhe plan kthimi mbrapa.
6. Vetëm pas kësaj bëhet upload në prodhim.

## cPanel
Arkitektura mbetet modular-monolith PHP 8.1+ dhe MySQL/MariaDB. Cron Jobs përdoren për detyra të planifikuara. Nuk kërkohet GPS, Redis, Docker apo Node server për fazën e tanishme. Shared hosting mund të mjaftojë për 30–50 vetura në fillim, por kapaciteti duhet verifikuar nga burimet reale të paketës.
