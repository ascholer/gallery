import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import sharp from 'sharp';

// Isolated photo tree + data folder; must be set before the app modules load their config.
const tmp = await fs.mkdtemp(path.join(os.tmpdir(), 'gallery-test-'));
const photoRoot = path.join(tmp, 'photos');
const ADMIN = 'admin-test-password';
Object.assign(process.env, {
  PHOTO_ROOT: photoRoot,
  DATA_DIR: path.join(tmp, 'data'),
  ADMIN_PASSWORD: ADMIN,
  BASE_URL: '/gallery',
});

const { createApp } = await import('../src/app.js');

let server;
let origin;

before(async () => {
  const album = path.join(photoRoot, '2006', 'Pebble Beach');
  await fs.mkdir(album, { recursive: true });
  const photo = sharp({ create: { width: 1200, height: 800, channels: 3, background: '#468' } }).jpeg();
  await photo.toFile(path.join(album, 'IMG_0001.JPG'));
  await fs.writeFile(path.join(photoRoot, 'secret.txt'), 'nope');
  await new Promise((resolve) => {
    server = createApp().listen(0, '127.0.0.1', resolve);
  });
  origin = `http://127.0.0.1:${server.address().port}`;
});

after(async () => {
  server?.close();
  await fs.rm(tmp, { recursive: true, force: true });
});

const get = (url, cookie) => fetch(origin + url, { redirect: 'manual', headers: cookie ? { cookie } : {} });
const post = (url, form, cookie) => fetch(origin + url, {
  method: 'POST',
  redirect: 'manual',
  headers: { 'content-type': 'application/x-www-form-urlencoded', ...(cookie ? { cookie } : {}) },
  body: new URLSearchParams(form),
});
const cookieOf = (res) => res.headers.get('set-cookie')?.split(';')[0];

async function login(password) {
  const res = await post('/gallery/login', { password, next: '/gallery/' });
  return { res, cookie: cookieOf(res) };
}

async function csrfFor(cookie) {
  const html = await (await get('/gallery/admin', cookie)).text();
  return html.match(/name="_csrf" value="([^"]+)"/)[1];
}

test('anonymous visitors are sent to the login page and cannot fetch photos', async () => {
  const page = await get('/gallery/2006/');
  assert.equal(page.status, 302);
  assert.equal(page.headers.get('location'), '/gallery/login?next=%2Fgallery%2F2006%2F');

  const photo = await get('/gallery/2006/Pebble%20Beach/IMG_0001.JPG');
  assert.equal(photo.status, 401);
  const thumb = await get('/gallery/2006/Pebble%20Beach/IMG_0001.JPG?size=150');
  assert.equal(thumb.status, 401);
});

test('wrong password is rejected', async () => {
  const { res, cookie } = await login('not-a-password');
  assert.equal(res.status, 401);
  assert.equal(cookie, undefined);
});

test('admin can add a viewer password, viewer can browse, removal signs them out', async () => {
  const admin = await login(ADMIN);
  assert.equal(admin.res.status, 303);

  // add
  const added = await post('/gallery/admin/passwords', { label: 'Grandma', password: 'otter-maple-41', _csrf: await csrfFor(admin.cookie) }, admin.cookie);
  assert.equal(added.status, 303);

  // add without CSRF token is refused
  const forged = await post('/gallery/admin/passwords', { label: 'x', password: 'whatever-123' }, admin.cookie);
  assert.equal(forged.status, 403);

  // viewer signs in and browses
  const viewer = await login('otter-maple-41');
  assert.equal(viewer.res.status, 303);
  const album = await get('/gallery/2006/Pebble%20Beach/', viewer.cookie);
  assert.equal(album.status, 200);
  const html = await album.text();
  assert.match(html, /href="IMG_0001\.JPG"/);
  assert.match(html, /IMG_0001\.JPG\?size=150/);

  const thumb = await get('/gallery/2006/Pebble%20Beach/IMG_0001.JPG?size=150', viewer.cookie);
  assert.equal(thumb.status, 200);
  assert.equal(thumb.headers.get('content-type'), 'image/jpeg');
  const meta = await sharp(Buffer.from(await thumb.arrayBuffer())).metadata();
  assert.equal(meta.width, 150);

  const odd = await get('/gallery/2006/Pebble%20Beach/IMG_0001.JPG?size=37', viewer.cookie);
  assert.equal(odd.status, 400);

  // viewer is not an admin: asked for the admin password in place (no redirect loop)
  const adminPage = await get('/gallery/admin', viewer.cookie);
  assert.equal(adminPage.status, 403);
  assert.match(await adminPage.text(), /Sign in with the admin password/);
  const loginWithSession = await get('/gallery/login?next=%2Fgallery%2Fadmin', viewer.cookie);
  assert.equal(loginWithSession.status, 302);
  assert.equal((await get(loginWithSession.headers.get('location'), viewer.cookie)).status, 403);

  // listing shows the sign-in, and removing the password ends the viewer's session
  const adminHtml = await (await get('/gallery/admin', admin.cookie)).text();
  const id = adminHtml.match(/admin\/passwords\/([^/]+)\/delete/)[1];
  const removed = await post(`/gallery/admin/passwords/${id}/delete`, { _csrf: await csrfFor(admin.cookie) }, admin.cookie);
  assert.equal(removed.status, 303);
  const after = await get('/gallery/2006/', viewer.cookie);
  assert.equal(after.status, 302);
});

test('paths outside the photo tree and template sources are not served', async () => {
  const { cookie } = await login(ADMIN);
  for (const url of [
    '/gallery/..%2F..%2Fpackage.json',
    '/gallery/%2e%2e/%2e%2e/package.json',
    '/gallery/secret.txt',
    '/gallery/.templates/default/gallery.template.php',
    '/gallery/_assets/gallery.template.php',
    '/gallery/data/passwords.json',
    '/gallery/nope/',
  ]) {
    const res = await get(url, cookie);
    assert.equal(res.status, 404, url);
  }
  const css = await get('/gallery/_assets/gallery.css');
  assert.equal(css.status, 200);
});

test('albums redirect to a trailing slash, and old ?showPic links open the lightbox', async () => {
  const { cookie } = await login(ADMIN);
  const noSlash = await get('/gallery/2006/Pebble%20Beach', cookie);
  assert.equal(noSlash.status, 301);
  assert.equal(noSlash.headers.get('location'), '/gallery/2006/Pebble%20Beach/');

  const old = await get('/gallery/2006/Pebble%20Beach/?showPic=IMG_0001.JPG', cookie);
  assert.equal(old.status, 301);
  assert.equal(old.headers.get('location'), '/gallery/2006/Pebble%20Beach/#image-1');
});

test('admin and login pages work with or without a trailing slash', async () => {
  const anon = await get('/gallery/admin/');
  assert.equal(anon.status, 302);
  assert.equal(anon.headers.get('location'), '/gallery/login?next=%2Fgallery%2Fadmin%2F');

  const head = await fetch(`${origin}/gallery/admin`, { method: 'HEAD', redirect: 'manual' });
  assert.equal(head.status, 302);

  assert.equal((await get('/gallery/login/')).status, 200);

  // Signing in from that redirect lands on the admin page, not a "Not found" album.
  const res = await post('/gallery/login/', { password: ADMIN, next: '/gallery/admin/' });
  assert.equal(res.status, 303);
  assert.equal(res.headers.get('location'), '/gallery/admin/');
  const page = await get('/gallery/admin/', cookieOf(res));
  assert.equal(page.status, 200);
  assert.match(await page.text(), /<h1>Passwords<\/h1>/);
});

test('repeated failures are throttled', async () => {
  let res;
  for (let i = 0; i < 12; i++) res = (await login(`wrong-${i}`)).res;
  assert.equal(res.status, 429);
});
