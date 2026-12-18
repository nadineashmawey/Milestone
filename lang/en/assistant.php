<?php

// The student course assistant (resources/views/assistant).

return [
    'eyebrow' => 'Course assistant',
    'title' => 'Ask about your courses and projects',
    'intro' => 'Ask about your enrolled courses, your projects, approved course materials and Help. Answers include links to their sources.',
    'empty' => 'Try “What courses am I enrolled in?”, “What projects do I have?” or “Who can submit academic milestones?”',
    'label' => 'Your question',
    'send' => 'Ask',
    'note' => 'It can make mistakes, so open the source before you rely on an answer. Nothing you type here is saved, and it disappears when you leave this page.',
    'noscript' => 'The assistant needs JavaScript. Your course documents are listed on this page.',
    'off_title' => 'The assistant isn’t running',
    'off' => 'Everything else in Milestone works as usual.',
    'help' => 'Open Help',
    'sources' => 'What it can read',
    'no_sources' => 'No approved documents yet. You can still ask about your enrolled courses and projects.',
    'states' => [
        'loading' => 'Checking your permitted sources…',
        'slow' => 'Still working. An answer can take up to half a minute.',
        'no_evidence' => 'I couldn’t find supporting information in your permitted sources. Try asking about your courses, projects or approved documents, or check Help.',
        'unavailable_source' => 'The records or documents this answer needs changed, or you no longer have access. Please ask again.',
        'access_denied' => 'You don’t have access anymore. Sign in again, or ask your professor.',
        'error' => 'The assistant can’t answer right now. Your question is still in the box, so you can try again.',
        'busy' => 'That’s a lot of questions at once. Wait a minute, then try again.',
        'invalid' => 'Write a question of 3 to 500 characters.',
        'sources' => 'Sources',
        'you' => 'You asked',
        'help' => 'Open Help',
    ],
];
