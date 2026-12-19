import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/academic-workflows.css',
                'resources/css/student-projects.css',
                'resources/css/student-tasks.css',
                'resources/css/academic-admin.css',
                'resources/css/pages/home.css',
                'resources/js/pages/home.js',
                'resources/css/pages/app-shell.css',
                'resources/js/pages/app-shell.js',
                'resources/css/pages/student-dashboard.css',
                'resources/css/pages/milestones.css',
                'resources/css/pages/student-team.css',
                'resources/css/pages/professor-dashboard.css',
                'resources/css/pages/professor-projects.css',
                'resources/css/pages/profile.css',
                'resources/css/pages/notifications.css',
                'resources/js/notifications.js',
                'resources/js/app.js',
                'resources/css/pages/ta-issues.css',
                'resources/css/pages/work.css',
                'resources/js/pages/board.js',
                'resources/js/pages/project-tabs.js',
                'resources/css/pages/calendar.css',
                'resources/css/pages/assistant.css',
                'resources/js/pages/assistant.js',
                'resources/js/ta-issues.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
