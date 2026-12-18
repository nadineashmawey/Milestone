<?php

// The signed-in navbar (<x-navbar />), one menu per role, as in the design's roleNav.
// Each item: label, icon (public/partials/icon), route name, optional route params, optional
// "active" route patterns (defaults to the route itself) and an optional badge key from "badges".
// The project "current" is the student's own current project (App\Support\Navigation::project).
// Items whose route doesn't exist yet render as a disabled "Coming soon" entry.
// Each role lists only its own routes (student.*, professor.*, ta.*, admin.*); NavbarTest checks this.

return [
    'roles' => [
        'student' => [
            ['label' => 'Dashboard', 'icon' => 'grid', 'route' => 'student.dashboard'],
            ['label' => 'My projects', 'icon' => 'folder', 'route' => 'student.projects.index', 'active' => ['student.projects.*']],
            ['label' => 'Tasks', 'icon' => 'check', 'route' => 'student.tasks.index', 'active' => ['student.tasks.*']],
            ['label' => 'Milestones', 'icon' => 'clock', 'route' => 'student.milestones.index', 'params' => ['project' => 'current'], 'active' => ['student.milestones.*']],
            ['label' => 'Team', 'icon' => 'users', 'route' => 'student.team.show', 'params' => ['project' => 'current'], 'active' => ['student.team.*']],
            ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'student.calendar.index'],
            ['label' => 'Assistant', 'icon' => 'help', 'route' => 'student.assistant.show'],
        ],
        'professor' => [
            ['label' => 'Dashboard', 'icon' => 'grid', 'route' => 'professor.dashboard'],
            ['label' => 'Courses', 'icon' => 'folder', 'route' => 'professor.courses.index'],
            ['label' => 'My projects', 'icon' => 'file', 'route' => 'professor.projects.index', 'active' => ['professor.projects.index', 'professor.projects.show', 'professor.projects.edit', 'professor.projects.create']],
            ['label' => 'Teams', 'icon' => 'users', 'route' => 'professor.teams.index', 'active' => ['professor.teams.*']],
            ['label' => 'Submissions', 'icon' => 'check', 'route' => 'professor.submissions.index', 'badge' => 'submissions'],
            ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'professor.calendar.index'],
            ['label' => 'Extensions', 'icon' => 'clock', 'route' => 'professor.extensions.index'],
            ['label' => 'Risk Radar', 'icon' => 'chart', 'route' => 'professor.risk-radar.index'],
            ['label' => 'Reports', 'icon' => 'file', 'route' => 'professor.reports.index'],
        ],
        'ta' => [
            ['label' => 'Dashboard', 'icon' => 'grid', 'route' => 'ta.dashboard'],
            ['label' => 'Reviews', 'icon' => 'check', 'route' => 'ta.reviews', 'badge' => 'reviews'],
            ['label' => 'Issues', 'icon' => 'bell', 'route' => 'ta.issues'],
            ['label' => 'Assignments', 'icon' => 'users', 'route' => 'ta.assignments'],
            ['label' => 'Calendar', 'icon' => 'calendar', 'route' => 'ta.calendar.index'],
        ],
        'admin' => [
            ['label' => 'Dashboard', 'icon' => 'grid', 'route' => 'admin.dashboard'],
            ['label' => 'Users', 'icon' => 'users', 'route' => 'admin.users'],
            ['label' => 'Imports', 'icon' => 'upload', 'route' => 'admin.imports', 'active' => ['admin.imports*']],
            ['label' => 'Courses & terms', 'icon' => 'calendar', 'route' => 'admin.courses'],
            ['label' => 'Project records', 'icon' => 'folder', 'route' => 'admin.projects'],
            ['label' => 'Announcements', 'icon' => 'bell', 'route' => 'admin.announcements'],
            ['label' => 'Audit log', 'icon' => 'clock', 'route' => 'admin.audit'],
            ['label' => 'System', 'icon' => 'chart', 'route' => 'admin.system'],
        ],
    ],

    // What each badge counts (App\Support\Navigation::badge). Screen readers hear the word after the number.
    'badges' => ['submissions' => 'waiting', 'reviews' => 'to review'],

    'role_labels' => ['student' => 'Student', 'professor' => 'Professor', 'ta' => 'TA', 'admin' => 'Admin'],
];
