import { config } from './config.js';
import { createApp } from './app.js';

if (!config.adminPassword) {
  console.warn('ADMIN_PASSWORD is not set - the admin page is disabled. Add it to .env.');
}

createApp().listen(config.port, config.host, () => {
  console.log(`Gallery running at http://${config.host}:${config.port}${config.baseUrl}`);
  console.log(`  photos: ${config.photoRoot}`);
  console.log(`  data:   ${config.dataDir}`);
});
