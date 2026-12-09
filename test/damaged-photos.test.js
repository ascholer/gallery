// Damaged photos must not leave files open. Node 26 crashes the process when an unclosed
// FileHandle is garbage-collected; older versions only warn, so run a child process with
// --throw-deprecation to turn that warning into the same crash.

import { test } from 'node:test';
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import fs from 'node:fs/promises';
import os from 'node:os';
import path from 'node:path';
import { pathToFileURL } from 'node:url';
import sharp from 'sharp';

test('reading damaged photos does not leak file handles', async () => {
  const dir = await fs.mkdtemp(path.join(os.tmpdir(), 'gallery-damaged-'));
  try {
    const good = await sharp({ create: { width: 400, height: 300, channels: 3, background: '#468' } })
      .jpeg()
      .withExif({ IFD0: { Model: 'Test camera' }, IFD2: { DateTimeOriginal: '2020:01:03 14:26:00' } })
      .toBuffer();
    await fs.writeFile(path.join(dir, 'empty.jpg'), '');
    await fs.writeFile(path.join(dir, 'garbage.jpg'), 'not an image');
    await fs.writeFile(path.join(dir, 'truncated.jpg'), good.subarray(0, Math.floor(good.length / 3)));
    await fs.writeFile(path.join(dir, 'good.jpg'), good);

    const photos = pathToFileURL(path.resolve('src/photos.js')).href;
    const files = ['empty.jpg', 'garbage.jpg', 'truncated.jpg', 'good.jpg'].map((f) => path.join(dir, f));
    const script = `
      const { getImageMeta } = await import(${JSON.stringify(photos)});
      for (let round = 0; round < 10; round++) {
        for (const f of ${JSON.stringify(files)}) {
          await getImageMeta(f).catch(() => {});
        }
        global.gc();
        await new Promise((r) => setTimeout(r, 20));
      }
      global.gc();
      await new Promise((r) => setTimeout(r, 100));
      const meta = await getImageMeta(${JSON.stringify(path.join(dir, 'good.jpg'))});
      console.log(JSON.stringify({ caption: meta.caption, date: meta.date }));
    `;
    const child = spawnSync(process.execPath, ['--expose-gc', '--throw-deprecation', '--input-type=module', '-e', script], {
      env: { ...process.env, PHOTO_ROOT: dir, DATA_DIR: path.join(dir, 'data') },
      encoding: 'utf8',
    });
    assert.equal(child.status, 0, child.stderr);

    // EXIF still comes through on a healthy photo.
    const { caption } = JSON.parse(child.stdout.trim().split('\n').at(-1));
    assert.match(caption, /Test camera/);
    assert.match(caption, /January 3, 2020/);
  } finally {
    await fs.rm(dir, { recursive: true, force: true });
  }
});
