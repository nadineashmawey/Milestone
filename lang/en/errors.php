<?php

// Error pages. 403 and 404 read the same on purpose: neither says whether the page exists (FR-95).
$private = ['title' => 'We can’t open this page', 'text' => 'It may have moved, or you may not have access to it. Check the address, or ask for access if someone sent you here.'];

return [
    '403' => $private,
    '404' => $private,
    '413' => ['title' => 'That upload is too big', 'text' => 'Nothing was saved. Go back and choose smaller files, or upload them one at a time.'],
    '419' => ['title' => 'This page was open too long', 'text' => 'For your security the form expired. Go back, reload the page and try again.'],
    '429' => ['title' => 'Too many tries', 'text' => 'Wait a minute, then try again.'],
    '500' => ['title' => 'Something went wrong', 'text' => 'It’s our fault, and it has been recorded. Try again in a moment. Nothing you saved earlier is lost.'],
    '503' => ['title' => 'Milestone is being updated', 'text' => 'We’ll be back in a few minutes.'],
    'home' => 'Go to the home page',
    'report' => 'Report a problem',
    'access_label' => 'Why do you need this page? (optional)',
    'access_button' => 'Request access',
    'access_sent' => 'If that page exists, the person who runs it has been asked to give you access.',
];
