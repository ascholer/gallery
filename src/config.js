import path from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// Values already in the environment win over .env.
try {
  process.loadEnvFile(path.join(ROOT, '.env'));
} catch {
  // no .env file - fine
}

const env = process.env;
const production = env.NODE_ENV === 'production';

const base = (env.BASE_URL ?? '/gallery').replace(/^\/+|\/+$/g, '');

export const config = {
  root: ROOT,
  production,
  port: Number(env.PORT || 3000),
  host: env.HOST || '127.0.0.1',

  /** URL prefix the gallery lives under, always with leading and trailing slash. */
  baseUrl: base ? `/${base}/` : '/',

  /** Folder tree of albums and photos. */
  photoRoot: path.resolve(ROOT, env.PHOTO_ROOT || '.'),

  /** Writable folder for passwords, session secret and resized images. */
  dataDir: path.resolve(ROOT, env.DATA_DIR || 'data'),

  /** Existing front-end assets (CSS, icons) from the PHP version. */
  templateDir: path.join(ROOT, '.templates', 'default'),

  adminPassword: env.ADMIN_PASSWORD || '',
  sessionDays: Number(env.SESSION_DAYS || 60),

  /** After too many wrong passwords, how long an IP has to wait before trying again. */
  loginLockoutMinutes: Number(env.LOGIN_LOCKOUT_MINUTES || 5),

  /** Express "trust proxy" setting - needed behind nginx so req.ip is the real client. */
  trustProxy: env.TRUST_PROXY ?? (production ? 'loopback' : false),
};
