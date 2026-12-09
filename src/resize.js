// On-demand resized copies, cached on disk (replaces the ImageMagick shell-out in image.php).

import fs from 'node:fs/promises';
import path from 'node:path';
import { createHash } from 'node:crypto';
import sharp from 'sharp';
import { config } from './config.js';

/** Only these widths can be requested, so the cache can't be filled with arbitrary sizes. */
export const ALLOWED_WIDTHS = new Set([150, 1000]);

const JPEG_QUALITY = 85;
const inflight = new Map();

/** Where the cached copy of absFile at `width` lives. Changes when the original is modified. */
export function resizedPath(absFile, meta, width) {
  const isPng = /\.(png|gif)$/i.test(absFile);
  const rel = path.relative(config.photoRoot, absFile);
  const key = createHash('sha1').update(`${rel}|${meta.mtimeMs}|${width}`).digest('hex');
  return path.join(config.dataDir, 'resizes', key.slice(0, 2), `${key}${isPng ? '.png' : '.jpg'}`);
}

/** Returns the path of a cached copy of absFile scaled to `width` (creating it if needed). */
export async function getResized(absFile, meta, width) {
  const isPng = /\.(png|gif)$/i.test(absFile);
  const out = resizedPath(absFile, meta, width);

  try {
    await fs.access(out);
    return out;
  } catch {
    // not cached yet
  }

  if (inflight.has(out)) return inflight.get(out);

  const job = (async () => {
    await fs.mkdir(path.dirname(out), { recursive: true });
    const tmp = `${out}.${process.pid}.${Math.random().toString(36).slice(2)}.tmp`;
    // rotate() applies EXIF orientation so the output is upright without relying on the tag.
    let img = sharp(absFile).rotate().resize({ width, withoutEnlargement: true });
    if (width > 500) img = img.sharpen({ sigma: 0.5 });
    img = isPng ? img.png() : img.jpeg({ quality: JPEG_QUALITY });
    try {
      await img.toFile(tmp);
      await fs.rename(tmp, out);
    } catch (err) {
      await fs.rm(tmp, { force: true });
      throw err;
    }
    return out;
  })().finally(() => inflight.delete(out));

  inflight.set(out, job);
  return job;
}
