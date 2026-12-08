# Uputstvo: obaveštenja mejlom — podešavanje na produkciji

Server: `php-runner`, aplikacija u `/var/www/KPRM`.

## Pregled

Aplikacija šalje dve vrste obaveštenja iz **Администрација → Шаблони обавештења**:

| Vrsta šablona | Gde se šalje | Kako ide mejl |
|---|---|---|
| **Уз радно место** | dugme „Пошаљи обавештење" na radnom mestu | odmah, korisnicima koji vide to radno mesto |
| **Опште обавештење** | dugme „Пошаљи" uz šablon na listi šablona | preko **reda čekanja** (queue), grupi korisnika |

Opšta obaveštenja idu na stotinu i više adresa, pa se ne šalju u samom kliku nego se
stavljaju u red čekanja (tabela `jobs`), a šalje ih **pozadinski proces** `queue:work`.
Bez tog procesa mejlovi ostaju u redu i **nikad ne odlaze**.

Proces pokreće **supervisor**, isto kao proces aplikacije Uprava carina
(`/etc/supervisor/conf.d/uprava_carina.conf`).

---

## Preduslovi (provereno 08.12.2026)

- `.env` na produkciji ima `QUEUE_CONNECTION=database`.
- Tabele `jobs` i `failed_jobs` postoje.
- SMTP podešavanja u `.env` već rade (pozivnice, 2FA, reset lozinke).

---

## Korak 1 — povlačenje koda i migracije

```bash
cd /var/www/KPRM && sudo git pull && sudo php artisan migrate --force && sudo php artisan optimize:clear
```

Migracije prave tabelu `sabloni_obavestenja`, kolonu `vrsta` i dozvolu
`ObavestenjaOIspravkama` (Super Admin je dobija automatski).

## Korak 2 — supervisor podešavanje za KPRM

Jedna komanda, kopirati celu:

```bash
sudo tee /etc/supervisor/conf.d/kprm.conf > /dev/null <<'EOF'
[program:kprm-queue]
process_name=%(program_name)s
command=/usr/bin/php /var/www/KPRM/artisan queue:work database --queue=default --sleep=3 --tries=3 --max-time=3600
directory=/var/www/KPRM
user=www-data
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
redirect_stderr=true
stdout_logfile=/var/www/KPRM/storage/logs/queue-worker.log
EOF
```

## Korak 3 — učitavanje i provera

```bash
sudo supervisorctl reread && sudo supervisorctl update && sudo supervisorctl status
```

U ispisu mora da stoji `kprm-queue RUNNING` (pored procesa Uprave carina, koji se ovim ne dira).

## Korak 4 — dodela dozvole

U aplikaciji: **Улоге → измени улогу → таб „Остало" → „Обавештења о исправкама"**.
Ko ima ovu dozvolu vidi „Шаблони обавештења" i dugmad za slanje.

---

## Šta proces radi

- Šalje mejlove iz reda jedan po jedan.
- Neuspeo mejl pokušava još dva puta (`--tries=3`), zatim ga upisuje u `failed_jobs`.
- Svaki sat se sam restartuje (`--max-time=3600`), supervisor ga odmah ponovo podiže.
- Log: `/var/www/KPRM/storage/logs/queue-worker.log`.

---

## Posle svakog `git pull` — novi korak

Proces drži učitan stari kod dok se ne restartuje. Posle svakog povlačenja koda:

```bash
sudo php artisan queue:restart
```

Ceo redovni postupak posle izmena je onda:

```bash
cd /var/www/KPRM && sudo git pull && sudo php artisan migrate --force && sudo php artisan optimize:clear && sudo php artisan queue:restart
```

---

## Provera i rešavanje problema

Da li proces radi:

```bash
sudo supervisorctl status kprm-queue
```

Koliko mejlova čeka u redu (treba da padne na 0 posle slanja):

```bash
cd /var/www/KPRM && sudo php artisan tinker --execute "echo DB::table('jobs')->count();"
```

Neuspeli mejlovi:

```bash
cd /var/www/KPRM && sudo php artisan queue:failed
```

Ponovno slanje svih neuspelih (npr. posle kvara SMTP-a):

```bash
cd /var/www/KPRM && sudo php artisan queue:retry all
```

Poslednje linije loga procesa:

```bash
sudo tail -n 50 /var/www/KPRM/storage/logs/queue-worker.log
```

Ručni restart procesa:

```bash
sudo supervisorctl restart kprm-queue
```

---

## Trag u aplikaciji

Svako slanje se upisuje u **Евиденција активности**, tip **„Обавештења"**
(ko je poslao, kome, naslov i tekst). Obaveštenja uz radno mesto nose i ID radnog mesta,
pa se nalaze i filterom „ID радног места".
