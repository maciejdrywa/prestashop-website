# Klaster

Notatka o dostępie do studenckiego klastra Docker Swarm i ustaleniach z zadania E2.1. Loginy, hasła i adres serwera pośredniczącego (bastionu) są w instrukcji prowadzącego. Nie zapisuj ich w repozytorium.

## Ustalenia (30.12.2026)

| Co | Wartość |
|---|---|
| Nazwa stacku i bazy | `BE_203519` |
| Port sklepu | `20351` (30.12 żadna usługa go nie wystawiała) |
| Baza danych | wspólny MySQL 5.7.41, usługa `admin-mysql_db`, port 3306 |
| Sieć bazy | `admin-mysql_default` (overlay) |
| Konto bazy | wspólne; osobnego konta dla sklepu na razie nie ma |
| Panel bazy | Adminer, port 9099 |
| Folder zespołu | `/opt/storage/actina15-20/block-storage/students/projects/students-swarm-services/BE_203519`, widoczny z węzłów klastra |
| Limit miejsca | 500 MB łącznie na wszystkie wolumeny i pliki zespołu |
| Rejestr obrazów | GHCR; `ghcr.io` i `github.com` są dostępne ze `student-swarm01` |

Baza `BE_203519` i folder zespołu są już utworzone.

## Połączenie

1. Połącz się z VPN wydziału ETI.
2. Zaloguj się na serwer, podstawiając dane z instrukcji prowadzącego:

   ```sh
   ssh -J <LOGIN_BASTIONU>@<ADRES_BASTIONU> <LOGIN_KLASTRA>@student-swarm01.maas
   ```

3. Sprawdź dostęp:

   ```sh
   docker stack ls
   ```

Jeśli węzeł nie odpowiada albo nie jest managerem, użyj `student-swarm02`, `student-swarm03` lub `student-swarm04`.

## Tunele

Polecenie działa, dopóki okno terminala jest otwarte. Tunel zamyka `Ctrl+C`.

Panel bazy, dostępny pod adresem <http://localhost:9099>:

```sh
ssh -N -L 9099:student-swarm01.maas:9099 <LOGIN_BASTIONU>@<ADRES_BASTIONU>
```

Sklep, po wdrożeniu dostępny pod adresem <https://localhost:20351>:

```sh
ssh -N -L 20351:student-swarm01.maas:20351 <LOGIN_BASTIONU>@<ADRES_BASTIONU>
```

## Zasady

- Zmieniaj tylko obiekty z prefiksem `BE_203519`. Stacków, usług, kontenerów i baz innych zespołów nie wolno ruszać.
- Usługi nie mogą być przypięte do konkretnego serwera ani wymagać instalowania na nim pakietów.
- Stare kontenery i obrazy zespołu usuwaj samodzielnie, bo klaster nie robi tego automatycznie.

## Pytania bez odpowiedzi i założenia

| Pytanie | Założenie |
|---|---|
| Limity CPU i RAM | ostrożne wartości, do zmiany po teście obciążeniowym (E2.11) |
| Serwer SMTP | własny Mailpit |
| Self-hosted runner | brak, wdrożenie skryptem |
| Adres e-mail prowadzącego do GA4 | do ustalenia |
| Uprawnienia w MySQL, w tym `CREATE VIEW` | do sprawdzenia przed importem bazy (E2.5) |
| Zapis z kontenera w folderze zespołu | do sprawdzenia przed wdrożeniem (E2.6) |
| Dostęp do GHCR z węzłów innych niż `student-swarm01` | przyjmujemy, że jest; do sprawdzenia przed wdrożeniem |