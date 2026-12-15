<?php

return [
    'button' => [
        'label' => 'Raise a ticket',
    ],

    'form' => [
        'heading' => 'Raise a ticket',
        'description' => 'What’s it about?',
        'all_kinds' => 'All kinds',
        'priority' => 'How urgent is it?',
        'screenshot_notice' => 'A screenshot of this page is sent with the ticket.',
        'where' => [
            'this_page' => 'This page',
            'other' => 'Other',
            'url_placeholder' => 'https://',
        ],
        'send' => 'Send',
    ],

    'raised' => [
        'title' => 'Raised :reference',
        'open' => 'Open in frontdesk',
    ],

    'not_opened' => [
        'title' => "The ticket form didn't open",
        'body' => "frontdesk can't be reached just now. Try again in a minute.",
    ],

    'not_sent' => [
        'title' => "The ticket wasn't sent",
        'unreachable' => "frontdesk can't be reached just now. Try again: it won't make a second ticket.",
        'refused' => "frontdesk couldn't take the ticket just now. Try again: it won't make a second ticket.",
    ],
];
