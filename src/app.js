import path from 'node:path';
import express from 'express';
import { config } from './config.js';
import * as auth from './auth.js';
import { IMAGE_EXT, resolvePhotoPath, readAlbumDir, loadAlbum, getImageMeta, scaledSize } from './photos.js';
import { ALLOWED_WIDTHS, getResized } from './resize.js';

const ASSET_EXT = /\.(css|js|png|jpe?g|gif|svg|ico|woff2?|ttf|eot)$/i;
const IMAGE_CACHE = 'private, max-age=604800';
const encodePath = (segments) => segments.map(encodeURIComponent).join('/');

export function createApp() {
  const app = express();
  app.set('trust proxy', config.trustProxy);
  app.set('view engine', 'ejs');
  app.set('views', path.join(config.root, 'views'));
  app.disable('x-powered-by');

  const base = config.baseUrl;
  const assetsUrl = `${base}_assets/`;
  app.locals.baseUrl = base;
  app.locals.templateRoot = assetsUrl;

  if (base !== '/') app.get('/', (req, res) => res.redirect(base));

  // Not strict, so /admin/ and /login/ work as well as /admin and /login. Albums are handled by
  // the catch-all below, which checks the trailing slash itself.
  const router = express.Router();
  app.use(base, router);

  // Front-end assets (CSS, images). Public, so the login page can be styled.
  // Only known asset types are served from the folder.
  router.use('/_assets', (req, res, next) => {
    if (!ASSET_EXT.test(req.path)) return res.status(404).end();
    next();
  }, express.static(config.templateDir, { dotfiles: 'ignore', index: false, maxAge: '7d' }));

  router.use(express.urlencoded({ extended: false, limit: '10kb' }));
  router.use(auth.sessionMiddleware);

  // --- login / logout ---

  const safeNext = (next) => (typeof next === 'string' && next.startsWith(base) && !next.startsWith('//') && !next.includes('\\') ? next : base);

  router.get('/login', (req, res) => {
    const next = safeNext(req.query.next);
    if (req.session) return res.redirect(next);
    res.render('login', { next, error: null });
  });

  router.post('/login', async (req, res, next) => {
    try {
      const target = safeNext(req.body.next);
      if (auth.isThrottled(req.ip)) {
        return res.status(429).render('login', { next: target, error: 'Too many attempts. Try again in a few minutes.' });
      }
      if (await auth.login(req, res, req.body.password)) {
        auth.clearFailures(req.ip);
        return res.redirect(303, target);
      }
      auth.recordFailure(req.ip);
      res.status(401).render('login', { next: target, error: "That password didn't work." });
    } catch (err) {
      next(err);
    }
  });

  const logout = (req, res) => {
    auth.clearSession(res);
    res.redirect(303, `${base}login`);
  };
  router.get('/logout', logout);
  router.post('/logout', logout);

  // --- admin ---

  const requireAdmin = (req, res, next) => {
    if (req.session?.admin) return next();
    if (req.method !== 'GET' && req.method !== 'HEAD') return res.status(403).send('Forbidden');
    if (!req.session) return res.redirect(`${base}login?next=${encodeURIComponent(req.originalUrl)}`);
    // Signed in with a viewer password: ask for the admin password right here. Sending them to
    // /login would bounce straight back, because /login skips the form when already signed in.
    res.status(403).render('login', {
      next: safeNext(req.originalUrl),
      error: null,
      notice: 'Sign in with the admin password to manage passwords.',
    });
  };

  const renderAdmin = async (req, res, extra = {}) => {
    res.render('admin', {
      passwords: await auth.listPasswords(),
      csrf: auth.csrfToken(req),
      minLength: auth.MIN_PASSWORD_LENGTH,
      message: null,
      error: null,
      form: {},
      ...extra,
    });
  };

  router.get('/admin', requireAdmin, async (req, res, next) => {
    try {
      const message = req.query.added ? `Added a password for “${req.query.added}”.`
        : req.query.removed ? 'Password removed. Anyone using it has been signed out.' : null;
      await renderAdmin(req, res, { message });
    } catch (err) {
      next(err);
    }
  });

  router.post('/admin/passwords', requireAdmin, async (req, res, next) => {
    try {
      if (!auth.checkCsrf(req)) return res.status(403).send('Form expired - go back and reload the page.');
      const entry = await auth.addPassword(req.body.label, req.body.password);
      res.redirect(303, `${base}admin?added=${encodeURIComponent(entry.label)}`);
    } catch (err) {
      if (!(err instanceof auth.UserError)) return next(err);
      res.status(400);
      await renderAdmin(req, res, { error: err.message, form: { label: req.body.label ?? '', password: req.body.password ?? '' } });
    }
  });

  router.post('/admin/passwords/:id/delete', requireAdmin, async (req, res, next) => {
    try {
      if (!auth.checkCsrf(req)) return res.status(403).send('Form expired - go back and reload the page.');
      await auth.removePassword(req.params.id);
      res.redirect(303, `${base}admin?removed=1`);
    } catch (err) {
      next(err);
    }
  });

  // --- everything else is albums and photos, and needs a login ---

  router.use((req, res, next) => {
    if (req.method !== 'GET' && req.method !== 'HEAD') return next();
    if (req.session) return next();
    if (IMAGE_EXT.test(req.path)) return res.status(401).end();
    res.redirect(`${base}login?next=${encodeURIComponent(req.originalUrl)}`);
  });

  router.use(async (req, res, next) => {
    if (req.method !== 'GET' && req.method !== 'HEAD') return next();
    try {
      let segments;
      try {
        segments = req.path.split('/').filter(Boolean).map(decodeURIComponent);
      } catch {
        return notFound(res);
      }
      const abs = resolvePhotoPath(segments);
      if (!abs) return notFound(res);

      if (IMAGE_EXT.test(abs)) return await servePhoto(req, res, abs);

      await readAlbumDir(abs).catch(() => null) ? await serveAlbum(req, res, abs, segments) : notFound(res);
    } catch (err) {
      if (err.code === 'ENOENT' || err.code === 'ENOTDIR') return notFound(res);
      next(err);
    }
  });

  async function servePhoto(req, res, abs) {
    const meta = await getImageMeta(abs);
    const send = (file, opts = {}) => res.sendFile(file, { dotfiles: 'allow', headers: { 'Cache-Control': IMAGE_CACHE }, ...opts });

    if (req.query.download !== undefined) {
      res.attachment(meta.name);
      return send(abs);
    }
    const width = Number(req.query.size);
    if (req.query.size !== undefined) {
      if (!ALLOWED_WIDTHS.has(width)) return res.status(400).end();
      if (width < meta.width) return send(await getResized(abs, meta, width));
    }
    return send(abs);
  }

  async function serveAlbum(req, res, abs, segments) {
    // Albums need a trailing slash so relative photo links resolve inside them.
    const [urlPath, query = ''] = req.originalUrl.split('?');
    if (!urlPath.endsWith('/')) return res.redirect(301, `${urlPath}/${query ? `?${query}` : ''}`);

    const { photos, albums } = await loadAlbum(abs, segments);

    // Old single-photo links (?showPic=name.jpg) open that photo in the lightbox instead.
    if (typeof req.query.showPic === 'string') {
      const index = photos.findIndex((p) => p.name === req.query.showPic);
      return res.redirect(301, urlPath + (index === -1 ? '' : `#image-${index + 1}`));
    }

    const breadcrumbs = segments.length
      ? [{ title: 'Gallery', url: base }, ...segments.slice(0, -1).map((s, i) => ({ title: s, url: `${base}${encodePath(segments.slice(0, i + 1))}/` }))]
      : [];

    res.render('gallery', {
      title: segments.at(-1) ?? 'Gallery',
      breadcrumbs,
      albums: albums.map(({ name, thumb }) => ({
        name,
        url: `${encodeURIComponent(name)}/`,
        thumbUrl: thumb ? `${base}${encodePath(thumb.segments)}${thumb.meta.width > 150 ? '?size=150' : ''}` : `${assetsUrl}noImage.png`,
        thumbSize: thumb ? scaledSize(thumb.meta, 150) : { width: 150, height: 150 },
      })),
      photos: photos.map((meta) => {
        const href = encodeURIComponent(meta.name);
        const large = scaledSize(meta, 1000);
        return {
          href,
          caption: meta.caption,
          width: meta.width,
          thumbUrl: meta.width > 150 ? `${href}?size=150` : href,
          thumbSize: scaledSize(meta, 150),
          largeUrl: meta.width > 1000 ? `${href}?size=1000` : href,
          largeWidth: large.width,
        };
      }),
    });
  }

  function notFound(res) {
    res.status(404).render('404');
  }

  app.use((req, res) => notFound(res));

  // eslint-disable-next-line no-unused-vars
  app.use((err, req, res, next) => {
    console.error(err);
    if (!res.headersSent) res.status(500).send('Something went wrong.');
  });

  return app;
}
