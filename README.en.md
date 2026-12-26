# fleetdue

Self-hosted management for a small car rental shop, from booking to return: availability, a fleet timeline, bookings that the database refuses to overlap, photo inspections from a phone, printable contract, closing charges, traffic fines, maintenance, and personal data protection for Brazil's LGPD. The interface is in Brazilian Portuguese only. MIT license.

![Home screen: counters across the top, the fleet timeline and, below it, what needs attention](site/midia/01-hoje.png)

The home screen is the whole fleet on a 14-day timeline. The counters across the top are the menu: pick one (pickups, returns, overdue, not picked up, workshop, service due, fines) and the timeline keeps only those cars, with their list below. A time slider marks what falls due by the hour you choose.

[Project page](https://edsuuu.github.io/fleetdue/) | [Português](README.md)

## Run it

Requires PHP 8.4 or 8.5 (`pdo_sqlite`, `gd`, `exif`, `intl`, `mbstring`), Composer 2, Node 22+ and Git. The database is a SQLite file.

```bash
git clone https://github.com/edsuuu/fleetdue.git
cd fleetdue
composer setup
php artisan db:seed --class=DemoSeeder
php artisan fleetdue:servir
```

Open `http://localhost:8000` and sign in as `gerente@example.com` or `atendente@example.com`, password `demonstracao` (demo data only). Use `fleetdue:servir`, not `php artisan serve`: it raises PHP's upload limits for inspection photos.

For phone inspections, production setup, backups (keep `APP_KEY` safe and apart from the database) and known limits, see the [Portuguese README](README.md).

## Develop

```bash
composer check                          # static analysis, code style and tests
npx playwright install && npm run e2e   # screens in three engines, rules and walkthrough; needs ffmpeg
bash bin/conferir-repo.sh               # clean clone, install, tests, server, login and history
```

CI runs `composer check` on PHP 8.4 and 8.5, and the `telas` job opens every screen in Chromium, Firefox and WebKit at seven widths from 320 to 1920 px. Screenshots stay in the `telas` artifact for 14 days. To run it on your branch: `gh workflow run ci.yml --ref <branch>`.
