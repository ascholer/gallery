import { test, before, after } from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import sharp from 'sharp';

const tmp = await fs.mkdtemp(path.join(os.tmpdir(), 'gallery-import-'));
const photoRoot = path.join(tmp, 'photos');
const oldDir = path.join(photoRoot, '.resizes');
Object.assign(process.env, { PHOTO_ROOT: photoRoot, DATA_DIR: path.join(tmp, 'data'), ADMIN_PASSWORD: 'x' });

const { importOldResizes, oldResizeName } = await import('../scripts/import-old-resizes.js');
const { getImageMeta } = await import('../src/photos.js');
const { resizedPath, getResized } = await import('../src/resize.js');

const album = path.join(photoRoot, '2006', 'Pebble Beach');
const jpeg = (w, h, color) => sharp({ create: { width: w, height: h, channels: 3, background: color } }).jpeg();

before(async () => {
  await fs.mkdir(album, { recursive: true });
  await fs.mkdir(oldDir, { recursive: true });
  // landscape photo with both old sizes cached
  await jpeg(1200, 800, '#468').toFile(path.join(album, 'IMG_0001.JPG'));
  await jpeg(150, 100, '#f00').toFile(path.join(oldDir, '2006_PebbleBeach_IMG_0001_150x100.JPG'));
  await jpeg(1000, 667, '#f00').toFile(path.join(oldDir, '2006_PebbleBeach_IMG_0001_1000x667.JPG'));
  // photo whose old thumbnail is an empty file (failed ImageMagick run)
  await jpeg(1200, 800, '#468').toFile(path.join(album, 'IMG_0002.JPG'));
  await fs.writeFile(path.join(oldDir, '2006_PebbleBeach_IMG_0002_150x100.JPG'), '');
  // sideways-stored portrait photo (EXIF orientation 6)
  await jpeg(1200, 800, '#468').withMetadata({ orientation: 6 }).toFile(path.join(album, 'IMG_0003.JPG'));
  await jpeg(150, 100, '#f00').toFile(path.join(oldDir, '2006_PebbleBeach_IMG_0003_150x100.JPG'));
});

after(() => fs.rm(tmp, { recursive: true, force: true }));

test('old file names match the PHP scheme', () => {
  // Real names from the PHP .resizes folder.
  assert.equal(oldResizeName(['2020', 'January', 'FTCQualifying', 'IMG_7305.jpg'], 150, 153), '2020_January_FTCQualifying_IMG_7305_150x153.jpg');
  assert.equal(oldResizeName(['2020', 'January', '20200103_135646.jpg'], 1000, 539), '2020_January_20200103_135646_1000x539.jpg');
  assert.equal(oldResizeName(['2006', 'December', 'Pebble Beach', 'IMG 1.JPG'], 150, 100), '2006_December_PebbleBeach_IMG 1_150x100.JPG');
});

test('dry run changes nothing', async () => {
  const stats = await importOldResizes({ dryRun: true, log: () => {} });
  assert.equal(stats.imported, 2);
  await assert.rejects(fs.access(path.join(tmp, 'data', 'resizes')));
});

test('imports good old files, skips damaged and sideways ones, and the app uses them', async () => {
  const stats = await importOldResizes({ log: () => {} });
  assert.deepEqual(
    { photos: stats.photos, imported: stats.imported, badOldFile: stats.badOldFile, rotatedSkipped: stats.rotatedSkipped },
    // IMG_0003 displays 800px wide, so it only needs a 150px copy.
    { photos: 3, imported: 2, badOldFile: 1, rotatedSkipped: 1 },
  );

  const abs = path.join(album, 'IMG_0001.JPG');
  const meta = await getImageMeta(abs);
  const thumb = resizedPath(abs, meta, 150);
  assert.deepEqual(await fs.readFile(thumb), await fs.readFile(path.join(oldDir, '2006_PebbleBeach_IMG_0001_150x100.JPG')));
  // The app picks up the imported file instead of regenerating it.
  assert.equal(await getResized(abs, meta, 150), thumb);

  // Running again finds everything already in place.
  const again = await importOldResizes({ log: () => {} });
  assert.equal(again.imported, 0);
  assert.equal(again.alreadyCached, 2);
});

test('--generate-missing fills in the rest', async () => {
  const stats = await importOldResizes({ generateMissing: true, log: () => {} });
  assert.equal(stats.generated, 3); // IMG_0002 at 150 and 1000, IMG_0003 at 150
  const abs = path.join(album, 'IMG_0003.JPG');
  const out = await sharp(resizedPath(abs, await getImageMeta(abs), 150)).metadata();
  assert.equal(out.width, 150); // upright: displayed size 800x1200 -> 150x225
  assert.equal(out.height, 225);
});
