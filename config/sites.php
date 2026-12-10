<?php

// The three Next.js sites, for links in emails (empty = the live site). Locally: localhost:3000 / 3001 / 3002 (see .env.example).
return [

    'website' => rtrim(env('WEBSITE_URL') ?: 'https://creative-s-academy.com', '/'),

    'affiliate' => rtrim(env('AFFILIATE_PANEL_URL') ?: 'https://affiliate.creative-s-academy.com', '/'),

    'instructor' => rtrim(env('INSTRUCTOR_PANEL_URL') ?: 'https://instructor.creative-s-academy.com', '/'),

];
