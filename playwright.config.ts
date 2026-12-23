import { defineConfig } from '@playwright/test';

const port = 8123;

/** Runs against a throwaway SQLite database that e2e/server.sh creates. It never touches your development data. */
export default defineConfig({
    testDir: 'e2e',
    // One server and one set of app settings are shared, and some tests switch the whole app into maintenance.
    workers: 1,
    forbidOnly: !!process.env.CI,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['github'], ['list']] : 'list',
    outputDir: 'storage/framework/testing/e2e-results',
    use: {
        baseURL: `http://localhost:${port}`,
        channel: 'chrome',
        actionTimeout: 8_000,
        trace: 'retain-on-failure',
    },
    webServer: [
        {
            command: `php -S 127.0.0.1:${port + 1} e2e/gemini.php`,
            port: port + 1,
            reuseExistingServer: false,
        },
        {
            command: `bash e2e/server.sh ${port}`,
            url: `http://localhost:${port}/up`,
            reuseExistingServer: false,
            timeout: 60_000,
        },
    ],
});
