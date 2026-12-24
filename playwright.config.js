import { mkdirSync } from 'node:fs';
import { join, resolve } from 'node:path';
import { defineConfig } from '@playwright/test';
import { URL_BASE } from './tests/e2e/apoio.js';

// No macOS o Firefox não abre se não puder criar pastas em ~/Library. Aqui ele usa uma casa própria, já com
// as pastas dentro: as que o sistema cria vêm com trava contra apagar, e o Playwright limpa test-results.
const casaDoFirefox = resolve('test-results/firefox');
['Desktop', 'Documents', 'Downloads', 'Library/Application Support', 'Library/Caches'].forEach((pasta) => mkdirSync(join(casaDoFirefox, pasta), { recursive: true }));

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: 'test-results',
    workers: 1,
    timeout: 420_000,
    expect: { timeout: 20_000 },
    reporter: 'list',
    use: {
        baseURL: URL_BASE,
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        headless: true,
    },
    projects: [
        {
            name: 'chromium',
            // O headless novo com --lang: o headless-shell mostra data no formato americano mesmo em pt-BR.
            use: { channel: 'chromium', launchOptions: { args: ['--lang=pt-BR'] } },
        },
        // O roteiro e as regras são do sistema, não do motor: nos outros dois rodam só as telas.
        { name: 'firefox', testMatch: 'telas.spec.js', use: { browserName: 'firefox', launchOptions: { env: { ...process.env, CFFIXED_USER_HOME: casaDoFirefox } } } },
        { name: 'webkit', testMatch: 'telas.spec.js', use: { browserName: 'webkit' } },
    ],
});
