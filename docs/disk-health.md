# Kettaruum ja andmebaasi kasv

Laravel scheduler (tootmises käivita iga minut artisan schedule:run) kontrollib iga 15 minuti järel rakenduse, logide ja ajutiste failide asukohti ning PostgreSQL-i andmekausta, kui PG_DATA_PATH on määratud samal serveril juurdepääsetavale kaustale. Määra DISK_LOG_PATH ja DISK_TMP_PATH, kui kasutad muid kettaid. Kaugserveri andmeketast jälgi teenusepakkuja mõõdikutega: PostgreSQL annab rakendusele teada andmebaasi suuruse, mitte kaugketta vaba ruumi.

Vaikimisi on hoiatus 80% ja kriitiline tase 90%; muuda DISK_WARNING_PERCENT, DISK_CRITICAL_PERCENT ning DISK_MINIMUM_FREE_BYTES vastavalt vajadusele. DB_GROWTH_24H_BYTES vaikimisi 1 GiB. Esimene kasvunäit tekib pärast 24 tundi. Monitor saadab MAIL_ADMIN_ADDRESS seades määratud aadressile e-kirja ainult probleemi lisandumisel, taseme muutumisel või taastumisel. Kasuta püsimäluga jagatud Laravel cache'i, mitte array-draiverit. Viimane seis kuvatakse /haldus/kontroll lehel.

Enne varundamist kontrolli andmekettast erineval ühendatud kettal asuvat sihtkausta:

    php artisan app:backup-preflight /mnt/backup --source=/var/lib/postgresql/16/main --bytes=40000000000

Käivita pg_dump ainult pärast edukat kontrolli, suuna väljund otse sellele eraldi kettale või eraldi varundusteenusesse; ära kirjuta kogu andmebaasi koopiat andmekettale. SQLite'i korral anna --source-argumendina faili täielik tee. Haldusliidese massredigeerimine ja täielik ülekontroll kontrollivad kettaruumi enne kirjutamist.
