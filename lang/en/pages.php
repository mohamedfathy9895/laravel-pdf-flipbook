<?php

return [
    // Of the language itself: "ltr" or "rtl".
    'direction' => 'ltr',
    'loading' => 'The document is loading. This needs JavaScript.',
    'open_pdf' => 'Download the PDF',
    'password' => [
        'about' => 'This publication is protected by a password.',
        'label' => 'Password',
        'send' => 'Open',
        'wrong' => 'This password is not right. Please try again.',
        'wait' => 'Too many attempts. Please try again in :seconds seconds.',
    ],
    'publish' => [
        'heading' => 'Publish a PDF',
        'file' => 'PDF file',
        'limit' => 'Up to :megabytes MB and :pages pages.',
        'title' => 'Title',
        'untitled' => 'Without a title, the name of the file is used.',
        'direction' => 'The pages are read',
        'ltr' => 'from left to right',
        'rtl' => 'from right to left',
        'send' => 'Upload and publish',
    ],
    // Shown by resources/js/publish.js.
    'progress' => [
        'uploading' => 'The PDF is being uploaded. Please keep this page open.',
        'waiting' => 'The upload is complete. It will be processed within a minute or two. You can close this page.',
        'processing' => 'The PDF is being processed. You can close this page.',
        'late' => 'Nothing has happened for a while. A large PDF may take longer; otherwise the administrator can run "php artisan flipbook:doctor" to see why.',
        'completing' => 'The PDF is online. This browser is still preparing its text and cover. Please keep this page open.',
        'incomplete' => 'The PDF is online, but its text or cover could not be prepared. Please try again.',
        'done' => 'The PDF is online.',
        'read' => 'Read it',
        'another' => 'Publish another PDF',
        'retry' => 'Try again',
        'skip' => 'Continue without this step',
        'errors' => [
            'network' => 'The server could not be reached. Please try again: the upload goes on where it stopped.',
            'signed_out' => 'You are no longer signed in. Load this page again and choose the same file: the upload goes on where it stopped.',
            'forbidden' => 'You are not allowed to publish.',
            'gone' => 'This upload no longer exists. Please begin again.',
            'unreadable' => 'The file can no longer be read. It may have been moved or changed. Please choose it again.',
            'other' => 'Something went wrong. Please try again.',
        ],
    ],
];
