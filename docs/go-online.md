# Putting the two websites online

`elms-domain` is the full address of the learning site, `portal-domain` that of the student portal. Replace both everywhere. Prices checked 27 December 2026, in US dollars, before tax.
**Cost:** about $31 a month for the server with daily backups, plus about $22 a year for both domains. **(?)** = not confirmed.

1. **Buy the two domains** at Cloudflare Registrar.
   - Cloudflare sells [at cost, also for renewals](https://www.cloudflare.com/application-services/products/registrar/buy-com-domains). A .com is about [$11.17 a year](https://domainoffer.net/tld/com/cloudflare) **(?** from a price tracker; check it at checkout**)**.
   - You need a verified email and a [card, PayPal, Apple Pay or Google Pay](https://developers.cloudflare.com/billing/create-billing-profile/). GCash is not listed.
   - Open the email that asks you to confirm your address. [Unconfirmed domains stop working](https://developers.cloudflare.com/registrar/get-started/register-domain/).

2. **Rent a server (VPS). This is the recommended way.** Choose DigitalOcean, region Singapore, Ubuntu 24.04, 2 vCPU / 4 GB.
   - Price: [$24 a month, daily backups 30% extra ($7.20)](https://www.digitalocean.com/pricing/droplets).
   - Same size elsewhere: [Akamai/Linode $24](https://www.akamai.com/cloud/pricing/cpu), [Amazon Lightsail $24](https://aws.amazon.com/lightsail/pricing/). None of the three pages shows a separate Singapore price **(?)**.
   - *Free trial first:* [Cloudflare Tunnel](https://developers.cloudflare.com/tunnel/llms-full.txt) shows the sites from your own PC. You still need the domains. The PC and its internet must stay on, and one upload can be [100 MB at most](https://developers.cloudflare.com/workers/platform/limits/). Don't keep real student records on it: Windows 10 support has ended.

3. **Set the DNS** in Cloudflare, for each domain: an `A` record `@` and an `A` record `www`, both with the server's IP address. Set them to **DNS only** (grey cloud).

4. **Install Caddy** and put this in `/etc/caddy/Caddyfile`. It gets the HTTPS certificates itself. It [needs](https://caddyserver.com/docs/automatic-https) step 3 done and ports 80 and 443 open. Not tried on a server yet **(?)**, so run `caddy validate --config /etc/caddy/Caddyfile` first.

   ```
   elms-domain, portal-domain {
       @laravel path /api/* /sanctum/* /auth/* /storage/*
       handle @laravel {
           root * /srv/school/server/public
           php_fastcgi unix//run/php/php8.3-fpm.sock
           file_server
       }
       handle {
           reverse_proxy 127.0.0.1:3000
       }
   }
   www.elms-domain {
       redir https://elms-domain{uri} permanent
   }
   www.portal-domain {
       redir https://portal-domain{uri} permanent
   }
   ```

5. **Set the env values.** The code already supports two domains.

   ```
   # Laravel: server/.env
   APP_ENV=production
   APP_DEBUG=false
   APP_URL=https://elms-domain
   FRONTEND_URL=https://elms-domain
   PORTAL_URL=https://portal-domain
   SANCTUM_STATEFUL_DOMAINS=elms-domain,portal-domain
   SESSION_SECURE_COOKIE=true
   TRUSTED_PROXIES=127.0.0.1

   # Nuxt: in its service file. The built site does not read .env
   NUXT_PUBLIC_SITE_URL=https://elms-domain
   NUXT_PUBLIC_PORTAL_URL=https://portal-domain
   NUXT_PUBLIC_BACKEND_API=https://elms-domain
   NITRO_HOST=127.0.0.1
   ```

   Leave out `SESSION_DOMAIN`, so each domain keeps its own cookies. The portal calls the API on its own domain by itself. In `php.ini`, set `upload_max_filesize` and `post_max_size` to at least 40M.

6. **Keep these running**, also after a restart:
   - Nuxt (`node .output/server/index.mjs`), Caddy, php-fpm and PostgreSQL 17, each as a service.
   - The scheduler, as a cron line: `* * * * * cd /srv/school/server && php artisan schedule:run`. Without it, quizzes are not handed in when time is up.
   - A database backup every day (`pg_dump`), kept outside the server, for example in its own private R2 bucket. Try restoring one.

7. **Before you tell anyone the address:**
   - Change the admin password.
   - Make a new R2 token for the school's buckets only, then delete the old one.
   - In Microsoft Entra, add both callback addresses: `https://elms-domain/auth/microsoft/callback` and `https://portal-domain/auth/microsoft/callback`.
   - Give the app its own database user, not `postgres`. Open only ports 22, 80 and 443.
   - On both domains, log in, upload a file and log out.
