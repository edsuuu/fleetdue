import { defineConfig } from '@playwright/test';

// O Chromium fica dentro do projeto: PLAYWRIGHT_BROWSERS_PATH=0 npx playwright install chromium
process.env.PLAYWRIGHT_BROWSERS_PATH ??= '0';

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: 'test-results',
    workers: 1,
    timeout: 420_000,
    expect: { timeout: 20_000 },
    reporter: 'list',
    use: {
        baseURL: 'http://127.0.0.1:4200',
        locale: 'pt-BR',
        timezoneId: 'America/Sao_Paulo',
        headless: true,
        // O headless novo com --lang: o headless-shell mostra data no formato americano mesmo em pt-BR.
        channel: 'chromium',
        launchOptions: { args: ['--lang=pt-BR'] },
    },
});
