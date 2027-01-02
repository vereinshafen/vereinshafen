import { defineConfig } from '@playwright/test';

// The tests share one installation whose modules they change: one worker.
// "setup" sets the fresh installation up and stores the login of the administrator.
// scripts/e2e runs "before" first, restarts the app container, then runs "after".
// "after" does not depend on "setup": the setup is done by then and the stored login
// is still valid, as the sessions lie in the database.
const storageState = '.auth/administrator.json';

export default defineConfig({
    timeout: 30_000,
    workers: 1,
    reporter: 'list',
    use: { baseURL: 'http://localhost' },
    projects: [
        { name: 'setup', testMatch: 'setup.spec.ts' },
        {
            name: 'before',
            dependencies: ['setup'],
            testIgnore: 'setup.spec.ts',
            grepInvert: /@after-restart/,
            use: { storageState }
        },
        {
            name: 'after',
            testIgnore: 'setup.spec.ts',
            grep: /@after-restart/,
            use: { storageState }
        }
    ]
});
