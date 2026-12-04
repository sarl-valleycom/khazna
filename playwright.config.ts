import { defineConfig } from '@playwright/test';

/*
 * Browser tests. They need a running app with the four demo accounts:
 *   php artisan migrate:fresh --seed --seeder=DemoSeeder
 *   php artisan serve            (or set E2E_BASE_URL to wherever it runs)
 *   npm run test:e2e
 * Server-side access rules are covered faster by tests/Feature/RoleMatrixTest.php;
 * these specs check what each role actually sees on screen.
 */
export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? 'github' : 'list',
    use: {
        baseURL: process.env.E2E_BASE_URL ?? 'http://localhost:8000',
        trace: 'retain-on-failure',
        screenshot: 'only-on-failure',
    },
    projects: [
        { name: 'setup', testMatch: /auth\.setup\.ts/ },
        {
            name: 'chromium',
            testIgnore: /auth\.setup\.ts/,
            use: { storageState: 'tests/e2e/.auth/owner.json' },
            dependencies: ['setup'],
        },
    ],
});
