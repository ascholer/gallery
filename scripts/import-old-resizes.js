// One-time import of the PHP version's resized images into the new cache, so the server doesn't
// have to regenerate them.
//
//   node scripts/import-old-resizes.js [--from <dir>] [--dry-run] [--generate-missing]
//
// --from              the old cache folder (default: <PHOTO_ROOT>/.resizes)
// --dry-run           report what would happen, change nothing
// --generate-missing  also create any 150px / 1000px copies that weren't in the old cache
//
// Run it on the server as the service user, with the same .env as the app, so the cache keys
// (which include each photo's path and modification time) match what the app looks up:
//
//   sudo -u www-data node scripts/import-old-resizes.js --dry-run
//
// Files are hard-linked when the old and new folders are on the same disk (no extra space,
// instant), otherwise copied. The old folder is left untouched; delete it afterwards.

import fs from 'node:fs/promises';
import path from 'node:path';
import { parseArgs } from 'node:util';
import { pathToFileURL } from 'node:url';
import sharp from 'sharp';
import { config } from '../src/config.js';
import { readAlbumDir, getImageMeta } from '../src/photos.js';
import { ALLOWED_WIDTHS, resizedPath, getResized } from '../src/resize.js';

const CONCURRENCY = 8;

/**
 * File name the PHP version gave a resize (Image::getResizeURL): the album path with spaces
 * removed and "/" turned into "_", then the photo's name, the size, and its original extension.
 * e.g. 2006/December/Pebble Beach/IMG_1.JPG at 150x100 -> 2006_December_PebbleBeach_IMG_1_150x100.JPG
 */
export function oldResizeName(segments, width, height) {
  const dirPart = segments.slice(0, -1).map((s) => `${s.replaceAll(' ', '')}_`).join('');
  const { name, ext } = path.parse(segments.at(-1));
  return `${dirPart}${name}_${width}x${height}${ext}`;
}

async function exists(file) {
  try {
    await fs.access(file);
    return true;
  } catch {
    return false;
  }
}

async function linkOrCopy(src, dest) {
  await fs.mkdir(path.dirname(dest), { recursive: true });
  try {
    await fs.link(src, dest);
  } catch (err) {
    if (err.code === 'EEXIST') return;
    if (!['EXDEV', 'EPERM', 'ENOTSUP', 'EMLINK'].includes(err.code)) throw err;
    const tmp = `${dest}.${process.pid}.tmp`;
    await fs.copyFile(src, tmp);
    await fs.rename(tmp, dest);
  }
}

/** Recursively yields { abs, segments } for every photo under photoRoot, the way the app sees them. */
async function* walkPhotos(absDir = config.photoRoot, segments = []) {
  const { subdirs, images } = await readAlbumDir(absDir);
  for (const name of images) yield { abs: path.join(absDir, name), segments: [...segments, name] };
  for (const name of subdirs) yield* walkPhotos(path.join(absDir, name), [...segments, name]);
}

export async function importOldResizes({ from, dryRun = false, generateMissing = false, log = console.log } = {}) {
  const oldDir = path.resolve(from ?? path.join(config.photoRoot, '.resizes'));
  const oldFiles = new Set(await fs.readdir(oldDir));
  log(`Old cache: ${oldDir} (${oldFiles.size} files)`);
  log(`New cache: ${path.join(config.dataDir, 'resizes')}${dryRun ? '  [dry run]' : ''}`);

  const stats = { photos: 0, imported: 0, alreadyCached: 0, notInOldCache: 0, generated: 0, rotatedSkipped: 0, badOldFile: 0, unreadable: 0 };

  async function handle({ abs, segments }) {
    let meta;
    try {
      meta = await getImageMeta(abs);
    } catch {
      stats.unreadable++;
      return;
    }
    stats.photos++;
    if (stats.photos % 1000 === 0) log(`  ...${stats.photos} photos`);

    for (const width of ALLOWED_WIDTHS) {
      if (width >= meta.width) continue; // the app serves the original at this size
      const dest = resizedPath(abs, meta, width);
      if (await exists(dest)) {
        stats.alreadyCached++;
        continue;
      }

      // The PHP version resized without applying EXIF rotation, so for sideways-stored photos
      // its "150 wide" copies are the wrong way round for the new layout. Let those regenerate.
      let oldFile = null;
      if (meta.rotated) {
        stats.rotatedSkipped++;
      } else {
        const expected = Math.round((meta.height * width) / meta.width);
        for (const h of [expected, expected - 1, expected + 1]) {
          const name = oldResizeName(segments, width, h);
          if (oldFiles.has(name)) {
            oldFile = path.join(oldDir, name);
            break;
          }
        }
        if (oldFile) {
          // Guard against empty or truncated files left by failed ImageMagick runs.
          const ok = await sharp(oldFile).metadata().then((m) => m.width === width).catch(() => false);
          if (!ok) {
            stats.badOldFile++;
            oldFile = null;
          }
        } else {
          stats.notInOldCache++;
        }
      }

      if (oldFile) {
        if (!dryRun) await linkOrCopy(oldFile, dest);
        stats.imported++;
      } else if (generateMissing) {
        if (!dryRun) await getResized(abs, meta, width);
        stats.generated++;
      }
    }
  }

  // Simple worker pool over the photo walk.
  const iterator = walkPhotos();
  const worker = async () => {
    for (let next = await iterator.next(); !next.done; next = await iterator.next()) {
      await handle(next.value);
    }
  };
  await Promise.all(Array.from({ length: CONCURRENCY }, worker));

  log('');
  log(`Photos scanned:              ${stats.photos}`);
  log(`Imported from old cache:     ${stats.imported}`);
  log(`Already in new cache:        ${stats.alreadyCached}`);
  log(`Not in old cache:            ${stats.notInOldCache}`);
  log(`Sideways photos (skipped):   ${stats.rotatedSkipped}`);
  log(`Damaged old files (skipped): ${stats.badOldFile}`);
  if (generateMissing) log(`Generated:                   ${stats.generated}`);
  if (stats.unreadable) log(`Unreadable photos:           ${stats.unreadable}`);
  if (!generateMissing) log('\nAnything not imported is made the first time someone views it (or rerun with --generate-missing).');
  return stats;
}

if (import.meta.url === pathToFileURL(process.argv[1]).href) {
  const { values } = parseArgs({
    options: {
      from: { type: 'string' },
      'dry-run': { type: 'boolean', default: false },
      'generate-missing': { type: 'boolean', default: false },
    },
  });
  importOldResizes({ from: values.from, dryRun: values['dry-run'], generateMissing: values['generate-missing'] })
    .catch((err) => {
      console.error(err.message);
      process.exitCode = 1;
    });
}
