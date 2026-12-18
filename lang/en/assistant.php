<?php

// The student course assistant (resources/views/assistant).

return [
    'eyebrow' => 'Course assistant',
    'title' => 'Ask about your course',
    'intro' => 'Answers come only from your course materials, project instructions and Help, with a link to each one.',
    'empty' => 'Try “When is the design document due?” or “What should the report include?”',
    'label' => 'Your question',
    'send' => 'Ask',
    'note' => 'It can make mistakes, so open the source before you rely on an answer. Nothing you type here is saved, and it disappears when you leave this page.',
    'noscript' => 'The assistant needs JavaScript. Your course documents are listed on this page.',
    'off_title' => 'The assistant isn’t running',
    'off' => 'Everything else in Milestone works as usual.',
    'help' => 'Open Help',
    'sources' => 'What it can read',
    'no_sources' => 'Nothing yet. Your professor decides which course documents it may use.',
    'states' => [
        'loading' => 'Reading your course documents…',
        'slow' => 'Still working. An answer can take up to half a minute.',
        'no_evidence' => 'I couldn’t find this in your course documents. Check Help, or ask your professor.',
        'unavailable_source' => 'A document this answer needs was changed or removed. Ask again in a few minutes, or ask your professor.',
        'access_denied' => 'You don’t have access anymore. Sign in again, or ask your professor.',
        'error' => 'The assistant can’t answer right now. Your question is still in the box, so you can try again.',
        'busy' => 'That’s a lot of questions at once. Wait a minute, then try again.',
        'invalid' => 'Write a question of 3 to 500 characters.',
        'sources' => 'Sources',
        'you' => 'You asked',
        'help' => 'Open Help',
    ],
];
