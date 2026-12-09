// Reads albums (directories) and photos from config.photoRoot.
// Replaces gallery.php / image.php.

import fs from 'node:fs/promises';
import path from 'node:path';
import sharp from 'sharp';
import exifr from 'exifr';
import { config } from './config.js';

export const IMAGE_EXT = /\.(jpe?g|png|gif)$/i;

// Top-level folders that are never albums (matters when PHOTO_ROOT is the project folder in dev).
const IGNORED_TOP_DIRS = new Set(['node_modules', 'src', 'views', 'data', 'test', 'scripts']);

const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July',
  'August', 'September', 'October', 'November', 'December'];

/**
 * Turn decoded URL path segments into an absolute path inside photoRoot.
 * Returns null for anything that tries to escape it or reach hidden files.
 */
export function resolvePhotoPath(segments) {
  for (const s of segments) {
    if (!s || s === '.' || s === '..' || s.startsWith('.') || /[\\/:\0]/.test(s)) return null;
  }
  if (segments.length && IGNORED_TOP_DIRS.has(segments[0])) return null;
  const abs = path.resolve(config.photoRoot, ...segments);
  const rel = path.relative(config.photoRoot, abs);
  if (rel.startsWith('..') || path.isAbsolute(rel)) return null;
  return abs;
}

/** Same order as the PHP version: months newest-first, everything else reverse alphabetical. */
function compareAlbums(a, b) {
  const ma = MONTHS.indexOf(a);
  const mb = MONTHS.indexOf(b);
  if (ma !== -1 && mb !== -1) return mb - ma;
  return a < b ? 1 : a > b ? -1 : 0;
}

// --- directory listings, cached until the directory's mtime changes ---

const dirCache = new Map();

export async function readAlbumDir(absDir) {
  const st = await fs.stat(absDir);
  const hit = dirCache.get(absDir);
  if (hit && hit.mtimeMs === st.mtimeMs) return hit;

  const entries = await fs.readdir(absDir, { withFileTypes: true });
  const subdirs = [];
  const images = [];
  for (const e of entries) {
    if (e.name.startsWith('.')) continue;
    let isDir = e.isDirectory();
    let isFile = e.isFile();
    if (e.isSymbolicLink()) {
      const target = await fs.stat(path.join(absDir, e.name)).catch(() => null);
      isDir = !!target?.isDirectory();
      isFile = !!target?.isFile();
    }
    if (isDir) {
      if (absDir === config.photoRoot && IGNORED_TOP_DIRS.has(e.name)) continue;
      subdirs.push(e.name);
    } else if (isFile && IMAGE_EXT.test(e.name)) {
      images.push(e.name);
    }
  }
  subdirs.sort(compareAlbums);

  const listing = { mtimeMs: st.mtimeMs, subdirs, images };
  dirCache.set(absDir, listing);
  return listing;
}

// --- per-image metadata, cached until the file changes ---

const metaCache = new Map();

export async function getImageMeta(absFile) {
  const st = await fs.stat(absFile);
  const key = `${st.mtimeMs}:${st.size}`;
  const hit = metaCache.get(absFile);
  if (hit?.key === key) return hit.meta;

  const info = await sharp(absFile).metadata();
  const exif = await parseExif(info.exif);

  // Report the size as displayed: EXIF orientations 5-8 are rotated 90 degrees.
  let { width, height } = info;
  const rotated = (info.orientation ?? 1) >= 5;
  if (rotated) [width, height] = [height, width];

  const shotDate = validDate(exif?.DateTimeOriginal);
  const meta = {
    name: path.basename(absFile),
    width,
    height,
    rotated,
    date: shotDate ?? st.mtime,
    caption: shotInfo(exif, shotDate),
    mtimeMs: st.mtimeMs,
  };
  metaCache.set(absFile, { key, meta });
  return meta;
}

/**
 * Parse the raw EXIF block sharp already read. Never give exifr a file path: when it fails on a
 * damaged file it leaves the file open, which newer Node versions (26) treat as a fatal error.
 */
async function parseExif(raw) {
  if (!raw?.length) return null;
  // sharp returns the JPEG APP1 payload, "Exif\0\0" followed by TIFF data; exifr wants the TIFF part.
  const tiff = raw.subarray(0, 6).toString('latin1') === 'Exif\0\0' ? raw.subarray(6) : raw;
  return exifr.parse(tiff, { gps: false, ifd1: false, interop: false }).catch(() => null);
}

function validDate(d) {
  return d instanceof Date && !Number.isNaN(d.getTime()) ? d : null;
}

function escapeHtml(s) {
  return String(s).replace(/[&<>"']/g, (c) => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
  })[c]);
}

const num = (x) => +Number(x).toFixed(1);

function formatExposure(t) {
  if (t < 1) return `1/${Math.round(1 / t)}`;
  return `${num(t)}`;
}

/** Caption HTML shown in the lightbox; same spans/classes as Image::getShotInfo(). */
function shotInfo(exif, shotDate) {
  if (!exif) return '';
  const span = (cls, text) => `<span class='infoItem ${cls}'>${escapeHtml(text)}</span>`;
  const parts = [];
  if (shotDate) {
    // exifr builds the Date in server-local time, so local formatting gives back the camera's wall-clock time.
    parts.push(span('date', shotDate.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' })));
    parts.push(span('time', shotDate.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' })));
  }
  if (exif.Model) parts.push(span('camera', exif.Model));
  if (exif.LensModel && !String(exif.LensModel).startsWith('iP')) parts.push(span('lens', exif.LensModel));
  if (exif.FocalLength) parts.push(span('focal', `Shot at ${num(exif.FocalLength)}mm`));
  if (exif.ExposureTime && exif.FNumber) {
    parts.push(span('exposure', `${formatExposure(exif.ExposureTime)} @f${num(exif.FNumber)}`));
  }
  const iso = Array.isArray(exif.ISO) ? exif.ISO[0] : exif.ISO;
  if (iso) parts.push(span('ISO', `${iso} ISO`));
  return parts.join('');
}

/** Size an image would have at targetWidth, never upscaling. */
export function scaledSize(meta, targetWidth) {
  if (targetWidth >= meta.width) return { width: meta.width, height: meta.height };
  return { width: targetWidth, height: Math.round((meta.height * targetWidth) / meta.width) };
}

// --- album view model ---

const pickRandom = (arr) => arr[Math.floor(Math.random() * arr.length)];

/** Random photo from this album or any album below it (like Gallery::getThumb). */
async function pickThumb(absDir, segments, depth = 0) {
  const { subdirs, images } = await readAlbumDir(absDir);
  const choices = [...(images.length ? [null] : []), ...subdirs];
  if (!choices.length || depth > 20) return null;
  const pick = pickRandom(choices);
  if (pick === null) {
    const name = pickRandom(images);
    const meta = await getImageMeta(path.join(absDir, name)).catch(() => null);
    return meta && { segments: [...segments, name], meta };
  }
  return pickThumb(path.join(absDir, pick), [...segments, pick], depth + 1);
}

export async function loadAlbum(absDir, segments) {
  const { subdirs, images } = await readAlbumDir(absDir);

  const metas = await Promise.all(
    images.map((name) => getImageMeta(path.join(absDir, name)).catch((err) => {
      console.warn(`Skipping unreadable image ${path.join(absDir, name)}: ${err.message}`);
      return null;
    })),
  );
  const photos = metas.filter(Boolean).sort((a, b) => a.date - b.date);

  const albums = await Promise.all(subdirs.map(async (name) => ({
    name,
    thumb: await pickThumb(path.join(absDir, name), [...segments, name]).catch(() => null),
  })));

  return { photos, albums };
}
