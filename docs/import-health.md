# Registri impordi seire

1. Käivita pärast juurutamist `php artisan migrate --force`. Seiretabel ei kopeeri ega muuda dokumente.
2. Sea `.env`-is `ADMIN_EMAIL` (vt `config/mail.php`) ja töökorras e-posti saatja. Käsitsi kontroll: `php artisan app:import-health`. Kui mõni register vajab tähelepanu, tagastab käsk veakoodi ja saadab muutunud koondseisu e-postiga. Sama hoiatuste komplekti kordamisel uut kirja ei saadeta; kõigi hoiatuste lahenemisel saadetakse taastumisteade.
3. Veendu, et käib Laraveli ajastaja (`php artisan schedule:run` iga minut või samaväärne juba toimiv teenus). `app:import-health` jookseb kord tunnis. See kontrollib registreid, mitte ei planeeri nende importi.
4. Ava administraatorina **Kontroll → Registrite impordi tervis**. Vaikimisi on uue dokumendita periood 7 päeva ning tõrketeate piir 3 järjestikust ebaõnnestunud importi. Muuda `config/import_health.php` faili `overrides` kirjet registri täpse baas-URL-i järgi. Pärast muudatust uuenda kasutusel olevat konfiguratsioonivahemälu. RMK puuduva ID jada vaikimisi piir on 200.

Seire võtab registrid nimekirjast `resources/registries.txt` ning andmebaasis seadistatud registritest. Esimesel kontrollil võetakse varasem edukas import võimaluse korral registri `last_fetched_at` väljast ja uusim dokument selle andmebaasi lisamise aja järgi. Tühja registri jaoks algab tähtaeg seire esimesest kontrollist. Edaspidi kirjutab tulemust standardkäsk `app:fetch`: edukas käivitus nullib järjestikused tõrked, kuid uut dokumenti ei registreerita, kui midagi ei lisandunud. Eraldi importijad peavad sama teenust ise kutsuma; juba paralleelselt jooksva Zone’i eraldiseisva taustatõmbe kohta ei saa selle seire põhjal edukust järeldada.

Käsu testid kasutavad väljamõeldud registrit ja võrgumokke, mitte päris avalikke registreid.
