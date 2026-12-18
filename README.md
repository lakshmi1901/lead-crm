# Lead CRM — full hosting package (frontend + backend + database)

No sample data inside. Only one login is created so you can sign in:
**admin@vebbox.in / admin123** — change the password right after the first sign-in.

```
public_html/            -> upload the CONTENTS to your hosting's public_html (or a sub-folder)
  index.html, config.js, assets/, .htaccess     website
  backend/                                      PHP API, installer, uploads
database/
  lead_crm_database.sql                         import this one file in phpMyAdmin (schema + admin login)
  schema.sql, starter-data.sql                  same thing, split in two
```

## Steps (cPanel / Hostinger)
1. Upload everything inside `public_html/` to your site's `public_html/`.
2. hPanel/cPanel > MySQL Databases: create a database + user, give the user all privileges.
3. Choose ONE:
   - **Installer:** open `https://your-site/backend/install/`, fill in the DB details and your own
     admin email + password, click Install. Then delete the `backend/install` folder.
   - **phpMyAdmin:** import `database/lead_crm_database.sql`, then copy `backend/.env.example` to
     `backend/api/config/.env` and fill in `DB_NAME`, `DB_USER`, `DB_PASS`.
4. Make `backend/uploads/` (ads, screens, recordings) and `backend/api/logs/` writable (755).
5. Open `https://your-site/` and sign in.
6. Settings: add your places, platforms, courses, poster editors and CTA options. Team: add members.

## Who can delete
Only the **super admin** sees and can use delete: ad campaigns, posters (gallery + poster image),
leads (call & WhatsApp), call records, reviews, screenshots, office visits, Settings items
(even ones in use — the records just lose that value) and team members.
Admin / marketing / telecaller can add and edit, but not delete.

Using Netlify for the website instead? Upload `public_html/backend/` here as above, and use
`lead-crm-netlify.zip` for the website.
