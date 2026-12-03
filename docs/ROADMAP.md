# Rruga e zhvillimit – RENT A CAR ALBERTI

Synimi: 30–50 automjete, 2–3 dege, pa GPS ne fazen e pare, PHP/MySQL ne cPanel.

## Faza 0 – Stabilizimi dhe siguria
- [ ] Kontroll i skemes reale dhe versionit PHP/MySQL ne cPanel.
- [ ] Mbrojtje e instaluesit/migrimeve dhe heqje pas instalimit.
- [ ] Testim i login, CSRF, session, rezervimit, pagesave dhe kontrates.
- [ ] Backup para migrimit dhe prove rikthimi.
- [ ] Logim gabimesh pa ekspozuar sekrete.
- [ ] Verifikim i kontrates me jurist/kontabilist sipas nevojes.
Dalja: version stabil per nje dege, me skenare testimi.

## Faza 1 – Operacionet e flotes
- [ ] Kalendar ditor/javor/mujor per te gjitha veturat.
- [ ] Rrjedha pending → confirmed → ready → active → return inspection → completed.
- [ ] Dorezim/kthim me kilometra, karburant, pajisje, deme dhe fotografi.
- [ ] Depozite: pranim, mbajtje, zbritje me arsye dhe kthim.
- [ ] Pagesa te pjesshme, bilanc i mbetur dhe fature/kupon i printueshem.
- [ ] Bllokim veture per servis, kontroll ose demtim.
Dalja: punetori kryen qirane nga kerkesa deri ne mbyllje.

## Faza 2 – Role dhe dege (para hapjes se deges se dyte)
- [ ] Llogari punetoresh me role/leje reale ne cdo endpoint.
- [ ] Tabele branches dhe dege fillestare Xerxe – Rahovec.
- [ ] Shtim branch_id me migrim pa humbje te dhenash.
- [ ] Veturat, rezervimet, shpenzimet dhe eventet lidhen me degen.
- [ ] Filtrim i te dhenave ne backend sipas deges.
- [ ] Transferim automjeti ndermjet degeve me histori.
- [ ] Pamje qendrore per super administratorin.
Dalja: dega e dyte punon pa pare/ndryshuar degen tjeter, pervec roleve qendrore.

## Faza 3 – Automatizime dhe komunikim
- [ ] WhatsApp Cloud API per konfirmim, kujtese, anulim dhe pagesa.
- [ ] Ditelindje vetem per klientet me opt-in.
- [ ] Kujtese per kthim, servis dhe skadim dokumentesh.
- [ ] Cron me lock, log dhe retry.
- [ ] Email per rezervime dhe raporte.
Dalja: test me template te aprovuar dhe numer testues; sekretet vetem ne cPanel.

## Faza 4 – Raportim menaxherial
- [ ] Te ardhura, pagesa, depozita dhe borxhe si kategori te ndara.
- [ ] Shpenzime sipas vetures dhe deges.
- [ ] Shfrytezimi i flotes dhe fitueshmeria sipas vetures.
- [ ] Raporte mujore/vjetore dhe eksport CSV/PDF.
- [ ] Audit trail per ndryshimet financiare dhe administrative.
Dalja: raporte te rakorduara me kontabilistin.

## Faza 5 – Business/Enterprise sipas nevojes
- [ ] Portal klienti me rezervime dhe dokumente.
- [ ] Nenshkrim elektronik me ofrues te pershtatshem dhe vlere ligjore te verifikuar.
- [ ] API/webhooks per partnere dhe kanale rezervimi.
- [ ] OCR per futje te dhenash nga dokumentet, me konfirmim njerezor.
- [ ] Integrim GPS me ofrues te jashtem (jo tani).
- [ ] Analitika te avancuara dhe parashikim kerkese.
Dalja: cdo integrim zgjidhet sipas kostos, sigurise, ligjit dhe perdorimit real.

## Rregulli i publikimit
Asnje faze nuk quhet e perfunduar vetem sepse kodi eshte ne GitHub. Kerkohen kontroll sintakse/review, migrim prove ne kopje databaze, testim i rrjedhave, backup dhe plan rollback, pastaj testim ne cPanel. Pronari ben vetem upload kur merr udhezim se skedaret jane gati. Asnje fjalekalim, token apo dokument real nuk vendoset ne GitHub.
