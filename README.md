# Gallery

A password-protected photo gallery. Albums are just folders: `2006/July/Colorado/` is an album
inside `July` inside `2006`. Photos inside a folder are shown oldest-first by EXIF capture date.

Node 22 + Express 5. Thumbnails (150px) and lightbox images (1000px) are made on first request
with [sharp](https://sharp.pixelplumbing.com/) and cached in `data/resizes/`.

This replaces an older PHP version (removed; see git history before the cleanup commit). The
front end (CSS, images, jQuery + Fancybox) is unchanged: `views/gallery.ejs` is a port of the
PHP gallery template, and the CSS and images are still served from `.templates/default/`.

## Access

- Visitors get a single password box at `/gallery/login`. There is no username.
- Sign in with `ADMIN_PASSWORD` (from `.env`) and open `/gallery/admin` to add or remove
  viewer passwords. Each one has a label ("Grandma") and shows when it was last used.
- Removing a password signs out everyone who used it. Changing `ADMIN_PASSWORD` signs out
  admin sessions.
- Passwords are stored scrypt-hashed in `data/passwords.json`. Sign-ins last `SESSION_DAYS`
  (default 60).
- Every photo, thumbnail and download goes through the app, so nothing is reachable without
  signing in. After 10 failed attempts an IP has to wait `LOGIN_LOCKOUT_MINUTES` (default 5).

## Local development

```powershell
npm install
copy .env.example .env   # then set ADMIN_PASSWORD
npm run dev              # http://localhost:3000/gallery/
npm test
```

With `PHOTO_ROOT=.` the album folders (`2006/`, `2020/`) sit in the project folder; they are
git-ignored.

## URLs

| URL | What |
|---|---|
| `/gallery/2006/July/` | album page |
| `/gallery/2006/July/IMG_1.jpg` | original photo |
| `...IMG_1.jpg?size=150` / `?size=1000` | resized copy (only these widths) |
| `...IMG_1.jpg?download` | original as a download |
| `/gallery/2006/July/?showPic=IMG_1.jpg` | old link format, redirects to `#image-N` (opens the lightbox) |
| `/gallery/admin` | manage passwords |

## Deploying to the VPS (nginx)

1. **Node 22 LTS** on the server (e.g. from NodeSource), then copy this project to
   `/opt/gallery` and run `npm ci --omit=dev`.

2. **`.env`** in `/opt/gallery`:

   ```ini
   NODE_ENV=production
   ADMIN_PASSWORD=<long random string>
   PHOTO_ROOT=/var/www/ascholer.org/gallery   # where the album folders live now
   DATA_DIR=/var/lib/gallery          # writable by the service user
   ```

   `chmod 600 .env`. The photo folder only needs to be readable by the service user.

3. **systemd** at `/etc/systemd/system/gallery.service`:

   ```ini
   [Unit]
   Description=Photo gallery
   After=network.target

   [Service]
   WorkingDirectory=/opt/gallery
   ExecStart=/usr/bin/node src/server.js
   User=www-data
   Restart=on-failure
   StateDirectory=gallery

   [Install]
   WantedBy=multi-user.target
   ```

   `systemctl enable --now gallery`

4. **nginx**: replace every `/gallery` location (the `try_files`/`@galleryApp` pair and the
   `~ /gallery/.*\.php$` block) with a proxy. nginx must no longer serve files from the photo
   folder directly, or the password can be bypassed. `^~` matters: without it the site-wide
   `location ~ \.php$` regex still wins for `/gallery/*.php`.

   ```nginx
   location = /gallery { return 301 https://$host/gallery/; }
   location ^~ /gallery/ {
       if ($scheme = http) { return 301 https://$host$request_uri; }  # passwords only over HTTPS
       proxy_pass http://127.0.0.1:3000;
       proxy_http_version 1.1;
       proxy_set_header Host $host;
       proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
       proxy_set_header X-Forwarded-Proto $scheme;
   }
   ```

   Then `nginx -t && systemctl reload nginx`. Check that a photo URL opened in a private
   window gets a 401.

5. **Reuse the old thumbnails** (optional, once, before deleting `.resizes/`). The PHP version's
   150px and 1000px copies are hard-linked into the new cache, so they aren't regenerated:

   ```sh
   cd /opt/gallery
   sudo -u www-data node scripts/import-old-resizes.js --dry-run   # report only
   sudo -u www-data node scripts/import-old-resizes.js
   ```

   It reads `<PHOTO_ROOT>/.resizes` (or `--from <dir>`), and is safe to rerun. Photos stored
   sideways (EXIF rotation) are skipped because the old copies of those aren't upright; they and
   anything else missing are made on first view, or add `--generate-missing` to make them all now.

6. After the cut-over, delete the old PHP version's files from `/var/www/ascholer.org/gallery`
   (`*.php`, `.templates/`, `.resizes/`), leaving just the album folders. The
   `ascholer_gallery` MySQL database is no longer used.
