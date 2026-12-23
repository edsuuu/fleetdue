# fleetdue

Self-hosted management for a small car rental shop, from booking to return: availability, a fleet timeline, bookings that the database refuses to overlap, photo inspections from a phone, printable contract, closing charges, traffic fines, maintenance, and personal data protection for Brazil's LGPD. The interface is in Brazilian Portuguese only. MIT license.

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
