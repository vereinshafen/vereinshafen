import { defineConfig } from '@playwright/test';

// The tests share one installation whose modules they change: one worker.
// scripts/e2e runs "before" first, restarts the app container, then runs "after".
export default defineConfig({
    timeout: 30_000,
    workers: 1,
    reporter: 'list',
    use: { baseURL: 'http://localhost' },
    projects: [
        { name: 'before', grepInvert: /@after-restart/ },
        { name: 'after', grep: /@after-restart/ },
    ],
});
