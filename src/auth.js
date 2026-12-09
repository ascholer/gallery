// Password-only access: viewer passwords (managed on the admin page) and one admin password (.env).
//
// Viewer passwords are stored scrypt-hashed in data/passwords.json. A login sets a signed cookie
// that records which password was used, so deleting a password logs out everyone who used it.

import fs from 'node:fs/promises';
import { readFileSync, writeFileSync, mkdirSync } from 'node:fs';
import path from 'node:path';
import crypto from 'node:crypto';
import { promisify } from 'node:util';
import { config } from './config.js';

const scrypt = promisify(crypto.scrypt);

export const COOKIE_NAME = 'gallery_session';
export const MIN_PASSWORD_LENGTH = 6;

// --- server secret (signs cookies), generated once and kept in the data folder ---

function loadSecret() {
  const file = path.join(config.dataDir, 'session-secret');
  try {
    return readFileSync(file, 'utf8').trim();
  } catch {
    mkdirSync(config.dataDir, { recursive: true });
    const secret = crypto.randomBytes(32).toString('base64url');
    writeFileSync(file, secret, { mode: 0o600 });
    return secret;
  }
}

const secret = loadSecret();
const hmac = (value) => crypto.createHmac('sha256', secret).update(value).digest('base64url');

function safeEqual(a, b) {
  const ba = Buffer.from(String(a));
  const bb = Buffer.from(String(b));
  return ba.length === bb.length && crypto.timingSafeEqual(ba, bb);
}

// --- password store ---

const storeFile = path.join(config.dataDir, 'passwords.json');
let store = null;

async function loadStore() {
  if (store) return store;
  try {
    store = JSON.parse(await fs.readFile(storeFile, 'utf8'));
  } catch (err) {
    if (err.code !== 'ENOENT') throw err;
    store = { passwords: [] };
  }
  return store;
}

let writeQueue = Promise.resolve();
function saveStore() {
  // Serialize writes and replace the file atomically.
  writeQueue = writeQueue.then(async () => {
    await fs.mkdir(config.dataDir, { recursive: true });
    const tmp = `${storeFile}.tmp`;
    await fs.writeFile(tmp, JSON.stringify(store, null, 2), { mode: 0o600 });
    await fs.rename(tmp, storeFile);
  });
  return writeQueue;
}

async function hashPassword(password, salt) {
  const key = await scrypt(password.normalize('NFC'), Buffer.from(salt, 'base64'), 32);
  return key.toString('base64');
}

/** Returns the stored entry the password belongs to, or null. Checks every entry. */
async function findPassword(password) {
  const { passwords } = await loadStore();
  const results = await Promise.all(passwords.map(async (p) => safeEqual(await hashPassword(password, p.salt), p.hash)));
  const index = results.indexOf(true);
  return index === -1 ? null : passwords[index];
}

export async function listPasswords() {
  const { passwords } = await loadStore();
  return passwords.map(({ id, label, createdAt, lastUsedAt, useCount }) => ({ id, label, createdAt, lastUsedAt, useCount }));
}

export async function addPassword(label, password) {
  label = String(label ?? '').trim();
  password = String(password ?? '');
  if (!label) throw new UserError('Give the password a label so you know who it is for.');
  if (password.length < MIN_PASSWORD_LENGTH) throw new UserError(`Passwords need at least ${MIN_PASSWORD_LENGTH} characters.`);
  if (config.adminPassword && password === config.adminPassword) throw new UserError('That is the admin password.');
  if (await findPassword(password)) throw new UserError('That password is already in use.');

  const salt = crypto.randomBytes(16).toString('base64');
  const entry = {
    id: crypto.randomUUID(),
    label,
    salt,
    hash: await hashPassword(password, salt),
    createdAt: new Date().toISOString(),
    lastUsedAt: null,
    useCount: 0,
  };
  store.passwords.push(entry);
  await saveStore();
  return entry;
}

export async function removePassword(id) {
  await loadStore();
  const before = store.passwords.length;
  store.passwords = store.passwords.filter((p) => p.id !== id);
  if (store.passwords.length !== before) await saveStore();
}

export class UserError extends Error {}

// --- sessions (stateless signed cookie) ---

// Admin sessions carry a fingerprint of the admin password, so changing it in .env logs admins out.
const adminVersion = () => crypto.createHash('sha256').update(`admin:${config.adminPassword}`).digest('base64url').slice(0, 12);

function makeSessionValue(payload) {
  const body = Buffer.from(JSON.stringify({ ...payload, iat: Date.now() })).toString('base64url');
  return `${body}.${hmac(body)}`;
}

/** Returns { admin, passwordId } for a valid cookie value, else null. */
async function readSession(value) {
  if (!value || typeof value !== 'string') return null;
  const [body, sig] = value.split('.');
  if (!body || !sig || !safeEqual(hmac(body), sig)) return null;
  let payload;
  try {
    payload = JSON.parse(Buffer.from(body, 'base64url').toString('utf8'));
  } catch {
    return null;
  }
  if (Date.now() - payload.iat > config.sessionDays * 86400_000) return null;
  if (payload.admin) {
    return config.adminPassword && payload.v === adminVersion() ? { admin: true } : null;
  }
  const { passwords } = await loadStore();
  return passwords.some((p) => p.id === payload.pid) ? { admin: false, passwordId: payload.pid } : null;
}

function parseCookies(header = '') {
  const out = {};
  for (const part of header.split(';')) {
    const i = part.indexOf('=');
    if (i <= 0) continue;
    try {
      out[part.slice(0, i).trim()] = decodeURIComponent(part.slice(i + 1).trim());
    } catch {
      // malformed cookie - ignore it
    }
  }
  return out;
}

function setSessionCookie(req, res, value) {
  res.cookie(COOKIE_NAME, value, {
    httpOnly: true,
    sameSite: 'lax',
    secure: req.secure,
    path: config.baseUrl,
    maxAge: config.sessionDays * 86400_000,
  });
}

export function clearSession(res) {
  res.clearCookie(COOKIE_NAME, { path: config.baseUrl });
}

/** Middleware: sets req.session ({ admin, passwordId } or null) and req.sessionToken. */
export async function sessionMiddleware(req, res, next) {
  try {
    const token = parseCookies(req.headers.cookie)[COOKIE_NAME];
    req.session = await readSession(token);
    req.sessionToken = req.session ? token : null;
    next();
  } catch (err) {
    next(err);
  }
}

/** Checks a submitted password and starts a session. Returns true on success. */
export async function login(req, res, password) {
  password = String(password ?? '');
  if (!password) return false;

  if (config.adminPassword && safeEqual(password, config.adminPassword)) {
    setSessionCookie(req, res, makeSessionValue({ admin: true, v: adminVersion() }));
    return true;
  }

  const entry = await findPassword(password);
  if (!entry) return false;
  entry.lastUsedAt = new Date().toISOString();
  entry.useCount = (entry.useCount ?? 0) + 1;
  await saveStore();
  setSessionCookie(req, res, makeSessionValue({ pid: entry.id }));
  return true;
}

// --- CSRF token for admin forms, tied to the session cookie ---

export const csrfToken = (req) => hmac(`csrf:${req.sessionToken ?? ''}`);
export const checkCsrf = (req) => !!req.sessionToken && safeEqual(req.body?._csrf ?? '', csrfToken(req));

// --- failed-login throttle (per IP, in memory) ---

const FAIL_LIMIT = 10;
const FAIL_WINDOW_MS = config.loginLockoutMinutes * 60_000;
const failures = new Map();

export function isThrottled(ip) {
  const f = failures.get(ip);
  if (f && f.resetAt < Date.now()) failures.delete(ip);
  return (failures.get(ip)?.count ?? 0) >= FAIL_LIMIT;
}

export function recordFailure(ip) {
  const f = failures.get(ip) ?? { count: 0, resetAt: Date.now() + FAIL_WINDOW_MS };
  f.count += 1;
  failures.set(ip, f);
  if (failures.size > 10_000) failures.clear(); // crude memory cap
}

export function clearFailures(ip) {
  failures.delete(ip);
}
