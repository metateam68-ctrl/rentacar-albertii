# RENT A CAR ALBERTI SH.P.K.

Aplikacion fillestar PHP/MySQL për menaxhimin e flotës dhe kërkesave të rezervimit.

## Mjedisi
- PHP 8.1+ me PDO MySQL
- MySQL/MariaDB
- cPanel hosting me HTTPS

## Instalimi në cPanel
1. Krijo databazën MySQL dhe përdoruesin te cPanel → MySQL Databases.
2. Jep përdoruesit privilegjet ALL PRIVILEGES për databazën.
3. Ngarko përmbajtjen e kësaj depoje në public_html (ose në nën-dosjen e domenit).
4. Hape https://rentacar-alberti.com/setup.php dhe vendos hostin, emrin e databazës, përdoruesin dhe fjalëkalimin MySQL. Në cPanel hosti zakonisht është localhost; përdor emrat e plotë me prefiksin e llogarisë.
5. Vendos emrin dhe një fjalëkalim unik të administratorit me së paku 12 karaktere.
6. Pas instalimit, fshije setup.php nga serveri.
7. Hyr te /index.php?admin=1, shto veturat dhe kontrollo rezervimet.

## Çfarë përfshihet aktualisht
- Faqe publike shqip, responsive, me listën e veturave.
- Formular për kërkesë rezervimi; kërkesat ruhen si në pritje, jo si rezervime të konfirmuara.
- Panel hyrjeje administratori me fjalëkalim të hash-uar.
- Shtim/fshirje veturash, ndryshim statusi të rezervimeve dhe regjistrim pagesash.
- Gjenerim i kontratës/autorizimit A4 për printim ose ruajtje si PDF nga shfletuesi.
- Mbrojtje bazë CSRF dhe kufizim i listimit të direktorive.

## Të dhënat e biznesit
- RENT A CAR ALBERTI SH.P.K.
- Xerxe – Rahovec, Kosovë
- Nr. biznesit: 810132225
- 044 548 111 / 049 424 111 / 043 543 145
- WhatsApp Business: +383 49 424 111
- Monedha: EUR

## Ende nuk është implementuar
Ky është versioni fillestar funksional, jo sistem i plotë i verifikuar në hostimin real. Nuk përfshin ende profile të veçanta punëtorësh, regjistër të veçantë klientësh, blacklist, kontroll automatik të përplasjeve të datave/disponueshmërisë, mirëmbajtje/dëme, raporte të avancuara, backup automatik, dërgim WhatsApp API ose urime automatike për ditëlindje. WhatsApp API kërkon konfigurim të llogarisë Meta, Phone Number ID, token të ruajtur në server, modele mesazhesh të aprovuara, pëlqim të klientit dhe cron job. Mos vendos tokenë apo fjalëkalime në GitHub.

## Para përdorimit real
Testo në staging me të dhëna prove. Shto SSL, kufizim hyrjesh administratori, backup të databazës dhe verifikim ligjor të kontratës. Mos e përdor dokumentin si kontratë përfundimtare pa kontroll juridik dhe plotësim të kushteve specifike (depozitë, kilometra, sigurim, dëme, shoferë shtesë, kufij udhëtimi).