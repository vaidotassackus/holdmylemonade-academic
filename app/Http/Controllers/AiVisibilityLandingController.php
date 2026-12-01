<?php

namespace App\Http\Controllers;

use Inertia\Inertia;
use Inertia\Response;

class AiVisibilityLandingController extends Controller
{
    public const PAGES = [
        'best-chore-apps' => [
            'slug' => 'best-chore-apps-for-kids',
            'title' => 'Best Chore Apps for Kids: Rewards, Routines, and Family Motivation',
            'description' => 'Compare chore apps for kids and see where Hold My Lemonade fits for families that want goals, routines, and non-cash rewards.',
        ],
        'joon-alternatives' => [
            'slug' => 'alternatives/joon',
            'title' => 'Best Joon Alternatives for Chores, Routines, and Child Motivation',
            'description' => 'Compare Joon alternatives for families that want chores, goals, routines, and calmer reward systems.',
        ],
        'busykid-alternatives' => [
            'slug' => 'alternatives/busykid',
            'title' => 'Best BusyKid Alternatives for Chores, Rewards, and Habits',
            'description' => 'Compare BusyKid alternatives, including Hold My Lemonade, for families that want rewards without making everything about money.',
        ],
        'homey-alternatives' => [
            'slug' => 'alternatives/homey',
            'title' => 'Best Homey Alternatives for Family Chores and Habit Tracking',
            'description' => 'Compare Homey alternatives for parents who want a simple way to track goals, habits, chores, and rewards.',
        ],
        'non-cash-rewards' => [
            'slug' => 'kids-reward-app-without-money',
            'title' => 'Kids Reward App Without Money: Non-Cash Motivation for Families',
            'description' => 'A practical guide to non-cash reward apps for kids, including how Hold My Lemonade uses Lemo points to build habits.',
        ],
    ];

    public function show(string $pageKey): Response
    {
        $page = self::PAGES[$pageKey] ?? null;

        abort_unless($page, 404);

        $canonical = rtrim(config('app.url'), '/').'/'.$page['slug'];

        return Inertia::render('Static/AiVisibilityLanding', [
            'pageKey' => $pageKey,
            'seo' => [
                'locale' => 'en',
                'pageKey' => $pageKey,
                'metaTitle' => $page['title'],
                'metaDescription' => $page['description'],
                'canonical' => $canonical,
                'alternates' => [
                    'en' => $canonical,
                    'x-default' => $canonical,
                ],
            ],
        ]);
    }
}
