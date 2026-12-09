# Gallery

A password-protected photo gallery. Albums are just folders: `2006/July/Colorado/` is an album
inside `July` inside `2006`. Photos inside a folder are shown oldest-first by EXIF capture date.

Node 22+ (the server runs 26) + Express 5. Thumbnails (150px) and lightbox images (1000px) are made on first request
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

On the server the app, the album folders and `data/` all live together in
`/var/www/ascholer.org/gallery`:

```
/var/www/ascholer.org/gallery/
├── 2006/ 2007/ ... 2026/    album folders (photos)
├── .templates/default/      CSS and images the pages use - keep
├── src/ views/ scripts/ node_modules/ package.json ...
├── .env                     settings, including the admin password
└── data/                    passwords, session secret, resized images (written by the app)
```

Top-level folders named `node_modules`, `src`, `views`, `data`, `test` or `scripts`, and anything
starting with `.`, are never shown as albums. Any other folder there is.

1. **Node 22 or newer** on the server (e.g. from NodeSource). Copy this project into
   `/var/www/ascholer.org/gallery` next to the album folders, then in that folder run
   `npm ci --omit=dev`.

2. **`.env`** in the same folder. `PHOTO_ROOT` and `DATA_DIR` keep their defaults (`.` and
   `data`), so they can be left out:

   ```ini
   NODE_ENV=production
   ADMIN_PASSWORD=<long random string>
   ```

3. **Permissions.** The app runs as `www-data` and only needs to read everything except
   `data/`, which is the one folder it writes to. Run these in this order (the first `chown`
   would also reset `data/`), and again after each code update:

   ```sh
   cd /var/www/ascholer.org/gallery
   sudo chown -R root:www-data .
   sudo chmod -R u+rwX,g+rX,g-w,o-rwx .
   sudo install -d -o www-data -g www-data -m 700 data
   sudo chown -R www-data:www-data data
   ```

   This leaves `.env` readable by `www-data` but not other users. Don't `chown -R www-data`
   the whole folder: that would let the app change its own code and the photos.

4. **systemd** at `/etc/systemd/system/gallery.service`:

   ```ini
[Unit]
Description=Photo gallery
After=network.target

[Service]
WorkingDirectory=/var/www/ascholer.org/gallery
ExecStart=/usr/bin/node src/server.js
User=www-data
Restart=on-failure

[Install]
WantedBy=multi-user.target
   ```

   `systemctl enable --now gallery`, then `curl -sI http://127.0.0.1:3000/gallery/` should
   show a `302` to `/gallery/login`.

5. **nginx**: in the `server` block that answers HTTPS for `ascholer.org`, replace every
   `/gallery` location (the `try_files`/`@galleryApp` pair and the `~ /gallery/.*\.php$` block)
   with a proxy. nginx must not serve anything under `/gallery/` from disk: the photos would
   bypass the password, and `data/` and `.env` hold the passwords and secrets. `^~` matters:
   without it the site-wide `location ~ \.php$` regex still wins for `/gallery/*.php`. The two
   `deny` lines are a backstop in case the proxy block is ever changed; nginx also runs as
   `www-data`, so file permissions alone don't keep it out of `data/`.

   ```nginx
   location = /gallery { return 301 https://$host/gallery/; }
   location ^~ /gallery/data/ { deny all; }
   location = /gallery/.env   { deny all; }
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
   window gets a 401, and that `/gallery/data/passwords.json` and `/gallery/.env` get a 403
   or 404.

6. **Reuse the old thumbnails** (optional, once, before deleting `.resizes/`). The PHP version's
   150px and 1000px copies are hard-linked into `data/resizes/`, so they aren't regenerated:

   ```sh
   cd /var/www/ascholer.org/gallery
   sudo -u www-data node scripts/import-old-resizes.js --dry-run   # report only
   sudo -u www-data node scripts/import-old-resizes.js
   ```

   It reads `.resizes/` (or `--from <dir>`), and is safe to rerun. Photos stored sideways
   (EXIF rotation) are skipped because the old copies of those aren't upright; they and
   anything else missing are made on first view, or add `--generate-missing` to make them all
   now.

7. **Remove the PHP leftovers** once the new version is working: the old `*.php` files,
   `.resizes/`, `Vagrantfile`, `exifSchema.txt` and `404.html`. Keep `.templates/default/`;
   the new pages use its CSS and images. The `ascholer_gallery` MySQL database is no longer
   used.

### Updating

Copy the new code over the old (or `git pull`), then:

```sh
cd /var/www/ascholer.org/gallery
sudo npm ci --omit=dev
# rerun the permission commands from step 3
sudo systemctl restart gallery
```
