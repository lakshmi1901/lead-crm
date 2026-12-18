# Lead CRM — database (MySQL / MariaDB)

MySQL 5.7+ or MariaDB 10.3+, character set `utf8mb4`.

| File | What it is |
| --- | --- |
| `schema.sql` | All tables, indexes and relationships. Safe to run again. |
| `starter-data.sql` | Only the first super admin login. No sample places, platforms, courses, CTA options or leads. Safe to run again. |

## Import with phpMyAdmin
1. Create a database (for example `lead_crm`), collation `utf8mb4_unicode_ci`, and a user with all
   privileges on it.
2. Open the database, go to **Import**, choose `schema.sql`, click Go.
3. Import `starter-data.sql` the same way.
4. In the backend, copy `.env.example` to `api/config/.env` and fill in `DB_NAME`, `DB_USER`, `DB_PASS`.

From a terminal instead:

```
mysql -u USER -p lead_crm < schema.sql
mysql -u USER -p lead_crm < starter-data.sql
```

If you use the backend's installer, it creates the same tables for you and asks for your own admin
email and password; then you do not need these files at all.

## Combined file
`lead_crm_database.sql` = `schema.sql` + `starter-data.sql` in one file. Import just this one if you prefer.

## First sign-in
`admin@vebbox.in` / `admin123` — **change this password as soon as you sign in** (menu > Change password).
Then add your own places, platforms, courses, poster editors and CTA options in Settings, and your team under Team.

## Deleting
Only the super admin can delete: campaigns, posters, poster images, leads, call records, reviews, screenshots, office visits, Settings list items (even ones in use) and team members.

## Updating an existing database later
Re-run `schema.sql` (it only adds what is missing), or open the backend's `install/` and click
**Run upgrade**. Neither ever deletes or shrinks existing data.

## Backups
Export the whole database from phpMyAdmin (or `mysqldump`) before any update, and copy the backend's
`uploads/` folder too — posters, screenshots and recordings are files, not database rows.
