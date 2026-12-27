# ENJ eLMS server

Laravel 13 API for the Nuxt website in `../client`. PostgreSQL, with Sanctum cookie log in and CSRF.

## Start

1. Put your PostgreSQL password in `DB_PASSWORD` in `.env`, and check `DB_PORT`.
2. `php artisan migrate --seed --force` creates the database, the tables and one super admin.
3. `composer dev` starts the API on http://localhost:8000.

The super admin has User ID `admin`. Its password is `SEED_ADMIN_PASSWORD` in `.env`.
For a real super admin: `php artisan admin:create`. For sample people and courses: `php artisan db:seed --class=SampleSeeder`.

On another computer, run `composer setup` first and fill in the new `.env`.

## Structure

| Folder | Job |
| --- | --- |
| `app/Http/Controllers` | Checks the input and who may do it, with a guard, then calls a service |
| `app/Service` | The rules, and all reading from the database |
| `app/Repository` | Every create, update and delete |
| `app/Http/Resources` | What the API sends back |
| `app/Guard` | Permission checks: who may see or change a course, file, group, profile or message |
| `app/Contracts`, `app/Storage` | `ImageStorage` and its two versions, Cloudflare and this computer. `AppServiceProvider` picks one |
| `app/Support` | Settings: the JSON in `users.settings` and its defaults |
| `docs/database.dbml` | Database diagram, for https://dbdiagram.io/d |

`php artisan make:api-scoped Quiz` makes the controller, service, repository and resource for something new.
`php artisan make:stub Service/Example` makes an empty class.

## Users

Everyone has a row in `users`. Teachers and admins also have one in `personels` (`role` is `teacher` unless
you choose `school_admin` or `super_admin`), and students have one in `students`. A user with neither is a parent.

Log in with Microsoft works for students, teachers and parents whose email an admin added. The admin log in works
for people in `personels` who have a User ID and password.

## Two websites

The eLMS and the student portal can each have their own domain, and use this same API and database. Without `PORTAL_URL` there is
only the eLMS.

1. Let the web server of **both** domains send `/api`, `/sanctum`, `/auth` and `/storage` to this API. It has to pass on the
   `Host` of the visitor, and set `X-Forwarded-For` and `X-Forwarded-Proto`.
2. Fill in `.env`:

   ```
   APP_URL=https://enj-elms.com
   FRONTEND_URL=https://enj-elms.com
   PORTAL_URL=https://enj-portal.com
   TRUSTED_PROXIES=127.0.0.1
   ```

   `TRUSTED_PROXIES` is the IP address of that web server, as this API sees it. Without it, all visitors look like one person, and
   they block each other after a few wrong passwords. Only use `*` when nobody can reach this API without the web server.
3. Leave `SESSION_DOMAIN` out. Each website has its own log in.
4. In the Entra app registration, enter both redirect addresses: `https://enj-elms.com/auth/microsoft/callback` and
   `https://enj-portal.com/auth/microsoft/callback`.

Only students can log in on the portal. Everyone else is told to use the eLMS. Links to choose a password always open the eLMS.

To try the portal on this computer, set `PORTAL_URL=http://enj-portal.localhost:3000`. Its API is http://enj-portal.localhost:8000.

## Microsoft accounts for new students

Someone new gets a school email and a Microsoft account when they are enrolled, once this is done:

1. In Microsoft Entra, open the app registration and then **API permissions**. Add the Microsoft Graph **application** permissions
   `User.Create` and `User.Read.All`, and click **Grant admin consent**.
2. Fill in `MICROSOFT_DOMAIN` in `.env`: the part of the school emails after the @. It has to be a domain of the same Microsoft Entra.

Without `MICROSOFT_DOMAIN` the registrar types the school email, and the Microsoft account has to exist already.

## Pictures and files in Cloudflare R2

The database only has the path of a picture or file as text. The files themselves go to two private buckets:

- `R2_BUCKET`, for the eLMS: pictures, handouts, submitted work, and the files of lockers, messages and comments.
- `R2_PORTAL_BUCKET`, for the documents of enrollments, schools and personnel. Without it they go to `R2_BUCKET`.

Everything stays in `storage/app` until the `R2_...` settings in `.env` are filled in:

1. In the Cloudflare dashboard, open R2 and create the two buckets. Leave them private.
2. Under **API Tokens**, click **Manage** and create a token with **Object Read and Write**, for those two buckets only.
3. Copy the account ID, the bucket names and the two keys into `.env`. The secret key is shown only once.
4. `php artisan images:to-cloudflare` copies what is already on this computer. Run it again after changing a bucket.

## Tests

`php artisan test` empties and uses its own database, `enj_elms_test`. Create that one once:
`createdb -h 127.0.0.1 -p 2121 -U postgres enj_elms_test`

## Security

- Log ins, wrong passwords and account changes are kept for 90 days in `storage/logs/security-*.log`.
- Log in stops after 5 wrong tries a minute, and 20 in 15 minutes for one account.
- Uploads are checked inside, kept outside the public folder, and limited to `MAX_STORAGE_MB` per person.

## Before going online

- `APP_ENV=production` and an https `APP_URL`. This also turns on secure cookies, hides error details, blocks
  commands that empty the database, and refuses leaked passwords.
- Don't use the `postgres` account, it can do anything. Give the app its own:
  `CREATE ROLE enj_app LOGIN PASSWORD '...'; CREATE DATABASE enj_elms OWNER enj_app;`
- `FRONTEND_URL` for the real address, and see [Two websites](#two-websites) for the portal and `TRUSTED_PROXIES`
- The `MICROSOFT_...` settings and a real mail server
- Run `php artisan schedule:run` every minute, so unused uploads are deleted
